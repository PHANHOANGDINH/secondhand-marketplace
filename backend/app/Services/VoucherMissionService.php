<?php

namespace App\Services;

use App\Enums\ReturnStatus;
use App\Enums\ShopOrderStatus;
use App\Enums\ShopStatus;
use App\Events\NotificationCreated;
use App\Http\Resources\NotificationResource;
use App\Models\Shop;
use App\Models\ShopOrder;
use App\Models\User;
use App\Models\UserVoucher;
use App\Models\Voucher;
use App\Models\VoucherMission;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Nhiệm vụ mua hàng nhận voucher.
 *
 * Missions: "complete an order of at least X (at this shop) and get a voucher for a later order".
 * A reward is a new PRIVATE voucher in the buyer's wallet, given only once the return window of the order has
 * passed without a return (so buying and returning does not earn rewards). One reward per mission and order part.
 */
class VoucherMissionService
{
    /** How far back the award job looks; older completed orders are not rewarded. */
    private const LOOKBACK_DAYS = 30;

    public function __construct(private AuditService $audit) {}

    /** Tạo nhiệm vụ. */
    public function create(User $actor, ?Shop $shop, array $data): VoucherMission
    {
        return DB::transaction(function () use ($actor, $shop, $data): VoucherMission {
            $mission = VoucherMission::create([
                'scope' => $shop ? Voucher::SHOP : Voucher::PLATFORM, 'shop_id' => $shop?->id, 'title' => trim($data['title']),
                'min_order_amount' => $data['min_order_amount'], 'reward_type' => $data['reward_type'], 'reward_value' => $data['reward_value'],
                'reward_max_discount' => $data['reward_type'] === Voucher::PERCENT ? ($data['reward_max_discount'] ?? null) : null,
                'reward_min_order' => $data['reward_min_order'] ?? '0.00', 'valid_days' => $data['valid_days'], 'max_awards' => $data['max_awards'] ?? null,
                'status' => Voucher::ACTIVE, 'starts_at' => $data['starts_at'], 'ends_at' => $data['ends_at'], 'created_by' => $actor->id,
            ]);
            $this->audit->record($actor, 'voucher_missions', $mission->id, 'voucher_mission.created', null, Voucher::ACTIVE, $mission->title);

            return $mission;
        });
    }

    /**
     * Bật hoặc tắt nhiệm vụ.
     *
     * Turns a mission on or off; `expected_status` guards against stale screens.
     */
    public function setStatus(User $actor, VoucherMission $mission, string $expected, string $status): VoucherMission
    {
        return DB::transaction(function () use ($actor, $mission, $expected, $status): VoucherMission {
            $locked = VoucherMission::whereKey($mission->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === $expected, 409, 'Mission status has changed. Refresh before retrying.');
            if ($status !== $expected) {
                $locked->update(['status' => $status]);
                $this->audit->record($actor, 'voucher_missions', $locked->id, 'voucher_mission.status_changed', $expected, $status, null);
            }

            return $locked;
        });
    }

    /**
     * Tặng voucher cho các đơn đã qua hạn trả hàng.
     *
     * Rewards order parts whose return window has passed. Returns how many vouchers were given.
     */
    public function awardDue(int $limit = 200): int
    {
        $window = (int) config('returns.window_days');
        $now = now();
        $missions = VoucherMission::where('status', Voucher::ACTIVE)->where('starts_at', '<=', $now->format('Y-m-d H:i:s.u'))
            ->where(fn ($q) => $q->whereNull('max_awards')->orWhereColumn('awarded_count', '<', 'max_awards'))
            ->orderBy('id')->get();
        $given = 0;
        foreach ($missions as $mission) {
            $parts = ShopOrder::where('status', ShopOrderStatus::COMPLETED)
                ->where('completed_at', '<=', $now->copy()->subDays($window)->format('Y-m-d H:i:s.u'))
                ->where('completed_at', '>=', max($mission->starts_at, $now->copy()->subDays(self::LOOKBACK_DAYS))->format('Y-m-d H:i:s.u'))
                ->where('completed_at', '<=', $mission->ends_at->format('Y-m-d H:i:s.u'))
                ->where('total_amount', '>=', $mission->min_order_amount)
                ->when($mission->shop_id, fn ($q) => $q->where('shop_id', $mission->shop_id))
                // A part with any return that was not cancelled or rejected does not count.
                ->whereDoesntHave('returnRequests', fn ($q) => $q->whereNotIn('status', [ReturnStatus::CANCELLED->value, ReturnStatus::REJECTED->value]))
                ->whereNotExists(fn ($q) => $q->from('user_vouchers as u')->whereColumn('u.shop_order_id', 'shop_orders.id')->where('u.mission_id', $mission->id))
                ->with(['order:id,buyer_id', 'shop:id,owner_id,name,status,deleted_at'])
                ->orderBy('completed_at')->orderBy('id')->limit($limit - $given)->get();
            foreach ($parts as $part) {
                if ($this->award($mission, $part)) {
                    $given++;
                }
            }
            if ($given >= $limit) {
                break;
            }
        }

        return $given;
    }

