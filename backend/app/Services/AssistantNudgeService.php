<?php

namespace App\Services;

use App\Enums\AssistantNudgeType as Type;
use App\Enums\AuctionStatus;
use App\Enums\MallTier;
use App\Enums\ProductStatus;
use App\Enums\ServicePackageType;
use App\Enums\ShopStatus;
use App\Enums\UserActivityAction;
use App\Enums\UserStatus;
use App\Events\AssistantNudgeCreated;
use App\Models\AssistantNudge;
use App\Models\AssistantSituation;
use App\Models\Auction;
use App\Models\AuctionWatcher;
use App\Models\Bid;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\ListingBoost;
use App\Models\Product;
use App\Models\ServicePackage;
use App\Models\Shop;
use App\Models\User;
use App\Models\UserActivity;
use App\Models\Voucher;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Lời chào và gợi ý chủ động của Passi.
 *
 * A nudge is a short bubble by the chat button with quick replies; a reply opens a page, sets "Nhắc tôi" or opens
 * the chat with a question filled in (only then is Gemini asked). The words, and which types are on, come from AssistantMessages
 * (edited in /admin/content).
 * A greeting when a visit starts (one a browser session), simple-rule nudges the browser asks for (three a session),
 * and server nudges broadcast on the user's private channel after the transaction commits. Never for an account
 * with the switch off; a type the user (or guest key) closed or put off rests for 24 hours; the same event is never
 * sent twice; listings of demoted shops are never offered. Reminders asked for with "Nhắc tôi" skip the rests and limits. Important events still go through the normal notifications too.
 */
class AssistantNudgeService
{
    /**
     * Có được gửi loại này cho người dùng (hoặc khách) không: tài khoản, công tắc, thời gian nghỉ.
     */
    public function allowed(?User $user, Type $type, ?string $guest = null): bool
    {
        if (! AssistantMessages::enabled($type)) {
            return false;
        }
        $since = now()->subHours((int) config('assistant.cooldown_hours'));
        if ($user) {
            return $user->status === UserStatus::ACTIVE && ! $user->trashed() && $user->proactive_suggestions !== false
                && ($type->asked() || $type === Type::CUSTOM || ! AssistantNudge::where('user_id', $user->id)->where('type', $type)->where('dismissed_at', '>=', $since)->exists());
        }

        // Situations administrators made rest one by one (situation()), not all together.
        return $guest !== null && in_array($type, Type::forGuests(), true)
            && ($type === Type::CUSTOM || ! AssistantNudge::where('guest_key', $guest)->whereNull('user_id')->where('type', $type)->where('dismissed_at', '>=', $since)->exists());
    }

    /**
     * Gian hàng có được Passi mời chào không: đang mở, không bị ẩn, không bị hạ hạng.
     */
    public static function promotable(int $shopId): bool
    {
        return Shop::whereKey($shopId)->where('status', ShopStatus::ACTIVE)->whereNull('sanction_hidden_at')->exists()
            && ! Shop::demoted()->whereKey($shopId)->exists();
    }

    /**
     * Tạo một gợi ý phía máy chủ và phát qua kênh riêng sau khi giao dịch lưu xong.
     */
    public function push(int $userId, Type $type, array $payload, string $key): ?AssistantNudge
    {
        $user = User::find($userId);
        if (! $user || ! $this->allowed($user, $type)
            || AssistantNudge::where('user_id', $userId)->where('type', $type)->where('dedupe_key', $key)->where('created_at', '>=', now()->subHours((int) config('assistant.cooldown_hours')))->exists()) {
            return null;
        }
        $nudge = AssistantNudge::create(['user_id' => $userId, 'type' => $type, 'payload' => $payload, 'dedupe_key' => $key]);
        event(new AssistantNudgeCreated($userId, $this->present($nudge)));

        return $nudge;
    }

    /**
     * Lời chào khi vào sàn: một lần mỗi phiên trình duyệt, đã hiển thị ngay.
     *
     * A first visit gets the welcome; then, in order: the item seen last is still there, auctions opening within a day,
     * customer offers running (with a greeting for the time of day). Null when there is nothing to say.
     */
    public function greeting(?User $user, ?string $guest, string $session): ?AssistantNudge
    {
        if ($user === null && $guest === null) {
            return null;
        }
        $mine = fn (): Builder => $user ? AssistantNudge::where('user_id', $user->id) : AssistantNudge::where('guest_key', $guest)->whereNull('user_id');
        if ($mine()->where('session_key', $session)->whereIn('type', Type::greetings())->exists()) {
            return null;
        }
        $first = ! $mine()->exists() && ($user === null || ! UserActivity::where('user_id', $user->id)->exists());
        $candidates = [
            Type::GREET_NEW->value => fn (): ?array => $first ? ['first' => true] : null,
            Type::GREET_RETURN->value => fn (): ?array => $user ? $this->returning($user) : null,
            Type::GREET_AUCTIONS->value => fn (): ?array => $this->openingSoon($user),
            Type::GREET_OFFERS->value => fn (): ?array => $this->offers(),
        ];
        foreach (Type::greetings() as $type) {
            if (! $this->allowed($user, $type, $guest)) {
                continue;
            }
            $payload = $candidates[$type->value]();
            if ($payload !== null) {
                // Every greeting also introduces an auction (running now or opening soon), unless it is about auctions.
                if ($type !== Type::GREET_AUCTIONS && ($spot = $this->spotlight($user)) !== null) {
                    $payload = [...$payload, ...$spot];
                }

                return AssistantNudge::create(['user_id' => $user?->id, 'guest_key' => $user ? null : $guest, 'session_key' => $session,
                    'type' => $type, 'payload' => $payload, 'shown_at' => now()]);
            }
        }

        return null;
    }

