<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Domain\DomainRequest;
use App\Http\Requests\Domain\FinanceMonthRequest;
use App\Http\Requests\Domain\LedgerPaymentRequest;
use App\Http\Resources\AdminLedgerEntryResource;
use App\Http\Resources\LedgerEntryResource;
use App\Models\SellerLedgerEntry;
use App\Models\Shop;
use App\Models\ShopDepositEntry;
use App\Services\CommissionService;
use App\Services\PlatformFeeService;
use App\Services\ShopClosureService;
use App\Services\ShopDepositService;
use Illuminate\Http\JsonResponse;

/**
 * API hoa hồng, phí sàn, ký quỹ và công nợ.
 *
 * Commission, the deposit and balances: the seller sees their own shop (the deposit like a bank statement: paid in,
 * fees taken, topped up from ZaloPay money), administrators see every shop and record transfers to shops. The fee is
 * never owed: it is taken from the deposit order by order.
 */
class FinanceController extends Controller
{
    /** Ký quỹ, tiền sàn cần chuyển và sổ của gian hàng mình. */
    public function seller(DomainRequest $request): array
    {
        $shop = $this->ownShop($request);
        $position = CommissionService::position($shop->id);

        return ['data' => [
            'balance' => $position['balance'],
            'payout_owed' => $position['payout'],
            'shop' => ['id' => (string) $shop->id, 'status' => $shop->status->value, 'fee_locked' => $shop->fee_locked_at !== null, 'is_trusted' => $shop->trusted_at !== null,
                'official' => $shop->official_at !== null, 'official_at' => $shop->official_at?->toISOString(), 'taking_orders' => $shop->deposit_cod_blocked_at === null,
                'closed_at' => $shop->closed_at?->toISOString(), 'deposit_refund_due_at' => $shop->deposit_refund_due_at?->toISOString()],
            'month_revenue' => PlatformFeeService::monthRevenue(null, $shop->id)[$shop->id] ?? '0.00',
            'deposit' => [...$this->deposit($shop), 'shortfall' => ShopDepositService::shortfall($shop),
                'entries' => $this->depositEntries($shop->id, 50)],
            'unfinished' => ShopClosureService::unfinished($shop),
            'policy' => [
                'official_threshold' => PlatformFeeService::officialThreshold(),
                'deposit_minimum' => ShopDepositService::minimum(),
                'deposit_low' => ShopDepositService::low(),
                'deposit_grace_days' => max(0, (int) config('marketplace.shop_deposit_grace_days')),
                'refund_hold_days' => max(0, (int) config('marketplace.shop_deposit_refund_hold_days')),
                'trusted_months' => max(1, (int) config('marketplace.trusted_shop_periods')),
            ],
            'commission_rate' => CommissionService::rate(),
            'return_window_days' => (int) config('returns.window_days'),
            'entries' => LedgerEntryResource::collection(SellerLedgerEntry::where('shop_id', $shop->id)->with('shopOrder.order:id,order_code')->latest('id')->limit(100)->get()),
        ]];
    }

    /**
     * Doanh thu của sàn và công nợ các gian hàng.
     *
     * Platform totals for a month (YYYY-MM, default this month), what each shop owes or is owed, and reported transfers.
     */
    public function admin(FinanceMonthRequest $request): array
    {
        $month = $request->validated('month') ?: now()->format('Y-m');
        $from = $month.'-01 00:00:00';
        $to = now()->parse($from)->addMonth()->format('Y-m-d H:i:s');
        $totals = SellerLedgerEntry::where('type', SellerLedgerEntry::ORDER)->where('created_at', '>=', $from)->where('created_at', '<', $to)
            ->selectRaw('COUNT(*) AS orders, COALESCE(SUM(commission),0) AS commission, COALESCE(SUM(platform_subsidy),0) AS subsidy')->first();
        // Only the platform's side: what it still pays each shop and the deposit it holds, never a shop's revenue.
        $payouts = SellerLedgerEntry::select('shop_id')->selectRaw(CommissionService::PAYOUT_SQL.' AS payout')->groupBy('shop_id')->havingRaw('payout <> 0')->pluck('payout', 'shop_id');
        $deposits = ShopDepositEntry::select('shop_id')->selectRaw('SUM(amount) AS deposit')->groupBy('shop_id')->havingRaw('deposit <> 0')->pluck('deposit', 'shop_id');
        $ids = $payouts->keys()->merge($deposits->keys())->unique()->sortByDesc(fn ($id): float => (float) ($payouts[$id] ?? 0) + (float) ($deposits[$id] ?? 0))->take(200)->values();
        $shops = Shop::withTrashed()->whereIn('id', $ids)->get(['id', 'name', 'slug', 'status', 'fee_locked_at', 'official_at', 'deposit_due_at', 'deposit_cod_blocked_at'])->keyBy('id');

        return ['data' => [
            'month' => $month,
            'commission_rate' => CommissionService::rate(),
            'orders' => (int) $totals->orders,
            'commission' => bcadd((string) $totals->commission, '0', 2),
            'platform_subsidy' => bcadd((string) $totals->subsidy, '0', 2),
            'net' => bcsub((string) $totals->commission, (string) $totals->subsidy, 2),
            'shops' => $ids->map(fn ($id): array => [
                'shop' => $this->shopSummary($shops[$id] ?? null, (int) $id),
                'payout_owed' => bcadd((string) ($payouts[$id] ?? 0), '0', 2),
                'deposit_balance' => bcadd((string) ($deposits[$id] ?? 0), '0', 2),
                'deposit_due_at' => isset($shops[$id]) ? $shops[$id]->deposit_due_at?->toISOString() : null,
            ])->all(),
        ]];
    }

