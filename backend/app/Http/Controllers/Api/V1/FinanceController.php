<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Domain\DomainRequest;
use App\Http\Requests\Domain\FeeClaimActionRequest;
use App\Http\Requests\Domain\FeeClaimRequest;
use App\Http\Requests\Domain\FinanceMonthRequest;
use App\Http\Requests\Domain\LedgerPaymentRequest;
use App\Http\Resources\AdminLedgerEntryResource;
use App\Http\Resources\FeePaymentClaimResource;
use App\Http\Resources\LedgerEntryResource;
use App\Models\FeePaymentClaim;
use App\Models\SellerLedgerEntry;
use App\Models\Shop;
use App\Services\CommissionService;
use App\Services\FeePaymentClaimService;
use App\Services\PlatformFeeService;
use App\Services\ShopClosureService;
use App\Services\ShopDepositService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * API hoa hồng, phí sàn và công nợ.
 *
 * Commission and balances: the seller sees their own shop and reports fee transfers, administrators see every
 * shop, confirm reported transfers and record payments.
 */
class FinanceController extends Controller
{
    /** Công nợ của gian hàng mình. */
    public function seller(DomainRequest $request): array
    {
        $shop = $this->ownShop($request);
        $position = CommissionService::position($shop->id);
        $qr = (string) config('commission.qr_path');
        $months = max(0, (int) config('marketplace.fee_new_shop_free_months'));

        return ['data' => [
            'balance' => $position['balance'],
            'fee_owed' => $position['fee'],
            'payout_owed' => $position['payout'],
            'overdue_fee' => PlatformFeeService::overdue($shop->id),
            'next_due' => PlatformFeeService::nextDue($shop->id, $position['fee']),
            'due_day' => PlatformFeeService::dueDay(),
            'shop' => ['id' => (string) $shop->id, 'status' => $shop->status->value, 'fee_locked' => $shop->fee_locked_at !== null, 'is_trusted' => $shop->trusted_at !== null,
                'official' => $shop->official_at !== null, 'official_at' => $shop->official_at?->toISOString(), 'demoted' => $shop->fee_demoted_at !== null,
                'cod_available' => $shop->codAvailable(), 'fee_cod_blocked' => $shop->fee_cod_blocked_at !== null, 'deposit_cod_blocked' => $shop->deposit_cod_blocked_at !== null,
                'closed_at' => $shop->closed_at?->toISOString(), 'deposit_refund_due_at' => $shop->deposit_refund_due_at?->toISOString()],
            'overdue_days' => PlatformFeeService::overdueDays($shop->id),
            'month_revenue' => PlatformFeeService::monthRevenue(null, $shop->id)[$shop->id] ?? '0.00',
            'fee_free_until' => $shop->official_at?->copy()->addMonthsNoOverflow($months)->toISOString(),
            'deposit' => ['balance' => ShopDepositService::balance($shop->id), 'minimum' => ShopDepositService::minimum(), 'shortfall' => ShopDepositService::shortfall($shop), 'due_at' => $shop->deposit_due_at?->toISOString()],
            'unfinished' => ShopClosureService::unfinished($shop),
            'policy' => [
                'official_threshold' => PlatformFeeService::officialThreshold(),
                'deposit_minimum' => ShopDepositService::minimum(),
                'deposit_grace_days' => max(0, (int) config('marketplace.shop_deposit_grace_days')),
                'refund_hold_days' => max(0, (int) config('marketplace.shop_deposit_refund_hold_days')),
                'new_shop_free_months' => $months,
                'overdue_steps' => PlatformFeeService::steps(),
            ],
            'payment' => [
                'qr_url' => $qr !== '' && Storage::disk('local')->exists($qr) ? '/api/v1/seller/finance/fee-qr' : null,
                'transfer_content' => trim(config('commission.transfer_prefix').' '.$shop->id),
            ],
            'claims' => FeePaymentClaimResource::collection(FeePaymentClaim::where('shop_id', $shop->id)->latest('id')->limit(10)->get()),
            'commission_rate' => CommissionService::rate(),
            'return_window_days' => (int) config('returns.window_days'),
            'entries' => LedgerEntryResource::collection(SellerLedgerEntry::where('shop_id', $shop->id)->with('shopOrder.order:id,order_code')->latest('id')->limit(100)->get()),
        ]];
    }