    /** Tặng voucher cho một đơn. */
    private function award(VoucherMission $mission, ShopOrder $part): bool
    {
        $buyerId = $part->order->buyer_id;
        // Own shop orders do not count, and a shop reward needs a shop that can still sell.
        if ((int) $part->shop->owner_id === (int) $buyerId || ($mission->shop_id && ($part->shop->trashed() || $part->shop->status !== ShopStatus::ACTIVE))) {
            return false;
        }
        try {
            return DB::transaction(function () use ($mission, $part, $buyerId): bool {
                $locked = VoucherMission::whereKey($mission->id)->lockForUpdate()->firstOrFail();
                if ($locked->status !== Voucher::ACTIVE || ($locked->max_awards !== null && $locked->awarded_count >= $locked->max_awards)) {
                    return false;
                }
                $voucher = Voucher::create([
                    'code' => $this->code(), 'scope' => $locked->scope, 'shop_id' => $locked->shop_id, 'type' => $locked->reward_type,
                    'value' => $locked->reward_value, 'min_order' => $locked->reward_min_order, 'max_discount' => $locked->reward_max_discount,
                    'usage_limit' => 1, 'per_user_limit' => 1, 'starts_at' => now(), 'ends_at' => now()->addDays($locked->valid_days),
                    'status' => Voucher::ACTIVE, 'visibility' => Voucher::PRIVATE, 'mission_id' => $locked->id, 'created_by' => $locked->created_by,
                ]);
                UserVoucher::create(['user_id' => $buyerId, 'voucher_id' => $voucher->id, 'source' => UserVoucher::MISSION, 'mission_id' => $locked->id, 'shop_order_id' => $part->id]);
                $locked->increment('awarded_count');
                $this->notify($buyerId, $voucher, $locked, $part);

                return true;
            });
        } catch (UniqueConstraintViolationException) {
            // Another run rewarded this order part first.
            return false;
        }
    }

    /** Tạo mã voucher không trùng. */
    private function code(): string
    {
        do {
            // Str::random is letters and digits, so the code matches the voucher code format.
            $code = 'QT'.Str::upper(Str::random(8));
        } while (Voucher::where('code', $code)->exists());

        return $code;
    }

    /** Báo người mua vừa được tặng voucher. */
    private function notify(int $buyerId, Voucher $voucher, VoucherMission $mission, ShopOrder $part): void
    {
        $user = User::find($buyerId);
        if (! $user) {
            return;
        }
        $amount = $voucher->type === Voucher::PERCENT ? rtrim(rtrim((string) $voucher->value, '0'), '.').'%' : number_format((float) $voucher->value, 0, ',', '.').' ₫';
        $where = $mission->shop_id ? ' tại '.$part->shop->name : ' trên toàn sàn';
        $message = 'Hoàn thành nhiệm vụ "'.$mission->title.'": bạn nhận voucher giảm '.$amount.$where.', dùng đến '.$voucher->ends_at->timezone(config('app.timezone'))->format('d/m/Y').'.';
        $row = $user->notifications()->firstOrCreate(['dedup_key' => hash('sha256', 'voucher-award|'.$voucher->id)], ['id' => (string) Str::uuid(), 'type' => 'VOUCHER_AWARDED', 'data' => ['type' => 'VOUCHER_AWARDED', 'message' => $message, 'target_route' => '/my-vouchers', 'voucher_id' => (string) $voucher->id]]);
        if ($row->wasRecentlyCreated) {
            $payload = (new NotificationResource($row))->resolve();
            DB::afterCommit(fn () => event(new NotificationCreated($buyerId, $payload)));
        }
    }
}