    /** Món xem gần nhất vẫn còn bán (không sắp/đang đấu giá: lời chào phiên đấu giá nói thay), và số món cùng danh mục đăng sau lần xem đó. */
    private function returning(User $user): ?array
    {
        $last = UserActivity::where('user_id', $user->id)->where('action', UserActivityAction::VIEW_PRODUCT)->orderByDesc('created_at')->orderByDesc('id')->first();
        $product = $last ? app(ProductQuery::class)->publicVisible()->whereKey($last->target_id)->first() : null;
        if (! $product || ! self::promotable((int) $product->shop_id)
            || Auction::where('product_id', $product->id)->whereIn('status', [AuctionStatus::SCHEDULED, AuctionStatus::LIVE])->exists()) {
            return null;
        }
        $count = app(ProductQuery::class)->publicVisible()->where('category_id', $product->category_id)->where('products.id', '!=', $product->id)
            ->where('published_at', '>', $last->created_at->format('Y-m-d H:i:s.u'))->count();

        return [...$this->productPayload($product), 'user' => $user->name, 'count' => $count, ...($count === 0 ? ['variant' => 'alone'] : [])];
    }

    /** Phiên đấu giá mở trong 24 giờ tới, ưu tiên món người dùng từng xem rồi danh mục hay xem. */
    private function openingSoon(?User $user): ?array
    {
        $auctions = $this->auctions(AuctionStatus::SCHEDULED);
        if ($auctions->isEmpty()) {
            return null;
        }
        [$pick, $viewed] = $this->pick($auctions, $user);

        return ['count' => $auctions->count(), 'auction_id' => (string) $pick->id, 'name' => $pick->product->name, 'time' => $this->clock($pick->starts_at),
            ...($viewed ? [] : ['variant' => 'any'])];
    }

    /**
     * Phiên đấu giá công khai của gian hàng được giới thiệu: đang diễn ra (kết thúc sớm nhất trước) hoặc sắp mở
     * trong cửa sổ cấu hình (mở sớm nhất trước).
     */
    private function auctions(AuctionStatus $status): Collection
    {
        $now = now()->format('Y-m-d H:i:s.u');
        $query = app(AuctionService::class)->publicQuery()->where('status', $status)->with('product:id,name,slug,shop_id,category_id');
        $query = $status === AuctionStatus::LIVE
            ? $query->where('ends_at', '>', $now)->orderBy('ends_at')
            : $query->where('starts_at', '>', $now)->where('starts_at', '<=', now()->addHours((int) config('assistant.auction_soon_hours'))->format('Y-m-d H:i:s.u'))->orderBy('starts_at');

        return $query->orderBy('id')->limit(50)->get()->filter(fn (Auction $auction): bool => self::promotable((int) $auction->product->shop_id))->values();
    }

    /**
     * Phiên hợp người dùng nhất: món họ từng xem, rồi cùng danh mục món đã xem, rồi phiên đầu danh sách.
     *
     * @return array{0: Auction, 1: ?Auction} the pick, and the auction of an item the user looked at (if any)
     */
    private function pick(Collection $auctions, ?User $user): array
    {
        $seen = $user ? UserActivity::where('user_id', $user->id)->where('action', UserActivityAction::VIEW_PRODUCT)->pluck('target_id')->map(fn ($id): int => (int) $id)->all() : [];
        $categories = $seen === [] ? [] : Product::withTrashed()->whereIn('id', $seen)->pluck('category_id')->map(fn ($id): int => (int) $id)->all();
        $viewed = $auctions->first(fn (Auction $auction): bool => in_array((int) $auction->product_id, $seen, true));

        return [$viewed ?? $auctions->first(fn (Auction $auction): bool => in_array((int) $auction->product->category_id, $categories, true)) ?? $auctions->first(), $viewed];
    }

