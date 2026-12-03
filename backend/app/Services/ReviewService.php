<?php

namespace App\Services;

use App\Enums\ReviewStatus;
use App\Enums\ShopOrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Review;
use App\Models\Shop;
use App\Models\ShopOrder;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Đánh giá sản phẩm của người đã mua. */
class ReviewService
{
    public function __construct(private OrderLocks $locks, private AuditService $audit) {}

    /**
     * Điều kiện đánh giá được hiển thị công khai.
     *
     * The same visibility predicate backs public lists and SQL aggregates.
     */
    public static function published(Builder $query): Builder
    {
        return $query->where('status', ReviewStatus::PUBLISHED)->whereHas('orderItem', function (Builder $items): void {
            $items->whereColumn('product_id', 'reviews.product_id')->whereHas('shopOrder', function (Builder $parts): void {
                $parts->where('status', ShopOrderStatus::COMPLETED)
                    ->whereHas('order', fn (Builder $orders) => $orders->whereColumn('buyer_id', 'reviews.user_id'))
                    ->whereHas('shop', fn (Builder $shops) => $shops->whereColumn('owner_id', '!=', 'reviews.user_id'));
            });
        });
    }

    /** Thêm số lượt và điểm đánh giá trung bình vào sản phẩm. */
    public static function withSummary(Builder $products): Builder
    {
        return $products->withCount(['reviews as review_count' => fn (Builder $reviews) => self::published($reviews)])
            ->withAvg(['reviews as average_rating' => fn (Builder $reviews) => self::published($reviews)], 'rating');
    }

    /** Các món người mua đã nhận và có thể đánh giá. */
    public function eligibleItems(User $buyer, Product $product): Builder
    {
        return OrderItem::where('product_id', $product->id)->whereHas('shopOrder', function (Builder $parts) use ($buyer, $product): void {
            $parts->where('status', ShopOrderStatus::COMPLETED)->where('shop_id', $product->shop_id)
                ->whereHas('order', fn (Builder $orders) => $orders->where('buyer_id', $buyer->id))
                ->whereHas('shop', fn (Builder $shops) => $shops->where('owner_id', '!=', $buyer->id));
        })->with('review')->orderByDesc('id');
    }

    /** Đánh dấu món có thể đánh giá hoặc sửa đánh giá. */
    public static function describeItem(OrderItem $item, User $buyer, bool $completed, int $ownerId): void
    {
        $eligible = $completed && $ownerId !== $buyer->id;
        $item->setAttribute('can_review', $eligible && $item->review === null);
        $item->setAttribute('can_edit_review', $eligible && $item->review?->user_id === $buyer->id);
    }

    /** Viết đánh giá. */
    public function create(User $user, OrderItem $item, array $data): Review
    {
        Gate::forUser($user)->authorize('create', [Review::class, $item]);

        return $this->save($user, $item, $data);
    }

    /** Sửa đánh giá của mình. */
    public function update(User $user, Review $review, array $data): Review
    {
        Gate::forUser($user)->authorize('update', $review);

        return $this->save($user, $review->orderItem, $data, $review);
    }

    /**
     * Gắn hoặc thay video của đánh giá.
     *
     * Attaches or replaces the review's one video. The file is checked and stored first, then linked under the review locks.
     */
    public function attachVideo(User $user, Review $review, UploadedFile $file): Review
    {
        Gate::forUser($user)->authorize('update', $review);
        $mime = $file->getMimeType();
        $extension = $mime === 'video/mp4' ? 'mp4' : 'webm';
        $stream = fopen($file->getRealPath(), 'rb');
        try {
            $head = (string) fread($stream, 4096);
        } finally {
            fclose($stream);
        }
        $container = $extension === 'mp4' ? (strlen($head) >= 12 && substr($head, 4, 4) === 'ftyp') : (str_starts_with($head, "\x1A\x45\xDF\xA3") && str_contains($head, 'webm'));
        if (strtolower($file->getClientOriginalExtension()) !== $extension || ! $container) {
            throw ValidationException::withMessages(['video' => ['The file must be a supported MP4 or WebM container matching its extension.']]);
        }
        $path = Storage::disk('public')->putFileAs('review-videos/'.$review->id, $file, Str::uuid().'.'.$extension);
        if (! $path) {
            throw new \RuntimeException('Video storage failed.');
        }
        try {
            return $this->save($user, $review->orderItem, ['video_path' => $path, 'video_mime_type' => $mime, 'video_size' => $file->getSize()], $review);
        } catch (Throwable $error) {
            $this->cleanupVideo($path, $review->id);
            throw $error;
        }
    }

