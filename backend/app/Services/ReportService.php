<?php

namespace App\Services;

use App\Enums\ProductStatus;
use App\Enums\ReportStatus;
use App\Enums\ReportTargetType;
use App\Enums\VideoCommentStatus;
use App\Events\NotificationCreated;
use App\Http\Resources\NotificationResource;
use App\Models\Product;
use App\Models\Report;
use App\Models\ReturnRequest;
use App\Models\Shop;
use App\Models\ShopOrder;
use App\Models\User;
use App\Models\VideoComment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Báo cáo vi phạm. */
class ReportService
{
    public function __construct(private ProductQuery $products, private ShopService $shops, private VideoCommentService $comments, private AuditService $audit) {}

    /** Nội dung công khai có thể bị báo cáo: sản phẩm, gian hàng, bình luận video. */
    public function publicTargets(ReportTargetType $type): Builder
    {
        return match ($type) {
            ReportTargetType::Product => $this->products->publicVisible(),
            ReportTargetType::Shop => $this->shops->publicQuery(),
            ReportTargetType::VideoComment => VideoComment::where('status', VideoCommentStatus::Published)->whereIn('product_video_id', $this->comments->publicVideos()->select('id')),
        };
    }

    /** Ổ đĩa riêng tư cho ảnh bằng chứng. */
    public const DISK = 'local';

    /**
     * Gửi báo cáo mới.
     *
     * A report about a shop may carry one of the reporter's own orders from that shop, or a return of it, and
     * photos. A reporter is held to a number a day, and one whose reports keep being dismissed waits.
     *
     * @param  UploadedFile[]  $images
     */
    public function create(User $user, array $data, array $images = []): Report
    {
        $paths = $this->storeImages($images);
        try {
            return DB::transaction(function () use ($user, $data, $paths): Report {
                $actor = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
                Gate::forUser($actor)->authorize('create', Report::class);
                $this->guardReporter($actor);
                $type = ReportTargetType::from($data['target_type']);
                [$part, $return] = $type === ReportTargetType::Shop ? $this->attachments($actor, (int) $data['target_id'], $data) : [null, null];
                // With their own order attached, a buyer can still report a shop that is hidden or locked.
                $targets = $part ? Shop::query() : $this->publicTargets($type);
                $target = $targets->whereKey($data['target_id'])->lockForUpdate()->firstOrFail();
                abort_if(Report::where('reporter_user_id', $actor->id)->where('target_type', $type)->where('target_id', $target->id)->whereIn('status', ['PENDING', 'IN_REVIEW'])->exists(), 409, 'Bạn đã có báo cáo đang được xem xét cho nội dung này.');
                $report = new Report;
                $report->forceFill(['reporter_user_id' => $actor->id, 'target_type' => $type, 'target_id' => $target->id, 'target_name' => $type === ReportTargetType::VideoComment ? 'Bình luận video #'.$target->id : mb_substr($target->name, 0, 255), 'reason' => $data['reason'], 'description' => $data['description'] ?? null, 'status' => ReportStatus::Pending,
                    'shop_order_id' => $part?->id, 'return_request_id' => $return?->id, 'evidence' => $paths === [] ? null : $paths])->save();
                app(AdminNotificationService::class)->reported($report);
                if ($type === ReportTargetType::Product) {
                    $this->hideWhenReportedEnough($actor, $target);
                }

                return $report;
            }, 3);
        } catch (Throwable $e) {
            if ($paths !== []) {
                Storage::disk(self::DISK)->delete($paths);
            }
            throw $e;
        }
    }

    /**
     * Giới hạn gửi tố cáo: số lượng mỗi ngày, và tạm chặn người bị bác nhiều lần.
     */
    private function guardReporter(User $actor): void
    {
        $dayStart = now(SellerReportRange::TIMEZONE)->startOfDay()->utc();
        $today = Report::where('reporter_user_id', $actor->id)->where('created_at', '>=', $dayStart)->count();
        if ($today >= max(1, (int) config('moderation.reports_per_day'))) {
            abort(response()->json(['message' => 'Bạn đã gửi đủ số tố cáo cho hôm nay. Vui lòng quay lại vào ngày mai.', 'code' => 'REPORT_DAILY_LIMIT'], 429));
        }
        $limit = (int) config('moderation.false_reports_limit');
        $since = now()->subDays(max(1, (int) config('moderation.false_reports_days')));
        $dismissed = Report::where('reporter_user_id', $actor->id)->where('status', ReportStatus::Dismissed)->where('handled_at', '>=', $since)->orderByDesc('handled_at')->limit(max(1, $limit))->pluck('handled_at');
        if ($limit > 0 && $dismissed->count() >= $limit) {
            $until = Carbon::parse($dismissed->last())->addDays(max(1, (int) config('moderation.false_reports_days')));
            abort(response()->json(['message' => 'Nhiều tố cáo của bạn gần đây không đúng nên tạm thời bạn chưa gửi thêm được.', 'code' => 'REPORTS_LIMITED', 'until' => $until->toISOString()], 429));
        }
    }

