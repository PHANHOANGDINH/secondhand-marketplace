<?php

namespace App\Services;

use App\Enums\MallTier;
use App\Enums\ProductStatus;
use App\Enums\ServicePackageType;
use App\Enums\ShopSanctionType;
use App\Enums\ShopStatus;
use App\Models\ListingBoost;
use App\Models\Product;
use App\Models\ProFreeBump;
use App\Models\ServicePackage;
use App\Models\ServicePurchase;
use App\Models\Shop;
use App\Models\ShopSanction;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Dịch vụ tin đăng đang chạy: kích hoạt, đẩy tin theo lịch, tạm dừng khi gian hàng bị chế tài, kết thúc.
 *
 * A paid purchase gives one boost (activate). The same timed service bought again waits for the one before it, so no
 * paid day is lost. BUMP moves the listing up at once, then every bump_every_minutes until none remain; a listing not
 * on sale then keeps its bumps until it is. A shop under "Giảm đề xuất", "Tạm ẩn" or "Khóa" (or suspended) cannot buy
 * and its services stop; they go on with the time left afterwards (syncShop). A running Mall shop gives free bumps each
 * Vietnam month (freeBump), as many as the highest running tier's purchase says; unused ones do not carry over.
 * Mall tiers (PRO_SHOP): a tier bought while a lower one runs starts at once and the lower ones move later by its
 * length, so no paid day is lost; the same or a lower tier waits for those of the same or a higher tier.
 * Lock order: account, shop, product, boost.
 */
class ListingBoostService
{
    private const BLOCKING = [ShopSanctionType::DEMOTE->value, ShopSanctionType::HIDE->value, ShopSanctionType::LOCK->value];

    public function __construct(private AuditService $audit, private ShopNotifier $notifier) {}

    /** Gian hàng đang bị chế tài làm dừng dịch vụ (giảm đề xuất, ẩn, khóa). */
    public static function blocked(Shop $shop): bool
    {
        return $shop->status === ShopStatus::SUSPENDED || ShopSanction::inForce()->where('shop_id', $shop->id)->whereIn('type', self::BLOCKING)->exists();
    }

    /** Gói Mall đang chạy của gian hàng: hạng cao nhất, cùng hạng thì cái bắt đầu sớm nhất. */
    public static function runningPro(Shop $shop): ?ListingBoost
    {
        return ListingBoost::running()->where('shop_id', $shop->id)->where('type', ServicePackageType::PRO_SHOP)
            ->orderByRaw(MallTier::rankSql('mall_tier').' DESC')->orderBy('starts_at')->orderBy('id')->first();
    }

    /**
     * Lượt đẩy tin miễn phí tháng này của Cửa hàng Pro (null: gian hàng không có Pro đang chạy).
     *
     * As many as the running Pro purchase gave (its snapshot; purchases made before this benefit existed get the
     * default), counted by Vietnam month, so what is left does not carry over.
     *
     * @return array{month: string, allowance: int, used: int, left: int}|null
     */
    public static function freeBumps(Shop $shop, ?ListingBoost $pro = null): ?array
    {
        $pro ??= self::runningPro($shop);
        if ($pro === null) {
            return null;
        }
        $allowance = (int) ($pro->purchase->snapshot['free_bumps_per_month'] ?? ServicePackage::FREE_BUMPS_DEFAULT);
        $month = now(SellerReportRange::TIMEZONE)->format('Y-m');
        $used = ProFreeBump::where('shop_id', $shop->id)->where('month', $month)->count();

        return ['month' => $month, 'allowance' => $allowance, 'used' => $used, 'left' => max(0, $allowance - $used)];
    }