    /**
     * Mã QR chuyển khoản phí sàn.
     *
     * The platform's bank QR code, for sellers paying the fee.
     */
    public function feeQr(DomainRequest $request): StreamedResponse
    {
        $this->ownShop($request);
        $path = (string) config('commission.qr_path');
        abort_unless($path !== '' && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, ['Cache-Control' => 'private, max-age=300', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** Người bán báo đã chuyển khoản phí. */
    public function submitFeeClaim(FeeClaimRequest $request, FeePaymentClaimService $claims): JsonResponse
    {
        $claim = $claims->submit($request->user(), $request->safe()->except('receipt'), $request->file('receipt'));

        return response()->json(['data' => new FeePaymentClaimResource($claim->load('shop'))], 201);
    }

    /**
     * Xem ảnh biên lai.
     *
     * The receipt photo: for the shop's owner and administrators.
     */
    public function feeClaimReceipt(DomainRequest $request, FeePaymentClaim $feePaymentClaim): StreamedResponse
    {
        $user = $request->user();
        $owner = Shop::withTrashed()->whereKey($feePaymentClaim->shop_id)->value('owner_id');
        abort_unless($user->role === UserRole::ADMIN || $owner === $user->id, 404);
        $path = $feePaymentClaim->receipt_path;
        abort_unless(is_string($path) && Storage::disk(FeePaymentClaimService::DISK)->exists($path), 404);

        return Storage::disk(FeePaymentClaimService::DISK)->response($path, null, ['Cache-Control' => 'private, max-age=300', 'X-Content-Type-Options' => 'nosniff']);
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
        // Only the platform's side: what each shop owes in fees or is owed in payouts, never its revenue or balance.
        $positions = SellerLedgerEntry::select('shop_id')->selectRaw(CommissionService::FEE_SQL.' AS fee, '.CommissionService::PAYOUT_SQL.' AS payout')
            ->groupBy('shop_id')->havingRaw('fee <> 0 OR payout <> 0')->orderByRaw('fee + payout DESC')->limit(200)->get();
        $shops = Shop::withTrashed()->whereIn('id', $positions->pluck('shop_id'))->get(['id', 'name', 'slug', 'status', 'fee_locked_at'])->keyBy('id');

        return ['data' => [
            'month' => $month,
            'commission_rate' => CommissionService::rate(),
            'orders' => (int) $totals->orders,
            'commission' => bcadd((string) $totals->commission, '0', 2),
            'platform_subsidy' => bcadd((string) $totals->subsidy, '0', 2),
            'net' => bcsub((string) $totals->commission, (string) $totals->subsidy, 2),
            'shops' => $positions->map(fn ($row): array => [
                'shop' => ['id' => (string) $row->shop_id, 'name' => $shops[$row->shop_id]->name ?? '—', 'slug' => $shops[$row->shop_id]->slug ?? null, 'fee_locked' => isset($shops[$row->shop_id]) && $shops[$row->shop_id]->fee_locked_at !== null],
                'fee_owed' => bcadd((string) $row->fee, '0', 2),
                'payout_owed' => bcadd((string) $row->payout, '0', 2),
            ])->all(),
            'pending_claims' => FeePaymentClaimResource::collection(FeePaymentClaim::where('status', FeePaymentClaim::PENDING)->with('shop:id,name')->oldest('id')->limit(100)->get()),
        ]];
    }

    /** Sổ công nợ của một gian hàng. */
    public function adminShop(DomainRequest $request, Shop $shop): array
    {
        return ['data' => ['shop' => ['id' => (string) $shop->id, 'name' => $shop->name, 'status' => $shop->status->value, 'fee_locked' => $shop->fee_locked_at !== null],
            ...$this->platformPosition($shop), 'overdue_fee' => PlatformFeeService::overdue($shop->id),
            'entries' => AdminLedgerEntryResource::collection(SellerLedgerEntry::where('shop_id', $shop->id)->with('shopOrder.order:id,order_code')->latest('id')->limit(200)->get())]];
    }

    /** Ghi nhận một khoản chuyển khoản. */
    public function adminPayment(LedgerPaymentRequest $request, Shop $shop, CommissionService $commission): JsonResponse
    {
        $entry = $commission->recordPayment($request->user(), $shop, $request->validated());

        return response()->json(['data' => new AdminLedgerEntryResource($entry->load('shopOrder.order:id,order_code')), ...$this->platformPosition($shop)], 201);
    }

    /** Xác nhận hoặc từ chối báo chuyển khoản. */
    public function decideFeeClaim(FeeClaimActionRequest $request, FeePaymentClaim $feePaymentClaim, FeePaymentClaimService $claims): FeePaymentClaimResource
    {
        return new FeePaymentClaimResource($claims->decide($request->user(), $feePaymentClaim, $request->validated())->load('shop'));
    }

    /** Gian hàng của người đang đăng nhập. */
    private function ownShop(DomainRequest $request): Shop
    {
        $shop = Shop::where('owner_id', $request->user()->id)->first();
        abort_unless($shop !== null, 404);

        return $shop;
    }

    /**
     * Công nợ một gian hàng khi quản trị viên xem: phí cần thu và tiền cần chuyển, không có số dư.
     *
     * @return array{fee_owed: string, payout_owed: string}
     */
    private function platformPosition(Shop $shop): array
    {
        $position = CommissionService::position($shop->id);

        return ['fee_owed' => $position['fee'], 'payout_owed' => $position['payout']];
    }
}