    /**
     * Một phiên để Passi giới thiệu: đang diễn ra nếu có, không thì sắp mở. Null khi không có phiên nào.
     *
     * @return array{spot: string, spot_count: int, spot_id: string, spot_name: string, spot_time: string, spot_price: string}|null
     */
    private function spotlight(?User $user): ?array
    {
        $live = $this->auctions(AuctionStatus::LIVE);
        $auctions = $live->isNotEmpty() ? $live : $this->auctions(AuctionStatus::SCHEDULED);
        if ($auctions->isEmpty()) {
            return null;
        }
        [$pick] = $this->pick($auctions, $user);
        $running = $pick->status === AuctionStatus::LIVE;

        return ['spot' => $running ? 'live' : 'upcoming', 'spot_count' => $auctions->count(), 'spot_id' => (string) $pick->id, 'spot_name' => $pick->product->name,
            'spot_time' => $this->clock($running ? $pick->ends_at : $pick->starts_at), 'spot_price' => bcadd((string) ($running ? $pick->current_price : $pick->start_price), '0', 2)];
    }

    /** Số ưu đãi khách hàng (mã công khai của sàn) còn dùng được hôm nay, kèm lời chào theo buổi. */
    private function offers(): ?array
    {
        $now = now()->format('Y-m-d H:i:s.u');
        $count = Voucher::where('scope', Voucher::PLATFORM)->where('visibility', Voucher::PUBLIC)->where('status', Voucher::ACTIVE)
            ->where('starts_at', '<=', $now)->where('ends_at', '>', $now)
            ->where(fn ($q) => $q->whereNull('usage_limit')->orWhereColumn('used_count', '<', 'usage_limit'))->count();
        if ($count === 0) {
            return null;
        }

        return ['count' => $count, 'hello' => self::hello()];
    }

    /** Buổi trong ngày (giờ Việt Nam) cho {lời chào}: trước 11 giờ, trước 14 giờ, trước 18 giờ, rồi buổi tối. */
    private static function hello(): string
    {
        $hour = (int) now()->setTimezone(SellerReportRange::TIMEZONE)->format('G');

        return match (true) {
            $hour < 11 => 'morning', $hour < 14 => 'noon', $hour < 18 => 'afternoon', default => 'evening',
        };
    }

    /**
     * Tình huống quản trị viên tạo: đang bật, trong thời gian hiển thị, đúng người xem, chưa nói trong lượt truy cập này.
     *
     * The page and the seconds of waiting are the browser's to keep (as for the other invitations it asks for). Closed
     * or put off, this situation (not the others) rests for the cooldown.
     */
    private function situation(?User $user, ?string $guest, ?string $session, int $id): ?array
    {
        $situation = AssistantSituation::find($id);
        if (! $situation || ! $situation->running() || ($situation->audience === 'USERS' && ! $user) || ($situation->audience === 'GUESTS' && $user)) {
            return null;
        }
        $said = fn (): Builder => ($user ? AssistantNudge::where('user_id', $user->id) : AssistantNudge::where('guest_key', $guest)->whereNull('user_id'))
            ->where('type', Type::CUSTOM)->where('payload->situation', $id);
        if ($said()->where('dismissed_at', '>=', now()->subHours((int) config('assistant.cooldown_hours')))->exists()
            || ($session !== null && $said()->where('session_key', $session)->exists())) {
            return null;
        }

        return ['situation' => $id, 'user' => $user?->name ?? 'bạn', 'hello' => self::hello()];
    }

    /**
     * Gợi ý do trình duyệt xin (luật đơn giản, không gọi Gemini): đã hiển thị ngay.
     *
     * Returns null when it should not be shown: switch off, resting, three this session already, nothing useful
     * to say, or a listing Passi does not offer.
     */
    public function fromClient(?User $user, ?string $guest, ?string $session, Type $type, array $data): ?AssistantNudge
    {
        if (! in_array($type, Type::client(), true) || ! $this->allowed($user, $type, $guest)) {
            return null;
        }
        if ($session !== null) {
            $owner = $user ? AssistantNudge::where('user_id', $user->id) : AssistantNudge::where('guest_key', $guest)->whereNull('user_id');
            if ($owner->where('session_key', $session)->whereIn('type', Type::client())->count() >= (int) config('assistant.session_limit')) {
                return null;
            }
        }
        $product = fn (): ?Product => app(ProductQuery::class)->publicVisible()->where('slug', $data['slug'] ?? '')->first();
        $payload = match ($type) {
            Type::PRODUCT_DWELL => $this->dwell($product()),
            Type::SEARCH_EMPTY => ['keyword' => mb_substr(trim((string) ($data['keyword'] ?? '')), 0, 100)],
            Type::PRICE_HINT => $user ? $this->priceHint($data) : null,
            Type::AUCTION_UPCOMING => $this->upcoming($product()),
            Type::CART_COMBINE => $user ? $this->cart($user) : null,
            Type::AUCTION_SPOTLIGHT => ($spot = $this->spotlight($user)) ? [...$spot, 'variant' => $spot['spot'], 'auction_id' => $spot['spot_id']] : null,
            Type::PRODUCT_SPOTLIGHT => $this->productSpotlight($user, $guest, $session, isset($data['slug']) ? $product() : null),
            Type::CUSTOM => $this->situation($user, $guest, $session, (int) ($data['situation'] ?? 0)),
        };
        if ($payload === null || ($payload['keyword'] ?? null) === '') {
            return null;
        }

        return AssistantNudge::create(['user_id' => $user?->id, 'guest_key' => $user ? null : $guest, 'session_key' => $session,
            'type' => $type, 'payload' => $payload, 'shown_at' => now()]);
    }