    /**
     * Đơn hàng và yêu cầu trả hàng đính kèm: phải của chính người tố cáo, tại đúng gian hàng.
     *
     * @return array{0: ?ShopOrder, 1: ?ReturnRequest}
     */
    private function attachments(User $actor, int $shopId, array $data): array
    {
        $return = null;
        if (! empty($data['return_request_id'])) {
            $return = ReturnRequest::whereKey($data['return_request_id'])->where('buyer_id', $actor->id)->where('shop_id', $shopId)->first();
            if (! $return || (! empty($data['shop_order_id']) && (int) $data['shop_order_id'] !== (int) $return->shop_order_id)) {
                throw ValidationException::withMessages(['return_request_id' => ['Chỉ đính kèm được yêu cầu trả hàng của bạn tại gian hàng này.']]);
            }
        }
        $partId = $data['shop_order_id'] ?? $return?->shop_order_id;
        if (! $partId) {
            return [null, null];
        }
        $part = ShopOrder::whereKey($partId)->where('shop_id', $shopId)->whereHas('order', fn (Builder $q) => $q->where('buyer_id', $actor->id))->first();
        if (! $part) {
            throw ValidationException::withMessages(['shop_order_id' => ['Chỉ đính kèm được đơn hàng của bạn tại gian hàng này.']]);
        }

        return [$part, $return];
    }

    /**
     * Lưu ảnh bằng chứng ở nơi riêng tư.
     *
     * @param  UploadedFile[]  $images
     */
    private function storeImages(array $images): array
    {
        $paths = [];
        try {
            foreach ($images as $image) {
                $extension = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$image->getMimeType()] ?? null;
                if ($extension === null) {
                    throw ValidationException::withMessages(['images' => ['Ảnh phải là JPG, PNG hoặc WebP.']]);
                }
                $paths[] = Storage::disk(self::DISK)->putFileAs('report-evidence', $image, Str::uuid().'.'.$extension);
            }
        } catch (Throwable $e) {
            if ($paths !== []) {
                Storage::disk(self::DISK)->delete($paths);
            }
            throw $e;
        }

