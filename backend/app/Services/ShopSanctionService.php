<?php

namespace App\Services;

use App\Enums\ReportStatus;
use App\Enums\ReportTargetType;
use App\Enums\ShopSanctionType;
use App\Enums\ShopStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Events\NotificationCreated;
use App\Http\Resources\NotificationResource;
use App\Models\AuditLog;
use App\Models\Message;
use App\Models\OrderItem;
use App\Models\Report;
use App\Models\ReturnRequest;
use App\Models\Shop;
use App\Models\ShopOrder;
use App\Models\ShopSanction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Tố cáo gian hàng và chế tài do quản trị viên quyết định.
 *
 * A report about a shop is decided once: dismissed, or upheld with a sanction (a reason always, a number of days
 * for the timed ones). Effects: DEMOTE ranks the shop after the others in suggestions and keeps it out of Passi's
 * invitations (Shop::demoted); REMOVE_BADGE takes the trusted badge away while in force (TrustedShopService);
 * HIDE takes the shop off the public pages (shops.sanction_hidden_at); LOCK suspends the shop (ShopService);
 * WARNING is a record. Timed sanctions are lifted by the scheduler when they end; an approved appeal lifts one
 * at once. Both sides hear the decision after the commit. Lock order: accounts (by id), report, shop.
 */
class ShopSanctionService
{
    public function __construct(private ShopService $shops, private AuditService $audit) {}

    /**
     * Quyết định một tố cáo gian hàng: bác, hoặc chọn chế tài.
     *
     * `$data`: expected_status (PENDING|IN_REVIEW), decision (DISMISS or a ShopSanctionType), reason, days.
     */
    public function decide(User $admin, Report $report, array $data): Report
    {
        $shopId = $report->target_type === ReportTargetType::Shop ? $report->target_id : null;
        abort_if($shopId === null, 409, 'Only a report about a shop takes a sanction.');
        $ownerId = Shop::withTrashed()->whereKey($shopId)->value('owner_id');

        return DB::transaction(function () use ($admin, $report, $data, $shopId, $ownerId): Report {
            $accounts = User::withTrashed()->whereIn('id', array_filter([$admin->id, $ownerId, $report->reporter_user_id]))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $actor = $accounts[$admin->id];
            abort_unless($actor->role === UserRole::ADMIN && $actor->status === UserStatus::ACTIVE && ! $actor->trashed(), 403);
            abort_if((int) $ownerId === $actor->id, 403, 'Không thể tự xử lý tố cáo về gian hàng của mình.');
            $locked = Report::whereKey($report->id)->lockForUpdate()->firstOrFail();
            $shop = Shop::withTrashed()->whereKey($shopId)->lockForUpdate()->firstOrFail();
            $from = $locked->status;
            abort_unless($from->value === $data['expected_status'] && in_array($from, [ReportStatus::Pending, ReportStatus::InReview], true), 409, 'Trạng thái tố cáo đã thay đổi. Vui lòng tải lại.');
            $reason = trim($data['reason']);
            $sanction = null;
            if ($data['decision'] !== 'DISMISS') {
                $type = ShopSanctionType::from($data['decision']);
                abort_if($type === ShopSanctionType::LOCK && ! in_array($shop->status, [ShopStatus::ACTIVE, ShopStatus::SUSPENDED], true), 409, 'Gian hàng không còn hoạt động để khóa.');
                $sanction = ShopSanction::create(['shop_id' => $shop->id, 'report_id' => $locked->id, 'type' => $type, 'reason' => $reason, 'starts_at' => now(),
                    'ends_at' => $type->timed() ? now()->addDays((int) $data['days']) : null, 'created_by' => $actor->id]);
                $this->apply($actor, $shop, $sanction);
                // Paid services of the shop's listings stop while the sanction runs.
                app(ListingBoostService::class)->syncShop($shop, $actor);
                $this->audit->record($actor, 'shops', $shop->id, 'shop.sanctioned', $shop->status->value, $shop->fresh()->status->value, $type->value.': '.$reason);
            }
            $status = $sanction ? ReportStatus::Resolved : ReportStatus::Dismissed;
            $locked->forceFill(['status' => $status, 'handled_by' => $actor->id, 'handled_at' => now(), 'admin_note' => $reason])->save();
            $this->audit->record($actor, 'reports', $locked->id, 'report.decided', $from->value, $status->value, ($sanction?->type->value ?? 'DISMISS').': '.$reason);
            $this->notifyDecision($locked, $shop, $sanction, $accounts);

            return $locked;
        }, 3);
    }