    /**
     * Mời một món khác sau khi lời mời trước không được trả lời (15 giây).
     *
     * A listing for sale now (not held by an auction) from a shop Passi may promote, not offered before in this browser
     * session and not the one on screen. Paid listings come first (Tin ưu tiên or Tin nổi bật running, or a running
     * Pro shop), then the kind of item being looked at (the listing on screen, else what the user viewed lately),
     * then the most recently renewed. Null when nothing is left to offer.
     */
    private function productSpotlight(?User $user, ?string $guest, ?string $session, ?Product $current): ?array
    {
        $offered = [];
        if ($session !== null) {
            $owner = $user ? AssistantNudge::where('user_id', $user->id) : AssistantNudge::where('guest_key', $guest)->whereNull('user_id');
            $offered = $owner->where('session_key', $session)->where('type', Type::PRODUCT_SPOTLIGHT)->get(['payload'])
                ->map(fn (AssistantNudge $row): ?string => $row->payload['slug'] ?? null)->filter()->values()->all();
        }
        $categories = $current ? [(int) $current->category_id] : ($user ? Product::withTrashed()->whereIn('id', UserActivity::where('user_id', $user->id)
            ->where('action', UserActivityAction::VIEW_PRODUCT)->orderByDesc('id')->limit(20)->pluck('target_id'))->pluck('category_id')->map(fn ($id): int => (int) $id)->unique()->values()->all() : []);
        $listing = ListingBoost::selectRaw('COUNT(*)')->running()->whereColumn('listing_boosts.product_id', 'products.id')
            ->whereIn('listing_boosts.type', [ServicePackageType::PRIORITY->value, ServicePackageType::HIGHLIGHT->value]);
        // The shop's highest running Mall tier (0: none): Mall Vàng is offered first.
        $pro = ListingBoost::selectRaw('COALESCE(MAX('.MallTier::rankSql('listing_boosts.mall_tier').'), 0)')->running()->whereColumn('listing_boosts.shop_id', 'products.shop_id')->where('listing_boosts.type', ServicePackageType::PRO_SHOP->value);
        $query = app(AdvisorCatalog::class)->listings()->whereNotIn('products.slug', $offered)
            ->when($current, fn (Builder $q): Builder => $q->where('products.id', '!=', $current->id))
            ->select('products.*')->selectSub($listing, 'paid_listing')->selectSub($pro, 'paid_shop')
            ->orderByRaw('(paid_shop = '.MallTier::GOLD->rank().') DESC')->orderByRaw('(paid_listing + paid_shop > 0) DESC');
        if ($categories !== []) {
            $query->orderByRaw('products.category_id IN ('.implode(',', array_map('intval', $categories)).') DESC');
        }
        $pick = $query->orderByRaw('COALESCE(products.bumped_at, products.created_at) DESC')->orderByDesc('products.id')->limit(30)->get()
            ->first(fn (Product $product): bool => self::promotable((int) $product->shop_id));
        if (! $pick) {
            return null;
        }
        $paid = (int) $pick->paid_listing + (int) $pick->paid_shop > 0;

        return [...$this->productPayload($pick), ...($paid ? ['variant' => 'sponsored'] : [])];
    }

    /**
     * Ở lâu trang sản phẩm: đang đấu giá thì mời đặt giá; rẻ hơn giá trung bình thì nói rõ; còn lại mời trả giá.
     */
    private function dwell(?Product $product): ?array
    {
        if (! $product || ! self::promotable((int) $product->shop_id)) {
            return null;
        }
        $payload = $this->productPayload($product);
        $live = Auction::where('product_id', $product->id)->where('status', AuctionStatus::LIVE)->first();
        if ($live) {
            return [...$payload, 'variant' => 'live', 'auction_id' => (string) $live->id, 'price' => bcadd((string) $live->current_price, '0', 2)];
        }
        $similar = app(ProductQuery::class)->publicVisible()->where('category_id', $product->category_id)->where('products.id', '!=', $product->id);
        $count = (clone $similar)->count();
        if ($count >= (int) config('assistant.average_min_listings')) {
            $average = bcdiv(bcadd((string) (clone $similar)->sum('price'), '0', 2), (string) $count, 2);
            if (bccomp($average, '0', 2) > 0) {
                $percent = bcdiv(bcmul(bcsub($average, $payload['price'], 2), '100', 2), $average, 0);
                if (bccomp($percent, (string) config('assistant.cheaper_percent'), 0) >= 0) {
                    return [...$payload, 'variant' => 'cheaper', 'percent' => $percent];
                }
            }
        }

        return $payload;
    }

