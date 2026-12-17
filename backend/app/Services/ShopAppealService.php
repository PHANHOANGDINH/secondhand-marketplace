<?php

namespace App\Services;

use App\Enums\ReportStatus;
use App\Enums\ReportTargetType;
use App\Enums\ShopAppealStatus;
use App\Enums\ShopSanctionType;
use App\Enums\ShopStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Events\NotificationCreated;
use App\Http\Resources\NotificationResource;
use App\Models\Product;
use App\Models\Report;
use App\Models\Shop;
use App\Models\ShopAppeal;
use App\Models\ShopSanction;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Kháng nghị để mở lại gian hàng bị khóa.
 *
 * Reopening a suspended shop: the owner explains what was fixed, an administrator approves (the shop goes
 * back to ACTIVE through ShopService::moderate, so its checks and audit apply) or rejects with a reason.
 * One open appeal per shop; after a rejection the owner waits before asking again.
 */
class ShopAppealService
{
    public function __construct(private ShopService $shops, private AuditService $audit) {}

    /** Số giờ phải chờ sau khi bị từ chối. */
    public static function cooldownHours(): int
    {
        return max(0, (int) config('moderation.shop_appeal_cooldown_hours', 24));
    }

    /**
     * Lý do bị khóa, các vi phạm, kháng nghị đã gửi và khi nào được gửi tiếp.
     *
     * What the owner of a suspended shop sees: why, the reports that were upheld, past appeals, and when they may ask.
     */
    public function overview(Shop $shop): array
    {
        $appeals = ShopAppeal::where('shop_id', $shop->id)->latest('id')->limit(10)->get();
        $products = Product::withTrashed()->where('shop_id', $shop->id)->select('id');
        $violations = Report::where('status', ReportStatus::Resolved)
            ->where(fn ($q) => $q->where(fn ($q) => $q->where('target_type', ReportTargetType::Shop)->where('target_id', $shop->id))
                ->orWhere(fn ($q) => $q->where('target_type', ReportTargetType::Product)->whereIn('target_id', $products)))
            ->latest('id')->limit(20)->get(['id', 'target_type', 'target_name', 'reason', 'handled_at', 'created_at']);

        return [
            'shop_status' => $shop->status->value,
            'moderation_reason' => $shop->moderation_reason,
            'violations' => $violations->map(fn (Report $report): array => ['id' => (string) $report->id, 'target_type' => $report->target_type->value, 'target_name' => $report->target_name, 'reason' => $report->reason->value, 'handled_at' => ($report->handled_at ?? $report->created_at)?->toISOString()])->all(),
            'next_appeal_at' => $this->nextAppealAt($shop, $appeals)?->toISOString(),
            'can_appeal' => $shop->status === ShopStatus::SUSPENDED && ! $this->lockedBySanction($shop) && ! $appeals->contains('status', ShopAppealStatus::PENDING) && ! $this->nextAppealAt($shop, $appeals)?->isFuture(),
            'appeals' => $appeals,
            'sanctions' => $this->sanctions($shop),
        ];
    }

    /**
     * Các chế tài của gian hàng, kèm kháng nghị (mỗi chế tài một lần).
     */
    private function sanctions(Shop $shop): array
    {
        $rows = ShopSanction::where('shop_id', $shop->id)->latest('id')->limit(20)->get();
        $appeals = ShopAppeal::whereIn('sanction_id', $rows->pluck('id'))->get()->keyBy('sanction_id');

        return $rows->map(function (ShopSanction $sanction) use ($appeals): array {
            $appeal = $appeals->get($sanction->id);

            return [...ShopSanctionService::present($sanction), 'type_label' => $sanction->type->label(),
                'appeal' => $appeal ? ['id' => (string) $appeal->id, 'status' => $appeal->status->value, 'admin_note' => $appeal->admin_note] : null,
                'can_appeal' => $appeal === null && $sanction->type->appealable() && $sanction->isInForce()];
        })->all();
    }