    /** Áp chế tài vào gian hàng (trong giao dịch, gian hàng đã khóa dòng). */
    private function apply(User $actor, Shop $shop, ShopSanction $sanction): void
    {
        match ($sanction->type) {
            ShopSanctionType::REMOVE_BADGE => $shop->forceFill(['trusted_at' => null])->save(),
            ShopSanctionType::HIDE => $shop->sanction_hidden_at === null ? $shop->forceFill(['sanction_hidden_at' => now()])->save() : null,
            ShopSanctionType::LOCK => $shop->status === ShopStatus::ACTIVE
                ? $this->shops->moderate($actor, $shop, ['expected_status' => ShopStatus::ACTIVE->value, 'status' => ShopStatus::SUSPENDED->value, 'reason' => $sanction->reason])
                : null,
            default => null,
        };
    }

    /**
     * Gỡ một chế tài: hết hạn (bộ lập lịch) hoặc kháng nghị được chấp nhận.
     *
     * Called inside the caller's transaction with the shop row locked; `$actor` is the administrator (null: the
     * scheduler). A lock is lifted by reopening the shop, which needs an administrator.
     */
    public function lift(ShopSanction $sanction, Shop $shop, ?User $actor, string $reason): void
    {
        $locked = ShopSanction::whereKey($sanction->id)->lockForUpdate()->firstOrFail();
        if ($locked->lifted_at !== null) {
            return;
        }
        $locked->forceFill(['lifted_at' => now(), 'lifted_by' => $actor?->id, 'lift_reason' => $reason])->save();
        if ($locked->type === ShopSanctionType::HIDE && ! ShopSanction::inForce()->where('shop_id', $shop->id)->where('type', ShopSanctionType::HIDE->value)->exists()) {
            $shop->forceFill(['sanction_hidden_at' => null])->save();
        }
        if ($locked->type === ShopSanctionType::LOCK && $actor !== null && $shop->status === ShopStatus::SUSPENDED) {
            $this->shops->moderate($actor, $shop, ['expected_status' => ShopStatus::SUSPENDED->value, 'status' => ShopStatus::ACTIVE->value, 'reason' => $reason]);
        }
        // Read again: reopening above works on its own copy of the shop.
        app(ListingBoostService::class)->syncShop(Shop::withTrashed()->findOrFail($shop->id), $actor);
        $this->audit->record($actor, 'shop_sanctions', $locked->id, 'shop.sanction_lifted', $locked->type->value, 'LIFTED', $reason);
        $this->notifyOwner($shop, 'SHOP_SANCTION_LIFTED', 'sanction-lifted|'.$locked->id,
            'Chế tài "'.$locked->type->label().'" của gian hàng "'.$shop->name.'" đã được gỡ.');
    }

    /**
     * Gỡ các chế tài đã hết hạn (lệnh định kỳ). Each in its own transaction: shop, then sanction.
     *
     * @return int how many were lifted
     */
    public function liftExpired(int $limit = 500): int
    {
        $ids = ShopSanction::whereNull('lifted_at')->whereNotNull('ends_at')->where('ends_at', '<=', now()->format('Y-m-d H:i:s.u'))
            ->orderBy('ends_at')->orderBy('id')->limit($limit)->get(['id', 'shop_id']);
        $lifted = 0;
        foreach ($ids as $row) {
            $lifted += DB::transaction(function () use ($row): int {
                $shop = Shop::withTrashed()->whereKey($row->shop_id)->lockForUpdate()->firstOrFail();
                $sanction = ShopSanction::whereKey($row->id)->lockForUpdate()->firstOrFail();
                if ($sanction->lifted_at !== null) {
                    return 0;
                }
                $this->lift($sanction, $shop, null, 'Hết thời hạn chế tài.');

                return 1;
            }, 3);
        }

        return $lifted;
    }