    /** Món sắp lên sàn đấu giá (phiên chưa mở). */
    private function upcoming(?Product $product): ?array
    {
        if (! $product || ! self::promotable((int) $product->shop_id)) {
            return null;
        }
        $auction = Auction::where('product_id', $product->id)->where('status', AuctionStatus::SCHEDULED)
            ->where('starts_at', '>', now()->format('Y-m-d H:i:s.u'))->orderBy('starts_at')->first();

        return $auction ? ['auction_id' => (string) $auction->id, 'name' => $product->name, 'time' => $this->clock($auction->starts_at),
            'price' => bcadd((string) $auction->start_price, '0', 2)] : null;
    }

    /**
     * Giỏ hàng: gian hàng còn món khác để gộp đơn, và số mã giảm giá dùng được cho giỏ.
     */
    private function cart(User $user): ?array
    {
        $items = CartItem::whereHas('cart', fn ($cart) => $cart->where('user_id', $user->id))->with('product:id,shop_id')->get();
        if ($items->isEmpty()) {
            return null;
        }
        $inCart = $items->pluck('product_id')->all();
        $best = null;
        foreach ($items->pluck('product.shop_id')->filter()->unique() as $shopId) {
            if (! self::promotable((int) $shopId)) {
                continue;
            }
            $count = app(ProductQuery::class)->publicVisible()->where('shop_id', $shopId)->whereNotIn('products.id', $inCart)->count();
            if ($count > 0 && ($best === null || $count > $best['count'])) {
                $shop = Shop::find($shopId);
                $best = ['shop' => $shop->name, 'shop_slug' => $shop->slug, 'count' => $count];
            }
        }
        $options = app(VoucherService::class)->options($user, []);
        $vouchers = collect($options['platform'])->merge(collect((array) $options['shops'])->flatten(1))->where('usable', true)->count();
        if ($best === null) {
            return $vouchers > 0 ? ['vouchers' => $vouchers, 'variant' => 'only_vouchers'] : null;
        }

        return [...$best, ...($vouchers > 0 ? ['vouchers' => $vouchers, 'variant' => 'vouchers'] : [])];
    }

    /** Khoảng giá gợi ý cho tin đang đăng; null khi chưa đủ dữ liệu. */
    private function priceHint(array $data): ?array
    {
        $result = app(PriceSuggestionService::class)->suggest((int) $data['category_id'], $data['condition'] ?? null, (string) ($data['name'] ?? ''), isset($data['exclude_id']) ? (int) $data['exclude_id'] : null);
        if (! $result['enough']) {
            return null;
        }

        return ['name' => mb_substr(trim((string) ($data['name'] ?? '')), 0, 200), 'price' => bcadd((string) $data['price'], '0', 2), 'low' => $result['low'], 'high' => $result['high'], 'median' => $result['median']];
    }

    /**
     * Ghi người dùng đã thấy, đã bấm hoặc đã đóng gợi ý (mỗi mốc ghi một lần).
     */
    public function mark(AssistantNudge $nudge, string $event): AssistantNudge
    {
        return DB::transaction(function () use ($nudge, $event): AssistantNudge {
            $locked = AssistantNudge::whereKey($nudge->id)->lockForUpdate()->firstOrFail();
            $column = ['shown' => 'shown_at', 'clicked' => 'clicked_at', 'dismissed' => 'dismissed_at'][$event];
            if ($locked->{$column} === null) {
                $locked->forceFill([$column => now(), 'shown_at' => $locked->shown_at ?? now()])->save();
            }

            return $locked;
        });
    }

    /**
     * Các gợi ý phía máy chủ chưa hiển thị (khi người dùng vắng mặt lúc phát), mới nhất trước.
     *
     * @return Collection<int, AssistantNudge>
     */
    public function pending(User $user): Collection
    {
        if ($user->proactive_suggestions === false) {
            return collect();
        }
        $since = now()->subHours((int) config('assistant.cooldown_hours'));
        // Rows of invitation types that no longer exist stay in the table and are never read.
        // Nor are types an administrator turned off since.
        $known = array_values(array_map(fn (Type $type): string => $type->value, array_filter(Type::cases(), AssistantMessages::enabled(...))));
        $resting = AssistantNudge::where('user_id', $user->id)->whereIn('type', $known)->where('dismissed_at', '>=', $since)->distinct()->pluck('type')
            ->map(fn ($type): Type => $type instanceof Type ? $type : Type::from($type))->reject(fn (Type $type): bool => $type->asked())->map(fn (Type $type): string => $type->value)->all();

        return AssistantNudge::where('user_id', $user->id)->whereNull('shown_at')->whereNull('dismissed_at')->where('created_at', '>=', $since)
            ->whereIn('type', array_diff($known, $resting))->orderByDesc('created_at')->orderByDesc('id')->limit(3)->get();
    }