    /** Gian hàng đang bị khóa bởi một chế tài: kháng nghị qua chế tài đó. */
    private function lockedBySanction(Shop $shop): bool
    {
        return ShopSanction::inForce()->where('shop_id', $shop->id)->where('type', ShopSanctionType::LOCK->value)->exists();
    }

    /** Thời điểm được gửi kháng nghị tiếp theo. */
    private function nextAppealAt(Shop $shop, $appeals): ?Carbon
    {
        $rejected = $appeals->first(fn (ShopAppeal $appeal): bool => $appeal->status === ShopAppealStatus::REJECTED);

        return $rejected?->decided_at?->copy()->addHours(self::cooldownHours());
    }

    /**
     * Chủ gian hàng gửi kháng nghị.
     *
     * With a sanction: once for that sanction, while it is in force (a warning is not appealed). Without one: the
     * older request to reopen a suspended shop, unless a "Khóa gian hàng" sanction holds it.
     */
    public function submit(User $user, string $message, int|string|null $sanctionId = null): ShopAppeal
    {
        return DB::transaction(function () use ($user, $message, $sanctionId): ShopAppeal {
            $owner = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            abort_unless($owner->status === UserStatus::ACTIVE && ! $owner->trashed(), 403);
            $shop = Shop::where('owner_id', $owner->id)->lockForUpdate()->first();
            abort_unless($shop !== null, 404);
            if ($sanctionId !== null) {
                return $this->submitForSanction($owner, $shop, (int) $sanctionId, $message);
            }
            abort_unless($shop->status === ShopStatus::SUSPENDED, 409, 'Only a suspended shop can ask to be reopened.');
            abort_if($this->lockedBySanction($shop), 409, 'Gian hàng bị khóa theo một chế tài: hãy kháng nghị chế tài đó.');
            $appeals = ShopAppeal::where('shop_id', $shop->id)->orderByDesc('id')->lockForUpdate()->get();
            abort_if($appeals->contains('status', ShopAppealStatus::PENDING), 409, 'An appeal is already waiting for review.');
            abort_if($this->nextAppealAt($shop, $appeals)?->isFuture() === true, 409, 'Please wait before appealing again.');
            $appeal = ShopAppeal::create(['shop_id' => $shop->id, 'owner_id' => $owner->id, 'status' => ShopAppealStatus::PENDING, 'message' => trim($message)]);
            $this->audit->record($owner, 'shop_appeals', $appeal->id, 'shop.appeal_submitted', null, ShopAppealStatus::PENDING->value, Str::limit(trim($message), 900));
            app(AdminNotificationService::class)->shopAppeal($appeal, $shop);

            return $appeal;
        }, 3);
    }

    /** Kháng nghị một chế tài (trong giao dịch của submit). */
    private function submitForSanction(User $owner, Shop $shop, int $sanctionId, string $message): ShopAppeal
    {
        $sanction = ShopSanction::whereKey($sanctionId)->where('shop_id', $shop->id)->lockForUpdate()->first();
        abort_unless($sanction !== null, 404);
        abort_unless($sanction->type->appealable(), 409, 'Cảnh cáo không cần kháng nghị.');
        abort_unless($sanction->isInForce(), 409, 'Chế tài này đã kết thúc.');
        abort_if(ShopAppeal::where('sanction_id', $sanction->id)->exists(), 409, 'Mỗi chế tài chỉ được kháng nghị một lần.');
        $appeal = ShopAppeal::create(['shop_id' => $shop->id, 'owner_id' => $owner->id, 'sanction_id' => $sanction->id, 'status' => ShopAppealStatus::PENDING, 'message' => trim($message)]);
        $this->audit->record($owner, 'shop_appeals', $appeal->id, 'shop.appeal_submitted', null, ShopAppealStatus::PENDING->value, $sanction->type->value.': '.Str::limit(trim($message), 880));
        app(AdminNotificationService::class)->shopAppeal($appeal, $shop);

        return $appeal;
    }