    /**
     * Bối cảnh để quyết định: tin đăng lúc đặt, nhật ký đơn, tin nhắn hai bên, lịch sử tố cáo và chế tài.
     */
    public function context(Report $report): array
    {
        $shop = $report->target_type === ReportTargetType::Shop ? Shop::withTrashed()->find($report->target_id) : null;
        if (! $shop) {
            return ['shop' => null];
        }
        $part = $report->shop_order_id ? ShopOrder::with('order:id,order_code,payment_method,buyer_id')->find($report->shop_order_id) : null;
        $return = $report->return_request_id ? ReturnRequest::find($report->return_request_id) : null;
        $items = $part ? OrderItem::where('shop_order_id', $part->id)->orderBy('id')->get(['id', 'product_id', 'product_name', 'product_price', 'quantity', 'subtotal']) : collect();
        $log = AuditLog::where(fn ($q) => $q->where(fn ($q) => $q->where('entity_type', 'shop_orders')->where('entity_id', $part?->id ?? 0))
            ->orWhere(fn ($q) => $q->where('entity_type', 'return_requests')->where('entity_id', $return?->id ?? 0)))
            ->orderBy('created_at')->orderBy('id')->limit(50)->get();
        $messages = $report->reporter_user_id ? $this->conversation((int) $report->reporter_user_id, (int) $shop->owner_id) : [];
        $reports = Report::where('target_type', ReportTargetType::Shop)->where('target_id', $shop->id)->where('id', '!=', $report->id)
            ->latest('id')->limit(20)->get(['id', 'reason', 'status', 'admin_note', 'created_at']);

        return [
            'shop' => ['id' => (string) $shop->id, 'name' => $shop->name, 'slug' => $shop->slug, 'status' => $shop->status->value, 'is_trusted' => $shop->trusted_at !== null,
                'hidden' => $shop->sanction_hidden_at !== null, 'demoted' => Shop::demoted()->whereKey($shop->id)->exists()],
            'order' => $part ? ['id' => (string) $part->id, 'code' => $part->order?->order_code, 'status' => $part->status->value, 'payment_method' => $part->order?->payment_method?->value,
                'total' => (string) $part->total_amount, 'created_at' => $part->created_at?->toISOString(),
                'items' => $items->map(fn (OrderItem $item): array => ['product_id' => (string) $item->product_id, 'name' => $item->product_name, 'price' => (string) $item->product_price, 'quantity' => $item->quantity])->all()] : null,
            'return' => $return ? ['id' => (string) $return->id, 'status' => $return->status->value, 'reason' => $return->reason->value, 'description' => $return->description,
                'refund_amount' => (string) $return->refund_amount, 'seller_note' => $return->seller_note, 'created_at' => $return->created_at?->toISOString()] : null,
            'log' => $log->map(fn (AuditLog $row): array => ['table' => $row->entity_type, 'action' => $row->action, 'from' => $row->from_status, 'to' => $row->to_status, 'reason' => $row->reason, 'at' => $row->created_at?->toISOString()])->all(),
            'messages' => $messages,
            'reports' => $reports->map(fn (Report $row): array => ['id' => (string) $row->id, 'reason' => $row->reason->value, 'status' => $row->status->value, 'admin_note' => $row->admin_note, 'created_at' => $row->created_at?->toISOString()])->all(),
            'sanctions' => ShopSanction::where('shop_id', $shop->id)->latest('id')->limit(20)->get()->map(fn (ShopSanction $row): array => self::present($row))->all(),
        ];
    }