    /**
     * Tỉ lệ bấm của từng loại lời mời trong N ngày gần đây (cho trang quản trị).
     *
     * @return list<array{type: string, total: int, shown: int, clicked: int, dismissed: int, click_rate: string}>
     */
    public static function stats(int $days): array
    {
        $rows = AssistantNudge::where('created_at', '>=', now()->subDays($days)->format('Y-m-d H:i:s.u'))
            ->selectRaw('type, COUNT(*) AS total, COUNT(shown_at) AS shown, COUNT(clicked_at) AS clicked, COUNT(dismissed_at) AS dismissed')
            ->groupBy('type')->toBase()->get()->keyBy('type');

        return array_map(function (Type $type) use ($rows): array {
            $row = $rows[$type->value] ?? null;
            $shown = (int) ($row->shown ?? 0);
            $clicked = (int) ($row->clicked ?? 0);

            return ['type' => $type->value, 'total' => (int) ($row->total ?? 0), 'shown' => $shown, 'clicked' => $clicked, 'dismissed' => (int) ($row->dismissed ?? 0),
                'click_rate' => $shown > 0 ? bcdiv(bcmul((string) $clicked, '100', 2), (string) $shown, 1) : '0.0'];
        }, Type::cases());
    }

    /**
     * Nội dung hiển thị từ mẫu câu: lời chào hoặc lời mời và các câu trả lời nhanh.
     *
     * A reply carries 'question' (asked to Passi), 'to' (a page of the site) or 'action' "remind" with the auction.
     *
     * @return array{id: string, type: string, message: string, replies: list<array<string, string>>, created_at: string|null}
     */
    public function present(AssistantNudge $nudge): array
    {
        $p = $nudge->payload;
        // One of the set's lines that are on, the same one each time this invitation is shown.
        $seed = crc32((string) $nudge->id);
        $entry = ($nudge->type === Type::CUSTOM ? AssistantMessages::get('custom_'.(int) ($p['situation'] ?? 0), $seed)
            : AssistantMessages::get($nudge->type->value.(isset($p['variant']) ? '.'.$p['variant'] : ''), $seed) ?? AssistantMessages::get($nudge->type->value, $seed))
            ?? ['message' => '', 'replies' => []];
        $vars = [];
        foreach ($p as $key => $value) {
            $text = match (true) {
                is_array($value) => implode(', ', $value),
                in_array($key, ['price', 'old_price', 'low', 'high', 'spot_price'], true) => Money::vnd((string) $value),
                in_array($key, ['name', 'spot_name'], true) => '“'.$value.'”',
                default => (string) $value,
            };
            // ':slug' in the pages a reply opens, '{tên}' in the words.
            $vars[':'.$key] = $text;
            if (isset(AssistantMessages::PLACEHOLDERS[$key])) {
                $vars[AssistantMessages::PLACEHOLDERS[$key]] = $text;
            }
        }
        if (isset($p['hello'])) {
            $vars[AssistantMessages::PLACEHOLDERS['hello']] = (AssistantMessages::get('hello.'.$p['hello']) ?? AssistantMessages::get('hello.morning'))['message'];
        }
        if ($nudge->type === Type::PRICE_HINT) {
            $side = bccomp($p['price'], (string) $p['high'], 2) > 0 ? 'high' : (bccomp($p['price'], (string) $p['low'], 2) < 0 ? 'low' : 'within');
            $vars[AssistantMessages::PLACEHOLDERS['note']] = strtr(AssistantMessages::get('price_note.'.$side)['message'], $vars);
        }
        $message = strtr($entry['message'], $vars);
        $choices = $entry['replies'];
        if (isset($p['spot']) && in_array($nudge->type, Type::greetings(), true)) {
            // A greeting that also introduces an auction: one more sentence, and its quick reply among the three.
            $line = AssistantMessages::get('auction_line.'.$p['spot']);
            $message .= ' '.strtr($line['message'], $vars);
            $choices = [...array_slice($choices, 0, 2), ...$line['replies']];
        }
        $replies = [];
        foreach ($choices as $reply) {
            if (($reply['users'] ?? false) && $nudge->user_id === null) {
                continue;
            }
            $replies[] = ['label' => $reply['label'], ...match (true) {
                isset($reply['ask']) => ['question' => strtr($reply['ask'], $vars)],
                isset($reply['to']) => ['to' => strtr($reply['to'], $vars)],
                default => ['action' => 'remind', 'auction_id' => (string) ($p['auction_id'] ?? '')],
            }];
        }

        return ['id' => (string) $nudge->id, 'type' => $nudge->type->value, 'message' => $message, 'replies' => $replies,
            ...($nudge->type === Type::CUSTOM ? ['situation' => (string) ($p['situation'] ?? '')] : []), 'created_at' => $nudge->created_at?->toISOString()];
    }

    /** Giờ Việt Nam dạng 19:30 hôm nay, hoặc 19:30 25/12 với ngày khác. */
    private function clock(CarbonInterface $at): string
    {
        $local = $at->copy()->setTimezone(SellerReportRange::TIMEZONE);

        return $local->isSameDay(now()->setTimezone(SellerReportRange::TIMEZONE)) ? $local->format('H:i') : $local->format('H:i d/m');
    }

    /** Tên, đường dẫn, giá của một món đang bán. */
    private function productPayload(?Product $product): ?array
    {
        return $product ? ['slug' => $product->slug, 'name' => $product->name, 'price' => bcadd((string) $product->price, '0', 2)] : null;
    }