    /**
     * Quản trị viên chấp nhận hoặc từ chối.
     *
     * `$data`: expected_status (PENDING), decision (APPROVED|REJECTED), reason.
     */
    public function decide(User $admin, ShopAppeal $appeal, array $data): ShopAppeal
    {
        return DB::transaction(function () use ($admin, $appeal, $data): ShopAppeal {
            $accounts = User::withTrashed()->whereIn('id', [$admin->id, $appeal->owner_id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $actor = $accounts[$admin->id];
            abort_unless($actor->role === UserRole::ADMIN && $actor->status === UserStatus::ACTIVE && ! $actor->trashed(), 403);
            $shop = Shop::withTrashed()->whereKey($appeal->shop_id)->lockForUpdate()->firstOrFail();
            $locked = ShopAppeal::whereKey($appeal->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status->value === $data['expected_status'] && $locked->status === ShopAppealStatus::PENDING, 409, 'Appeal status has changed. Refresh before retrying.');
            $decision = ShopAppealStatus::from($data['decision']);
            $reason = trim($data['reason']);
            if ($decision === ShopAppealStatus::APPROVED && $locked->sanction_id !== null) {
                // An upheld appeal lifts the sanction; a lock is lifted by reopening the shop.
                app(ShopSanctionService::class)->lift(ShopSanction::findOrFail($locked->sanction_id), $shop, $actor, $reason);
            } elseif ($decision === ShopAppealStatus::APPROVED) {
                // Same checks and audit as reopening from the shops page (owner active, shop still suspended).
                $this->shops->moderate($actor, $shop, ['expected_status' => ShopStatus::SUSPENDED->value, 'status' => ShopStatus::ACTIVE->value, 'reason' => $reason]);
            }
            $locked->forceFill(['status' => $decision, 'admin_note' => $reason, 'decided_by' => $actor->id, 'decided_at' => now()])->save();
            $this->audit->record($actor, 'shop_appeals', $locked->id, 'shop.appeal_'.strtolower($decision->value), ShopAppealStatus::PENDING->value, $decision->value, $reason);
            $this->notify($locked, $shop);

            return $locked;
        }, 3);
    }

    /** Báo kết quả cho chủ gian hàng. */
    private function notify(ShopAppeal $appeal, Shop $shop): void
    {
        $owner = User::find($appeal->owner_id);
        if (! $owner) {
            return;
        }
        $message = match (true) {
            $appeal->sanction_id !== null && $appeal->status === ShopAppealStatus::APPROVED => 'Kháng nghị của gian hàng "'.$shop->name.'" được chấp nhận; chế tài đã được gỡ.',
            $appeal->sanction_id !== null => 'Kháng nghị chế tài của gian hàng "'.$shop->name.'" không được chấp nhận. Lý do: '.Str::limit($appeal->admin_note, 160),
            $appeal->status === ShopAppealStatus::APPROVED => 'Gian hàng "'.$shop->name.'" đã được mở lại. Bạn có thể tiếp tục bán hàng.',
            default => 'Yêu cầu mở lại gian hàng "'.$shop->name.'" chưa được chấp nhận. Lý do: '.Str::limit($appeal->admin_note, 160),
        };
        $row = $owner->notifications()->firstOrCreate(['dedup_key' => hash('sha256', 'shop-appeal|'.$appeal->id)], ['id' => (string) Str::uuid(), 'type' => 'SHOP_APPEAL_RESULT', 'data' => ['type' => 'SHOP_APPEAL_RESULT', 'message' => $message, 'target_route' => '/seller/shop', 'shop_id' => (string) $shop->id, 'appeal_id' => (string) $appeal->id]]);
        if ($row->wasRecentlyCreated) {
            $payload = (new NotificationResource($row))->resolve();
            DB::afterCommit(fn () => event(new NotificationCreated($owner->id, $payload)));
        }
    }
}
