<?php

namespace App\Services;

use App\Enums\AssistantNudgeType as Type;
use App\Enums\ProductStatus;
use App\Enums\UserActivityAction;
use App\Enums\UserStatus;
use App\Events\AssistantNudgeCreated;
use App\Models\AssistantNudge;
use App\Models\Auction;
use App\Models\Bid;
use App\Models\Category;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Gợi ý chủ động của Passi.
 *
 * A nudge is a short bubble by the chat button with one or two quick replies; only a click opens the chat with the
 * question filled in (and only then is Gemini asked). Never for an account with the switch off; a type the user
 * closed or put off rests for 24 hours; the same event is never sent twice. Server-side nudges are broadcast on the
 * user's private channel after the transaction commits. Important events (outbid, fee owed) still go through the
 * normal notifications too. The per-visit limits are browser rules.
 */
class AssistantNudgeService
{
    /** Gợi ý có được gửi cho người này không (công tắc, tài khoản, thời gian nghỉ). */
    public function allowed(User $user, Type $type): bool
    {
        return $user->status === UserStatus::ACTIVE && ! $user->trashed() && $user->proactive_suggestions !== false
            && ! AssistantNudge::where('user_id', $user->id)->where('type', $type)->where('dismissed_at', '>=', now()->subHours((int) config('assistant.cooldown_hours')))->exists();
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
     * Gợi ý do trình duyệt xin (luật đơn giản, không gọi Gemini): đã hiển thị ngay.
     *
     * Returns null when it should not be shown (switch off, resting, nothing useful to say).
     */
    public function fromClient(User $user, Type $type, array $data): ?AssistantNudge
    {
        if (! in_array($type, Type::client(), true) || ! $this->allowed($user, $type)) {
            return null;
        }
        $payload = match ($type) {
            Type::PRODUCT_DWELL => $this->productPayload(app(ProductQuery::class)->publicVisible()->where('slug', $data['slug'] ?? '')->first()),
            Type::SEARCH_EMPTY => ['keyword' => mb_substr(trim((string) ($data['keyword'] ?? '')), 0, 100)],
            Type::PRICE_HINT => $this->priceHint($data),
        };
        if ($payload === null || ($payload['keyword'] ?? null) === '') {
            return null;
        }

        return AssistantNudge::create(['user_id' => $user->id, 'type' => $type, 'payload' => $payload, 'shown_at' => now()]);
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
        $resting = AssistantNudge::where('user_id', $user->id)->where('dismissed_at', '>=', $since)->distinct()->pluck('type')->map(fn ($type) => $type instanceof Type ? $type->value : $type)->all();

        return AssistantNudge::where('user_id', $user->id)->whereNull('shown_at')->whereNull('dismissed_at')->where('created_at', '>=', $since)
            ->whereNotIn('type', $resting)->orderByDesc('created_at')->orderByDesc('id')->limit(2)->get();
    }

    /**
     * Nội dung hiển thị: câu chào và 1–2 câu trả lời nhanh (câu hỏi điền sẵn cho Passi).
     *
     * @return array{id: string, type: string, message: string, replies: list<array{label: string, question: string}>, created_at: string|null}
     */
    public function present(AssistantNudge $nudge): array
    {
        $p = $nudge->payload;
        $money = fn ($value): string => PlatformFeeService::money((string) $value);
        $name = fn (): string => '“'.($p['name'] ?? 'món này').'”';
        [$message, $replies] = match ($nudge->type) {
            Type::PRODUCT_DWELL => ["Bạn đang cân nhắc {$name()}? Passi so giá với các món tương tự trên sàn giúp bạn nhé.", [
                ['Giá này có hợp lý không?', "Món {$name()} đang bán {$money($p['price'])}. Giá này có hợp lý không?"],
                ['Tìm món tương tự', "Tìm giúp mình món tương tự {$name()} với giá tốt hơn."],
            ]],
            Type::SEARCH_EMPTY => ['Chưa có kết quả cho “'.$p['keyword'].'”. Để Passi gợi ý cách tìm khác nhé?', [
                ['Gợi ý từ khóa khác', 'Mình tìm “'.$p['keyword'].'” mà không ra kết quả. Gợi ý giúp mình từ khóa khác hoặc món tương tự đang bán trên sàn.'],
            ]],
            Type::PRICE_HINT => ['Món tương tự trên sàn đang bán khoảng '.$money($p['low']).' – '.$money($p['high']).$this->priceNote($p).'.', [
                ['Hỏi Passi cách định giá', "Mình đang đăng bán {$name()} giá {$money($p['price'])}. Giá này có hợp lý không?"],
            ]],
            Type::OUTBID => ["Có người vừa trả giá cao hơn bạn ở {$name()}, giá hiện tại {$money($p['price'])}.", [
                ['Có nên trả tiếp không?', "Phiên đấu giá {$name()} đang ở {$money($p['price'])}. Mình có nên trả giá tiếp không?"],
            ]],
            Type::PRICE_DROP => ["{$name()} bạn quan tâm vừa giảm từ {$money($p['old_price'])} còn {$money($p['price'])}.", [
                ['Giá mới đã tốt chưa?', "Món {$name()} vừa giảm từ {$money($p['old_price'])} còn {$money($p['price'])}. Giá này đã tốt chưa?"],
            ]],
            Type::LOW_STOCK => ["{$name()} bạn quan tâm chỉ còn {$p['stock']} món.", [
                ['Có nên mua ngay không?', "Món {$name()} giá {$money($p['price'])} chỉ còn {$p['stock']} món. Mình có nên mua ngay không?"],
            ]],
            Type::CART_ABANDONED => ['Giỏ hàng của bạn còn '.$p['count'].' món đang chờ.', [
                ['Món nào đáng mua nhất?', 'Giỏ hàng của mình có: '.implode(', ', $p['names']).'. Món nào đáng mua nhất?'],
            ]],
            Type::FEE_DUE => ['Gian hàng còn '.$money($p['amount']).' phí sàn cần nộp trước hết ngày '.$p['deadline'].'.', [
                ['Nộp phí sàn thế nào?', 'Mình cần nộp '.$money($p['amount']).' phí sàn trước hết ngày '.$p['deadline'].'. Nộp thế nào cho nhanh?'],
            ]],
            Type::FEE_THRESHOLD => ['Doanh thu tháng này của gian hàng đã đạt '.$money($p['revenue']).', sắp chạm '.$money($p['threshold']).' để thành gian hàng chính thức.', [
                ['Gian hàng chính thức là gì?', 'Doanh thu tháng này của mình là '.$money($p['revenue']).'. Khi đạt '.$money($p['threshold']).' và thành gian hàng chính thức thì phí sàn và ký quỹ '.$money($p['deposit'] ?? '0').' thế nào?'],
            ]],
            Type::NEW_IN_CATEGORY => ['Có tin mới trong “'.$p['category'].'”: '.$name().', '.$money($p['price']).'.', [
                ['Món này giá ổn không?', "Món {$name()} vừa đăng giá {$money($p['price'])}. Giá này ổn không?"],
            ]],
        };

        return ['id' => (string) $nudge->id, 'type' => $nudge->type->value, 'message' => $message,
            'replies' => array_map(fn (array $reply): array => ['label' => $reply[0], 'question' => $reply[1]], $replies),
            'created_at' => $nudge->created_at?->toISOString()];
    }

    /** So giá người bán nhập với khoảng gợi ý. */
    private function priceNote(array $p): string
    {
        return match (true) {
            bccomp($p['price'], (string) $p['high'], 2) > 0 => '; giá bạn nhập ('.PlatformFeeService::money($p['price']).') đang cao hơn',
            bccomp($p['price'], (string) $p['low'], 2) < 0 => '; giá bạn nhập ('.PlatformFeeService::money($p['price']).') đang thấp hơn',
            default => '; giá bạn nhập nằm trong khoảng này',
        };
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
        if ($product->status !== ProductStatus::ACTIVE) {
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

    /** Sắp đến hạn phí sàn (cùng lúc với lời nhắc thường). */
    public function feeDue(Shop $shop, string $amount, string $deadline, string $period): void
    {
        $this->push((int) $shop->owner_id, Type::FEE_DUE, ['amount' => $amount, 'deadline' => $deadline], 'fee-due:'.$shop->id.':'.$period);
    }

    /** Doanh thu tháng vừa chạm mức cảnh báo của ngưỡng miễn phí (một lần mỗi tháng). */
    public function officialThreshold(Shop $shop, string $revenue, string $threshold, string $period): void
    {
        $warning = bcmul($threshold, (string) config('assistant.fee_threshold_warning'), 2);
        if (bccomp($revenue, $warning, 2) >= 0 && bccomp($revenue, $threshold, 2) < 0) {
            $this->push((int) $shop->owner_id, Type::FEE_THRESHOLD, ['revenue' => $revenue, 'threshold' => $threshold, 'deposit' => ShopDepositService::minimum()], 'fee-threshold:'.$shop->id.':'.$period);
        }
    }
}