    /** Bị trả giá cao hơn trong phiên đấu giá. */
    public function outbid(Auction $auction, Bid $newBid, Bid $previous): void
    {
        if ($previous->user_id !== $newBid->user_id) {
            $this->push($previous->user_id, Type::OUTBID, ['auction_id' => (string) $auction->id, 'name' => $auction->product->name, 'price' => bcadd((string) $newBid->amount, '0', 2)], 'bid:'.$newBid->id);
        }
    }

    /**
     * Món trong giỏ hoặc vừa xem giảm giá, hoặc sắp hết hàng.
     */
    public function productChanged(Product $product, string $oldPrice, int $oldStock): void
    {
        if ($product->status !== ProductStatus::ACTIVE || ! self::promotable((int) $product->shop_id)) {
            return;
        }
        $low = (int) config('assistant.low_stock');
        $cheaper = bccomp((string) $product->price, $oldPrice, 2) < 0;
        $scarce = $product->stock_quantity > 0 && $product->stock_quantity <= $low && $oldStock > $product->stock_quantity && $oldStock > $low;
        if (! $cheaper && ! $scarce) {
            return;
        }
        $payload = $this->productPayload($product);
        foreach ($this->interested($product) as $userId) {
            if ($cheaper) {
                $this->push($userId, Type::PRICE_DROP, [...$payload, 'old_price' => bcadd($oldPrice, '0', 2)], 'price:'.$product->id.':'.$payload['price']);
            }
            if ($scarce) {
                $this->push($userId, Type::LOW_STOCK, [...$payload, 'stock' => $product->stock_quantity], 'stock:'.$product->id.':'.$product->stock_quantity);
            }
        }
    }

    /**
     * Người có món này trong giỏ hoặc trong 10 thao tác gần nhất (không gồm chủ gian hàng).
     *
     * @return list<int>
     */
    private function interested(Product $product): array
    {
        $owner = Shop::withTrashed()->whereKey($product->shop_id)->value('owner_id');
        $carts = DB::table('cart_items')->join('carts', 'carts.id', '=', 'cart_items.cart_id')->where('cart_items.product_id', $product->id)->pluck('carts.user_id');
        $viewers = DB::table('user_activities')->whereIn('action', [UserActivityAction::VIEW_PRODUCT->value, UserActivityAction::ADD_TO_CART->value])->where('target_id', $product->id)->pluck('user_id');

        return $carts->merge($viewers)->map(fn ($id): int => (int) $id)->unique()->reject(fn (int $id): bool => $id === (int) $owner)
            ->take((int) config('assistant.audience_limit'))->values()->all();
    }

    /** Tin mới trong danh mục người dùng hay xem (từ 10 thao tác gần nhất: ít nhất 2 món cùng danh mục). */
    public function published(Product $product): void
    {
        if (! self::promotable((int) $product->shop_id)) {
            return;
        }
        $owner = Shop::withTrashed()->whereKey($product->shop_id)->value('owner_id');
        $category = Category::whereKey($product->category_id)->value('name');
        $users = DB::table('user_activities')->join('products', 'products.id', '=', 'user_activities.target_id')
            ->where('user_activities.action', UserActivityAction::VIEW_PRODUCT->value)->where('products.category_id', $product->category_id)
            ->where('user_activities.user_id', '!=', $owner)->where('products.id', '!=', $product->id)
            ->groupBy('user_activities.user_id')->havingRaw('COUNT(DISTINCT products.id) >= 2')->orderBy('user_activities.user_id')
            ->limit((int) config('assistant.audience_limit'))->pluck('user_activities.user_id');
        foreach ($users as $userId) {
            $this->push((int) $userId, Type::NEW_IN_CATEGORY, [...$this->productPayload($product), 'category' => (string) $category], 'new:'.$product->id);
        }
    }

    /**
     * Giỏ hàng bỏ quên quá 24 giờ: một lần cho mỗi lần giỏ thay đổi.
     */
    public function abandonedCarts(int $limit = 200): int
    {
        $before = now()->subHours((int) config('assistant.cart_abandoned_hours'))->format('Y-m-d H:i:s.u');
        $carts = DB::table('cart_items')->join('carts', 'carts.id', '=', 'cart_items.cart_id')
            ->selectRaw('carts.user_id, MAX(cart_items.updated_at) AS touched, COUNT(*) AS items')
            ->groupBy('carts.user_id')->havingRaw('touched < ?', [$before])->orderBy('carts.user_id')->limit($limit)->get();
        $sent = 0;
        foreach ($carts as $cart) {
            $names = DB::table('cart_items')->join('carts', 'carts.id', '=', 'cart_items.cart_id')->join('products', 'products.id', '=', 'cart_items.product_id')
                ->where('carts.user_id', $cart->user_id)->orderByDesc('cart_items.updated_at')->limit(3)->pluck('products.name')->all();
            $sent += $this->push((int) $cart->user_id, Type::CART_ABANDONED, ['count' => (int) $cart->items, 'names' => $names], 'cart:'.$cart->touched) ? 1 : 0;
        }

        return $sent;
    }