    /** Sổ công nợ và ký quỹ của một gian hàng. */
    public function adminShop(DomainRequest $request, Shop $shop): array
    {
        return ['data' => ['shop' => $this->shopSummary($shop, $shop->id), ...$this->platformPosition($shop),
            'deposit_entries' => $this->depositEntries($shop->id, 100),
            'entries' => AdminLedgerEntryResource::collection(SellerLedgerEntry::where('shop_id', $shop->id)->with('shopOrder.order:id,order_code')->latest('id')->limit(200)->get())]];
    }

    /** Ghi nhận một khoản sàn đã chuyển cho gian hàng. */
    public function adminPayment(LedgerPaymentRequest $request, Shop $shop, CommissionService $commission): JsonResponse
    {
        $entry = $commission->recordPayment($request->user(), $shop, $request->validated());

        return response()->json(['data' => new AdminLedgerEntryResource($entry->load('shopOrder.order:id,order_code')), ...$this->platformPosition($shop)], 201);
    }

    /** Gian hàng của người đang đăng nhập. */
    private function ownShop(DomainRequest $request): Shop
    {
        $shop = Shop::where('owner_id', $request->user()->id)->first();
        abort_unless($shop !== null, 404);

        return $shop;
    }

    /** Tên và tình trạng gian hàng trong danh sách quản trị. */
    private function shopSummary(?Shop $shop, int $id): array
    {
        return ['id' => (string) $id, 'name' => $shop->name ?? '—', 'slug' => $shop?->slug, 'fee_locked' => $shop?->fee_locked_at !== null,
            'official' => $shop?->official_at !== null, 'taking_orders' => $shop?->deposit_cod_blocked_at === null];
    }

    /**
     * Ký quỹ của gian hàng: số dư, mức tối thiểu, mức thấp, hạn nạp và tổng phí đã trừ.
     *
     * @return array{balance: string, minimum: string, low: string, due_at: ?string, fees_taken: string}
     */
    private function deposit(Shop $shop): array
    {
        $taken = (string) ShopDepositEntry::where('shop_id', $shop->id)->where('type', ShopDepositEntry::OFFSET)->sum('amount');

        return ['balance' => ShopDepositService::balance($shop->id), 'minimum' => ShopDepositService::minimum(), 'low' => ShopDepositService::low(),
            'due_at' => $shop->deposit_due_at?->toISOString(), 'fees_taken' => bcmul(bcadd($taken, '0', 2), '-1', 2)];
    }

    /**
     * Sao kê ký quỹ: mới nhất trước, kèm số dư sau mỗi dòng.
     *
     * @return list<array{id: string, type: string, amount: string, balance_after: string, reference: string, note: ?string, created_at: ?string}>
     */
    private function depositEntries(int $shopId, int $limit): array
    {
        $rows = ShopDepositEntry::where('shop_id', $shopId)->orderBy('id')->get(['id', 'type', 'amount', 'reference', 'note', 'created_at']);
        $balance = '0.00';
        $out = [];
        foreach ($rows as $row) {
            $balance = bcadd($balance, (string) $row->amount, 2);
            $out[] = ['id' => (string) $row->id, 'type' => $row->type, 'amount' => bcadd((string) $row->amount, '0', 2), 'balance_after' => $balance,
                'reference' => $row->reference, 'note' => $row->note, 'created_at' => $row->created_at?->toISOString()];
        }

        return array_slice(array_reverse($out), 0, $limit);
    }

    /**
     * Phía sàn khi quản trị viên xem: tiền còn phải chuyển và ký quỹ đang giữ, không có doanh thu của gian hàng.
     *
     * @return array{payout_owed: string, deposit: array}
     */
    private function platformPosition(Shop $shop): array
    {
        return ['payout_owed' => CommissionService::position($shop->id)['payout'], 'deposit' => $this->deposit($shop)];
    }
}