        return $paths;
    }

    /** Quản trị viên đổi trạng thái hoặc ghi chú báo cáo. */
    public function moderate(User $user, Report $report, array $data): Report
    {
        return DB::transaction(function () use ($user, $report, $data): Report {
            $actor = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $locked = Report::whereKey($report->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('moderate', $locked);
            if ($locked->status->value === $data['status']) {
                // A repeated transition (stale expected_status) stays an idempotent no-op; only a request that
                // names the current status as both expected and target is a deliberate note edit.
                $note = $data['admin_note'] ?? null;
                if ($data['expected_status'] === $data['status'] && $note !== $locked->admin_note) {
                    $locked->forceFill(['admin_note' => $note])->save();
                    $this->audit->record($actor, 'reports', $locked->id, 'report.note_updated', $locked->status->value, $locked->status->value, null);
                }

                return $locked;
            }
            $allowed = ['PENDING' => ['IN_REVIEW', 'DISMISSED'], 'IN_REVIEW' => ['RESOLVED', 'DISMISSED'], 'RESOLVED' => [], 'DISMISSED' => []];
            if ($locked->target_type === ReportTargetType::Shop) {
                // A report about a shop ends with a decision (dismissed, or a sanction): ShopSanctionService::decide.
                $allowed = ['PENDING' => ['IN_REVIEW'], 'IN_REVIEW' => [], 'RESOLVED' => [], 'DISMISSED' => []];
            }
            $from = $locked->status->value;
            abort_unless($from === $data['expected_status'] && in_array($data['status'], $allowed[$from], true), 409, 'Trạng thái đã thay đổi hoặc bước xử lý không hợp lệ. Vui lòng tải lại.');
            $locked->forceFill(['status' => $data['status'], 'handled_by' => $actor->id, 'handled_at' => now(), 'admin_note' => $data['admin_note'] ?? null])->save();
            $this->audit->record($actor, 'reports', $locked->id, 'report.status_changed', $from, $locked->status->value, null);
            if (in_array($locked->status, [ReportStatus::Resolved, ReportStatus::Dismissed], true)) {
                $this->notify($locked);
            }

            return $locked;
        }, 3);
    }

    /**
     * Tự ẩn tin khi đủ số người báo cáo.
     *
     * Listings go live without review, so the community is the first filter: once enough different users
     * have an open report on a live listing, it is hidden and waits for an admin (PENDING). The listing row is
     * already locked by create(). A listing held by an auction is left to the admin, so bidders are not cut off.
     */
    private function hideWhenReportedEnough(User $actor, Product $product): void
    {
        $threshold = max(1, (int) config('moderation.auto_hide_reports'));
        $reporters = Report::where('target_type', ReportTargetType::Product)->where('target_id', $product->id)
            ->whereIn('status', [ReportStatus::Pending, ReportStatus::InReview])->distinct()->count('reporter_user_id');
        if ($reporters < $threshold || $product->status !== ProductStatus::ACTIVE || app(FixedPriceEligibility::class)->claims()->where('product_id', $product->id)->exists()) {
            return;
        }
        $reason = "Tạm ẩn vì {$reporters} người dùng báo cáo; đang chờ quản trị viên xem xét.";
        $product->forceFill(['status' => ProductStatus::PENDING, 'moderation_reason' => $reason])->save();
        $this->audit->record($actor, 'products', $product->id, 'product.auto_hidden', ProductStatus::ACTIVE->value, ProductStatus::PENDING->value, $reason);
        app(AdminNotificationService::class)->productToReview($product, 'reported');
        $owner = User::find(Shop::withTrashed()->whereKey($product->shop_id)->value('owner_id'));
        if (! $owner) {
            return;
        }
        $row = $owner->notifications()->firstOrCreate(['dedup_key' => hash('sha256', 'product-auto-hidden|'.$product->id.'|'.$product->updated_at?->toISOString())], ['id' => (string) Str::uuid(), 'type' => 'PRODUCT_HIDDEN', 'data' => ['type' => 'PRODUCT_HIDDEN', 'message' => "Tin \"{$product->name}\" đã tạm ẩn vì nhiều người báo cáo. Quản trị viên sẽ xem xét.", 'target_route' => '/my-ads?tab=pending', 'product_id' => (string) $product->id]]);
        if ($row->wasRecentlyCreated) {
            $payload = (new NotificationResource($row))->resolve();
            DB::afterCommit(fn () => event(new NotificationCreated($owner->id, $payload)));
        }
    }

    /** Báo kết quả cho người gửi báo cáo. */
    private function notify(Report $report): void
    {
        $user = User::find($report->reporter_user_id);
        if (! $user) {
            return;
        }
        $message = $report->status === ReportStatus::Resolved ? 'Báo cáo của bạn đã được xử lý.' : 'Báo cáo của bạn đã được xem xét và không phát hiện vi phạm.';
        $row = $user->notifications()->firstOrCreate(['dedup_key' => hash('sha256', 'report-result|'.$report->id)], ['id' => (string) Str::uuid(), 'type' => 'REPORT_RESULT', 'data' => ['type' => 'REPORT_RESULT', 'message' => $message, 'target_route' => '/reports', 'report_id' => (string) $report->id]]);
        if ($row->wasRecentlyCreated) {
            event(new NotificationCreated($user->id, (new NotificationResource($row))->resolve()));
        }
    }

    /**
     * Chủ của từng nội dung bị báo cáo.
     *
     * Who answers for each reported target: the shop owner for products and shops, the author for comments.
     *
     * @return array<int, int> report id => owner user id
     */
    public function targetOwners(Collection $reports): array
    {
        $owners = [];
        foreach (ReportTargetType::cases() as $type) {
            $group = $reports->filter(fn (Report $r) => $r->target_type === $type);
            if ($group->isEmpty()) {
                continue;
            }
            $ids = $group->pluck('target_id')->unique()->all();
            $byTarget = match ($type) {
                ReportTargetType::Product => DB::table('products')->join('shops', 'shops.id', '=', 'products.shop_id')->whereIn('products.id', $ids)->pluck('shops.owner_id', 'products.id'),
                ReportTargetType::Shop => DB::table('shops')->whereIn('id', $ids)->pluck('owner_id', 'id'),
                ReportTargetType::VideoComment => DB::table('video_comments')->whereIn('id', $ids)->pluck('user_id', 'id'),
            };
            foreach ($group as $report) {
                if (isset($byTarget[$report->target_id])) {
                    $owners[$report->id] = (int) $byTarget[$report->target_id];
                }
            }
        }

        return $owners;
    }

    /**
     * Gắn thông tin nội dung bị báo cáo để hiển thị.
     *
     * Batch target lookups per type; user resources never contain hidden target context.
     */
    public function decorate(Collection $reports, bool $admin): void
    {
        if ($admin) {
            $owners = $this->targetOwners($reports);
            foreach ($reports as $report) {
                $report->setAttribute('target_owner_id', $owners[$report->id] ?? null);
            }
        }
        foreach (ReportTargetType::cases() as $type) {
            $group = $reports->filter(fn (Report $r) => $r->target_type === $type);
            if ($group->isEmpty()) {
                continue;
            }
            $query = $admin ? match ($type) {
                ReportTargetType::Product => Product::withTrashed()->with(['shop' => fn ($q) => $q->withTrashed()->with(['owner' => fn ($q) => $q->withTrashed()])]),ReportTargetType::Shop => Shop::withTrashed()->with(['owner' => fn ($q) => $q->withTrashed()]),ReportTargetType::VideoComment => VideoComment::with(['user', 'video.product' => fn ($q) => $q->withTrashed()])
            } : $this->publicTargets($type);
            if (! $admin && $type === ReportTargetType::VideoComment) {
                $query->with('video');
            }
            $targets = $query->whereIn('id', $group->pluck('target_id'))->get()->keyBy('id');
            $publicIds = $admin ? $this->publicTargets($type)->whereIn('id', $group->pluck('target_id'))->pluck('id')->all() : [];
            foreach ($group as $report) {
                $target = $targets->get($report->target_id);
                $summary = ['id' => (string) $report->target_id, 'type' => $type->value, 'label' => $type->label(), 'available' => (bool) $target, 'name' => $admin ? $report->target_name : 'Nội dung không còn công khai', 'route' => null];
                if ($target) {
                    $summary['name'] = $type === ReportTargetType::VideoComment ? 'Bình luận video #'.$target->id : $target->name;
                    $summary['status'] = $target->status->value;
                    $summary['route'] = match ($type) {
                        ReportTargetType::Product => $admin ? '/admin/products?inspect='.$target->id : '/products/'.$target->slug,ReportTargetType::Shop => $admin ? '/admin/shops?inspect='.$target->id : '/shops/'.$target->slug,ReportTargetType::VideoComment => $admin ? null : '/?video='.$target->product_video_id
                    };
                    if ($admin) {
                        $summary['public_visible'] = in_array($target->id, $publicIds, true);
                        $summary['deleted'] = method_exists($target, 'trashed') ? $target->trashed() : false;
                        $summary['context'] = match ($type) {
                            ReportTargetType::Product => ['description' => $target->description, 'shop' => $target->shop ? ['id' => (string) $target->shop->id, 'name' => $target->shop->name, 'status' => $target->shop->status->value, 'owner' => $target->shop->owner ? ['id' => (string) $target->shop->owner->id, 'name' => $target->shop->owner->name] : null] : null],
                            ReportTargetType::Shop => ['description' => $target->description, 'owner' => $target->owner ? ['id' => (string) $target->owner->id, 'name' => $target->owner->name] : null],
                            ReportTargetType::VideoComment => ['body' => $target->body, 'author' => $target->user ? ['id' => (string) $target->user->id, 'name' => $target->user->name] : null, 'video_id' => (string) $target->product_video_id, 'product' => $target->video?->product ? ['id' => (string) $target->video->product->id, 'name' => $target->video->product->name, 'route' => '/admin/products?inspect='.$target->video->product->id] : null],
                        };
                    }
                }
                $report->setAttribute('safe_target', $summary);
            }
        }
    }
}