    /**
     * Phiên đấu giá người dùng quan tâm sắp kết thúc: người đã trả giá, người theo dõi, người vừa xem món.
     */
    public function auctionsEnding(int $limit = 200): int
    {
        $now = now();
        $auctions = Auction::where('status', AuctionStatus::LIVE)->where('ends_at', '>', $now->format('Y-m-d H:i:s.u'))
            ->where('ends_at', '<=', $now->copy()->addMinutes((int) config('assistant.auction_ending_minutes'))->format('Y-m-d H:i:s.u'))
            ->with('product:id,name,shop_id')->orderBy('ends_at')->orderBy('id')->limit($limit)->get();
        $sent = 0;
        foreach ($auctions as $auction) {
            if (! $auction->product || ! self::promotable((int) $auction->product->shop_id)) {
                continue;
            }
            $people = Bid::where('auction_id', $auction->id)->pluck('user_id')
                ->merge(AuctionWatcher::where('auction_id', $auction->id)->pluck('user_id'))
                ->merge(UserActivity::where('action', UserActivityAction::VIEW_PRODUCT)->where('target_id', $auction->product_id)->pluck('user_id'))
                ->map(fn ($id): int => (int) $id)->unique()->reject(fn (int $id): bool => $id === (int) $auction->seller_id)
                ->take((int) config('assistant.audience_limit'));
            $payload = ['auction_id' => (string) $auction->id, 'name' => $auction->product->name, 'time' => $this->clock($auction->ends_at), 'price' => bcadd((string) $auction->current_price, '0', 2)];
            foreach ($people as $userId) {
                $sent += $this->push($userId, Type::AUCTION_ENDING, $payload, 'ending:'.$auction->id) ? 1 : 0;
            }
        }

        return $sent;
    }

    /**
     * Tin đăng đã lâu mà ít người xem: mời người bán đẩy tin (mỗi người bán một lời mời trong N ngày).
     *
     * Only when views have been counted for the whole period, a bump package is on sale, the shop may buy (not demoted)
     * and the listing has no service running. The listing seen least comes first.
     */
    public function quietListings(int $limit = 200): int
    {
        $rule = config('assistant.service_bump');
        $since = ListingStats::since();
        $from = ListingStats::today()->subDays((int) $rule['days']);
        if ($since === null || $since->gt($from) || ! ServicePackage::where('type', ServicePackageType::BUMP)->where('is_active', true)->exists()) {
            return 0;
        }
        $views = DB::table('product_daily_stats')->selectRaw('product_id, SUM(views) AS seen')->where('day', '>=', $from->toDateString())->groupBy('product_id');
        $invited = AssistantNudge::where('type', Type::SERVICE_BUMP)->where('created_at', '>=', now()->subDays((int) $rule['rest_days'])->format('Y-m-d H:i:s.u'))->whereNotNull('user_id')->select('user_id');
        $rows = app(ProductQuery::class)->publicVisible()->leftJoinSub($views, 'stats', 'stats.product_id', '=', 'products.id')
            ->where('published_at', '<=', now()->subDays((int) $rule['days'])->format('Y-m-d H:i:s.u'))->whereRaw('COALESCE(stats.seen, 0) < ?', [(int) $rule['views']])
            ->whereDoesntHave('boosts', fn (Builder $boosts) => $boosts->whereIn('listing_boosts.status', [ListingBoost::ACTIVE, ListingBoost::PAUSED]))
            ->whereNotIn('shop_id', Shop::demoted()->select('id'))->whereNotIn('shop_id', Shop::whereIn('owner_id', $invited)->select('id'))
            ->with('shop:id,owner_id')->orderByRaw('COALESCE(stats.seen, 0)')->orderBy('published_at')->orderBy('products.id')->select('products.*')->selectRaw('COALESCE(stats.seen, 0) AS seen')->limit($limit * 5)->get()->unique('shop_id')->take($limit);
        $sent = 0;
        foreach ($rows as $product) {
            $payload = [...$this->productPayload($product), 'product_id' => (string) $product->id, 'views' => (int) $product->seen, 'days' => (int) $rule['days']];
            $sent += $this->push((int) $product->shop->owner_id, Type::SERVICE_BUMP, $payload, 'service:'.$product->id) ? 1 : 0;
        }

        return $sent;
    }

    /** Lời nhắc người dùng đã bấm "Nhắc tôi": 15 phút trước giờ mở, hoặc lúc phiên vừa mở. */
    public function reminder(int $userId, Auction $auction, bool $opened): ?AssistantNudge
    {
        $payload = ['auction_id' => (string) $auction->id, 'name' => $auction->product->name, 'time' => $this->clock($auction->starts_at), 'price' => bcadd((string) $auction->start_price, '0', 2)];

        return $this->push($userId, $opened ? Type::AUCTION_OPENED : Type::AUCTION_REMINDER, $payload, ($opened ? 'opened:' : 'remind:').$auction->id);
    }
}