    /** Dùng một lượt đẩy tin miễn phí của Cửa hàng Pro cho một tin đang hiển thị. */
    public function freeBump(User $user, int|string $productId): array
    {
        return DB::transaction(function () use ($user, $productId): array {
            $owner = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $shop = Shop::where('owner_id', $owner->id)->lockForUpdate()->firstOrFail();
            abort_if(self::blocked($shop), 409, 'Gian hàng đang bị chế tài nên chưa dùng được lượt đẩy miễn phí.');
            $product = Product::where('shop_id', $shop->id)->whereKey($productId)->lockForUpdate()->first();
            abort_if($product === null, 422, 'Hãy chọn một tin đăng của gian hàng.');
            abort_unless(app(ProductQuery::class)->publicVisible()->whereKey($product->id)->exists(), 409, 'Tin này chưa hiển thị trên sàn nên chưa đẩy được.');
            $running = self::runningPro($shop);
            abort_if($running === null, 409, 'Lượt đẩy miễn phí dành cho gian hàng Mall đang chạy.');
            $pro = ListingBoost::whereKey($running->id)->lockForUpdate()->firstOrFail();
            $state = self::freeBumps($shop, $pro);
            abort_if($state['left'] < 1, 409, 'Bạn đã dùng hết lượt đẩy miễn phí của tháng này.');
            ProFreeBump::create(['shop_id' => $shop->id, 'listing_boost_id' => $pro->id, 'product_id' => $product->id, 'month' => $state['month']]);
            DB::table('products')->where('id', $product->id)->update(['bumped_at' => now()->format('Y-m-d H:i:s.u')]);
            $this->audit->record($owner, 'products', $product->id, 'boost.free_bump', null, null, 'Pro '.$pro->id.', '.$state['month'].', left: '.($state['left'] - 1));

            return self::freeBumps($shop, $pro);
        }, 3);
    }

    /**
     * Kích hoạt dịch vụ của một lượt mua đã trả tiền.
     *
     * Inside the caller's transaction, with the shop row locked. What the buyer gets comes from the snapshot, never
     * from the package as it is now.
     */
    public function activate(ServicePurchase $purchase, Shop $shop): ListingBoost
    {
        $bought = $purchase->snapshot;
        $type = ServicePackageType::from($bought['type']);
        $bump = $type === ServicePackageType::BUMP;
        $product = $purchase->product_id ? Product::withTrashed()->whereKey($purchase->product_id)->lockForUpdate()->firstOrFail() : null;
        $now = now();
        $blocked = self::blocked($shop);
        $tier = $type === ServicePackageType::PRO_SHOP ? MallTier::tryFrom((string) ($bought['mall_tier'] ?? '')) ?? MallTier::BRONZE : null;
        $start = $bump ? $now : $this->nextStart($type, $shop, $product, $now, $tier);
        $days = (int) $bought['duration_days'];
        if ($tier !== null) {
            $this->makeRoom($shop, $tier, $start, $start->copy()->addDays($days));
        }
        $count = (int) $bought['bump_count'];
        $boost = ListingBoost::create(['product_id' => $product?->id, 'shop_id' => $shop->id, 'service_package_id' => $purchase->service_package_id, 'service_purchase_id' => $purchase->id,
            'type' => $type, 'mall_tier' => $tier, 'starts_at' => $start, 'ends_at' => $bump ? null : $start->copy()->addDays($days),
            ...($bump ? ['remaining_bumps' => $count, 'bump_every_minutes' => $count > 1 ? max(1, intdiv($days * 1440, $count)) : null, 'next_bump_at' => $now] : []),
            'status' => $blocked ? ListingBoost::PAUSED : ListingBoost::ACTIVE, 'paused_at' => $blocked ? $now : null]);
        $this->audit->record(null, 'listing_boosts', $boost->id, 'boost.activated', null, $boost->status, $bought['code'].' purchase '.$purchase->id);
        if ($bump && ! $blocked && $this->onSale($product)) {
            $this->bump($boost, $product);
        }

        return $boost;
    }

    /**
     * Lúc bắt đầu của dịch vụ có hạn: ngay bây giờ, hoặc nối sau dịch vụ cùng loại còn chạy của cùng tin. Gói Mall chỉ
     * nối sau gói cùng hạng hoặc hạng cao hơn.
     */
    private function nextStart(ServicePackageType $type, Shop $shop, ?Product $product, CarbonInterface $now, ?MallTier $tier = null): CarbonInterface
    {
        return ListingBoost::where('shop_id', $shop->id)->where('type', $type)->where('product_id', $product?->id)
            ->whereIn('status', [ListingBoost::ACTIVE, ListingBoost::PAUSED])->orderBy('id')->lockForUpdate()->get()
            ->filter(fn (ListingBoost $row): bool => $tier === null || ($row->mall_tier ?? MallTier::BRONZE)->rank() >= $tier->rank())
            // A paused one ends later by the time it has been stopped so far.
            ->map(fn (ListingBoost $row): CarbonInterface => $row->status === ListingBoost::PAUSED ? $this->shift($row->ends_at, $row->paused_at, $now) : $row->ends_at)
            ->push($now)->max();
    }