    /** Tin nhắn gần nhất giữa người tố cáo và chủ gian hàng (cũ trước). */
    private function conversation(int $reporterId, int $ownerId): array
    {
        $conversation = DB::table('conversation_participants as a')->join('conversation_participants as b', 'b.conversation_id', '=', 'a.conversation_id')
            ->where('a.user_id', $reporterId)->where('b.user_id', $ownerId)->orderByDesc('a.conversation_id')->value('a.conversation_id');
        if (! $conversation) {
            return [];
        }

        return Message::where('conversation_id', $conversation)->latest('id')->limit(30)->get()->reverse()->values()
            ->map(fn (Message $message): array => ['from' => (int) $message->sender_id === $reporterId ? 'reporter' : ((int) $message->sender_id === $ownerId ? 'shop' : 'other'),
                'body' => $message->body, 'at' => $message->created_at?->toISOString()])->all();
    }

    /** Dữ liệu một chế tài cho màn hình. */
    public static function present(ShopSanction $sanction): array
    {
        return ['id' => (string) $sanction->id, 'type' => $sanction->type->value, 'reason' => $sanction->reason, 'report_id' => $sanction->report_id ? (string) $sanction->report_id : null,
            'starts_at' => $sanction->starts_at?->toISOString(), 'ends_at' => $sanction->ends_at?->toISOString(), 'lifted_at' => $sanction->lifted_at?->toISOString(),
            'lift_reason' => $sanction->lift_reason, 'in_force' => $sanction->isInForce()];
    }

    /** Báo kết quả cho người tố cáo và chủ gian hàng (phát sau commit). */
    private function notifyDecision(Report $report, Shop $shop, ?ShopSanction $sanction, $accounts): void
    {
        $until = $sanction?->ends_at ? ' đến '.$sanction->ends_at->copy()->setTimezone(SellerReportRange::TIMEZONE)->format('H:i d/m/Y') : '';
        $reporter = $accounts[$report->reporter_user_id] ?? null;
        if ($reporter) {
            $this->send($reporter, 'REPORT_RESULT', 'report-result|'.$report->id, $sanction
                ? 'Tố cáo về gian hàng "'.$shop->name.'" đã được xử lý: '.mb_strtolower($sanction->type->label()).$until.'.'
                : 'Tố cáo về gian hàng "'.$shop->name.'" đã được xem xét và không phát hiện vi phạm.', '/reports', ['report_id' => (string) $report->id]);
        }
        $this->notifyOwner($shop, $sanction ? 'SHOP_SANCTIONED' : 'SHOP_REPORT_DISMISSED', 'report-decision|'.$report->id, $sanction
            ? 'Gian hàng "'.$shop->name.'" nhận chế tài "'.$sanction->type->label().'"'.$until.'. Lý do: '.Str::limit($sanction->reason, 200).($sanction->type->appealable() ? ' Bạn có thể kháng nghị một lần.' : '')
            : 'Một tố cáo về gian hàng "'.$shop->name.'" đã được xem xét và bác bỏ.');
    }

    private function notifyOwner(Shop $shop, string $type, string $key, string $message): void
    {
        $owner = User::find($shop->owner_id);
        if ($owner) {
            $this->send($owner, $type, $key, $message, '/seller/shop', ['shop_id' => (string) $shop->id]);
        }
    }

    private function send(User $user, string $type, string $key, string $message, string $target, array $extra = []): void
    {
        $row = $user->notifications()->firstOrCreate(['dedup_key' => hash('sha256', $key)], ['id' => (string) Str::uuid(), 'type' => $type,
            'data' => ['type' => $type, 'message' => $message, 'target_route' => $target, ...$extra]]);
        if ($row->wasRecentlyCreated) {
            $payload = (new NotificationResource($row))->resolve();
            DB::afterCommit(fn () => event(new NotificationCreated($user->id, $payload)));
        }
    }
}