    /** Gỡ video khỏi đánh giá. */
    public function removeVideo(User $user, Review $review): Review
    {
        Gate::forUser($user)->authorize('update', $review);

        return $this->save($user, $review->orderItem, ['video_path' => null, 'video_mime_type' => null, 'video_size' => null], $review);
    }

    /** Xóa tệp video không còn dùng. */
    private function cleanupVideo(string $path, int $reviewId): void
    {
        if (! preg_match('#^review-videos/'.preg_quote((string) $reviewId, '#').'/[a-f0-9-]{36}\.(mp4|webm)$#D', $path)) {
            return;
        }
        try {
            if (Review::where('video_path', $path)->exists()) {
                return;
            }
            if (! Storage::disk('public')->delete($path)) {
                Log::warning('Review video cleanup pending.');
            }
        } catch (Throwable) {
            Log::warning('Review video cleanup deferred.');
        }
    }

    /** Phần chung của tạo và sửa đánh giá. */
    private function save(User $user, OrderItem $item, array $data, ?Review $existing = null): Review
    {
        $part = $item->shopOrder;
        $ownerId = $part->shop->owner_id;

        return $this->locks->transaction(function () use ($user, $item, $part, $ownerId, $data, $existing): Review {
            $accounts = $this->locks->accounts([$user->id, $ownerId]);
            $actor = $accounts[$user->id];
            $this->locks->active($actor);
            $order = Order::whereKey($part->order_id)->lockForUpdate()->firstOrFail();
            $lockedPart = ShopOrder::whereKey($part->id)->lockForUpdate()->firstOrFail();
            $shop = Shop::withTrashed()->whereKey($lockedPart->shop_id)->lockForUpdate()->firstOrFail();
            $product = Product::withTrashed()->whereKey($item->product_id)->lockForUpdate()->firstOrFail();
            $lockedItem = OrderItem::whereKey($item->id)->lockForUpdate()->firstOrFail();
            $lockedPart->setRelation('order', $order);
            $lockedItem->setRelation('shopOrder', $lockedPart);
            Gate::forUser($actor)->authorize('create', [Review::class, $lockedItem]);
            abort_if($shop->owner_id === $actor->id, 403, 'You cannot review your own shop products.');
            abort_unless($lockedPart->status === ShopOrderStatus::COMPLETED, 409, 'Only completed purchases can be reviewed.');
            abort_unless($lockedItem->product_id === $product->id && $product->shop_id === $shop->id, 409, 'Order item product reference is inconsistent.');
            $review = Review::where('order_item_id', $lockedItem->id)->lockForUpdate()->first();
            if ($existing) {
                abort_unless($review && $review->id === $existing->id, 404);
                Gate::forUser($actor)->authorize('update', $review);
                abort_unless($review->product_id === $product->id, 409, 'Review product reference is inconsistent.');
                $replaced = array_key_exists('video_path', $data) ? $review->video_path : null;
                $review->update($data);
                // The old file goes only once the new link is committed.
                if ($replaced !== null && $replaced !== $review->video_path) {
                    DB::afterCommit(fn () => $this->cleanupVideo($replaced, $review->id));
                }
            } else {
                abort_if($review !== null, 409, 'This order item already has a review.');
                $review = Review::create([...$data, 'user_id' => $actor->id, 'product_id' => $product->id, 'order_item_id' => $lockedItem->id, 'status' => ReviewStatus::PUBLISHED]);
            }

            return $review->load('user');
        });
    }

    /** Quản trị viên ẩn hoặc hiện đánh giá. */
    public function moderate(User $actor, Review $review, array $data): Review
    {
        return DB::transaction(function () use ($actor, $review, $data): Review {
            $admin = $this->locks->accounts([$actor->id])[$actor->id];
            $locked = Review::whereKey($review->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($admin)->authorize('moderate', $locked);
            $from = $locked->status->value;
            abort_unless($data['expected_status'] === $from && $data['status'] !== $from, 409, 'Review status has changed or transition is invalid.');
            $locked->update(['status' => $data['status'], 'moderation_reason' => $data['reason']]);
            $this->audit->record($admin, 'reviews', $locked->id, 'review.moderated', $from, $data['status'], $data['reason']);

            return $locked->load(['user', 'product']);
        }, 3);
    }
}