    /**
     * Gói Mall hạng thấp hơn còn chạy sau lúc bắt đầu của gói mới: lùi lại đúng bằng độ dài gói mới (phần chưa dùng
     * chạy tiếp khi gói mới hết), nên không mất ngày nào đã trả.
     */
    private function makeRoom(Shop $shop, MallTier $tier, CarbonInterface $start, CarbonInterface $end): void
    {
        $length = (int) $start->diffInMicroseconds($end);
        $lower = ListingBoost::where('shop_id', $shop->id)->where('type', ServicePackageType::PRO_SHOP)
            ->whereIn('status', [ListingBoost::ACTIVE, ListingBoost::PAUSED])->where('ends_at', '>', $start->format('Y-m-d H:i:s.u'))
            ->orderBy('id')->lockForUpdate()->get()
            ->filter(fn (ListingBoost $row): bool => ($row->mall_tier ?? MallTier::BRONZE)->rank() < $tier->rank());
        foreach ($lower as $row) {
            $row->forceFill(['starts_at' => $row->starts_at->gte($start) ? $row->starts_at->copy()->addMicroseconds($length) : $row->starts_at,
                'ends_at' => $row->ends_at->copy()->addMicroseconds($length)])->save();
            $this->audit->record(null, 'listing_boosts', $row->id, 'boost.mall_deferred', $row->status, $row->status,
                'Chờ '.$tier->label().' chạy xong, giữ nguyên số ngày còn lại.');
        }
    }

    private function onSale(?Product $product): bool
    {
        return $product !== null && ! $product->trashed() && $product->status === ProductStatus::ACTIVE && $product->stock_quantity > 0;
    }

    /** Đẩy tin lên đầu một lần và hẹn lần sau (tin và dịch vụ đã khóa dòng). */
    private function bump(ListingBoost $boost, Product $product): void
    {
        $now = now();
        // Straight to the table: a bump is not an edit of the listing (updated_at guards the seller's own edits).
        DB::table('products')->where('id', $product->id)->update(['bumped_at' => $now->format('Y-m-d H:i:s.u')]);
        $left = $boost->remaining_bumps - 1;
        $boost->forceFill(['remaining_bumps' => $left, 'next_bump_at' => $left > 0 ? $now->copy()->addMinutes($boost->bump_every_minutes ?? 1440) : null,
            ...($left > 0 ? [] : ['status' => ListingBoost::EXPIRED, 'ends_at' => $now])])->save();
        $this->audit->record(null, 'listing_boosts', $boost->id, 'boost.bumped', null, $boost->status, 'product '.$product->id.', bumps left: '.$left);
    }

    /**
     * Các lần đẩy tin đã đến giờ (bộ lập lịch). Each in its own transaction, checked again under the locks.
     *
     * @return int how many listings were bumped
     */
    public function bumpDue(int $limit = 200): int
    {
        $rows = ListingBoost::where('status', ListingBoost::ACTIVE)->where('next_bump_at', '<=', now()->format('Y-m-d H:i:s.u'))
            ->whereIn('product_id', Product::where('status', ProductStatus::ACTIVE)->where('stock_quantity', '>', 0)->select('id'))
            ->orderBy('next_bump_at')->orderBy('id')->limit($limit)->get(['id', 'shop_id', 'product_id']);
        $done = 0;
        foreach ($rows as $row) {
            $done += DB::transaction(function () use ($row): int {
                $shop = Shop::withTrashed()->whereKey($row->shop_id)->lockForUpdate()->firstOrFail();
                $product = Product::withTrashed()->whereKey($row->product_id)->lockForUpdate()->firstOrFail();
                if (self::blocked($shop)) {
                    $this->syncShop($shop);

                    return 0;
                }
                $boost = ListingBoost::whereKey($row->id)->lockForUpdate()->firstOrFail();
                if ($boost->status !== ListingBoost::ACTIVE || $boost->next_bump_at === null || $boost->next_bump_at->isFuture() || ! $this->onSale($product)) {
                    return 0;
                }
                $this->bump($boost, $product);
                if ($boost->status === ListingBoost::EXPIRED) {
                    $this->finished($boost, $shop, $product);
                }

                return 1;
            }, 3);
        }

        return $done;
    }

    /** Kết thúc dịch vụ đã hết hạn và báo cho người bán. */
    public function expire(int $limit = 500): int
    {
        $rows = ListingBoost::where('status', ListingBoost::ACTIVE)->where('ends_at', '<=', now()->format('Y-m-d H:i:s.u'))
            ->orderBy('ends_at')->orderBy('id')->limit($limit)->get(['id', 'shop_id']);
        $done = 0;
        foreach ($rows as $row) {
            $done += DB::transaction(function () use ($row): int {
                $shop = Shop::withTrashed()->whereKey($row->shop_id)->lockForUpdate()->firstOrFail();
                $boost = ListingBoost::whereKey($row->id)->lockForUpdate()->firstOrFail();
                if ($boost->status !== ListingBoost::ACTIVE || $boost->ends_at->isFuture()) {
                    return 0;
                }
                $boost->forceFill(['status' => ListingBoost::EXPIRED])->save();
                $this->audit->record(null, 'listing_boosts', $boost->id, 'boost.expired', ListingBoost::ACTIVE, ListingBoost::EXPIRED, null);
                $this->finished($boost, $shop, $boost->product);

                return 1;
            }, 3);
        }

        return $done;
    }

    private function finished(ListingBoost $boost, Shop $shop, ?Product $product): void
    {
        $name = $boost->purchase->snapshot['name'];
        $this->notifier->owner($shop, 'SERVICE_ENDED', 'service-ended|'.$boost->id,
            $product ? "Dịch vụ \"{$name}\" của tin \"{$product->name}\" đã kết thúc." : "Dịch vụ \"{$name}\" của gian hàng đã kết thúc.", '/seller/services');
    }

    /**
     * Dừng hoặc chạy tiếp mọi dịch vụ của gian hàng theo tình trạng chế tài hiện tại.
     *
     * Inside the caller's transaction, with the shop row locked. Called when a sanction starts or ends, when the shop
     * is suspended or reopened, and by the scheduler. Running on moves the dates by the length of the stop.
     */
    public function syncShop(Shop $shop, ?User $actor = null): int
    {
        $blocked = self::blocked($shop);
        $rows = ListingBoost::where('shop_id', $shop->id)->where('status', $blocked ? ListingBoost::ACTIVE : ListingBoost::PAUSED)->orderBy('id')->lockForUpdate()->get();
        $now = now();
        $changed = 0;
        foreach ($rows as $boost) {
            if ($blocked) {
                // Already over: expire() ends it, there is no time left to keep.
                if ($boost->ends_at !== null && $boost->ends_at->lte($now)) {
                    continue;
                }
                $boost->forceFill(['status' => ListingBoost::PAUSED, 'paused_at' => $now])->save();
                $this->audit->record($actor, 'listing_boosts', $boost->id, 'boost.paused', ListingBoost::ACTIVE, ListingBoost::PAUSED, 'Gian hàng đang bị chế tài.');
            } else {
                $from = $boost->paused_at;
                $boost->forceFill(['status' => ListingBoost::ACTIVE, 'paused_at' => null,
                    'starts_at' => $boost->starts_at->gte($from) ? $this->shift($boost->starts_at, $from, $now) : $boost->starts_at,
                    'ends_at' => $this->shift($boost->ends_at, $from, $now), 'next_bump_at' => $this->shift($boost->next_bump_at, $from, $now)])->save();
                $this->audit->record($actor, 'listing_boosts', $boost->id, 'boost.resumed', ListingBoost::PAUSED, ListingBoost::ACTIVE, 'Hết chế tài, chạy tiếp thời gian còn lại.');
            }
            $changed++;
        }

        return $changed;
    }

    /** Lùi một mốc thời gian đúng bằng khoảng đã dừng. */
    private function shift(?CarbonInterface $at, CarbonInterface $from, CarbonInterface $now): ?CarbonInterface
    {
        return $at?->copy()->addMicroseconds((int) $from->diffInMicroseconds($now));
    }

    /** Quét lại các gian hàng có dịch vụ lệch với tình trạng chế tài (chế tài đặt ngoài luồng, hoặc vừa hết hạn). */
    public function syncShops(): int
    {
        $sanctioned = ShopSanction::inForce()->whereIn('type', self::BLOCKING)->select('shop_id');
        $ids = ListingBoost::where('status', ListingBoost::PAUSED)->whereNotIn('shop_id', $sanctioned)
            ->whereNotIn('shop_id', Shop::withTrashed()->where('status', ShopStatus::SUSPENDED)->select('id'))->distinct()->pluck('shop_id')
            ->merge(ListingBoost::where('status', ListingBoost::ACTIVE)->where(fn ($q) => $q->whereIn('shop_id', $sanctioned)
                ->orWhereIn('shop_id', Shop::withTrashed()->where('status', ShopStatus::SUSPENDED)->select('id')))->distinct()->pluck('shop_id'))->unique();
        $changed = 0;
        foreach ($ids as $id) {
            $changed += DB::transaction(fn (): int => $this->syncShop(Shop::withTrashed()->whereKey($id)->lockForUpdate()->firstOrFail()), 3);
        }

        return $changed;
    }
}
