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
use App\Services\SellerPayoutService;
use App\Services\ServiceRevenue;
use App\Services\ShopClosureService;
use App\Services\TrustedShopService;
use Illuminate\Http\JsonResponse;

/**
 * API doanh thu dịch vụ của sàn, và tiền bán hàng sàn giữ hộ rồi chuyển cho gian hàng.
 *
 * Selling is free: the seller sees what the platform will transfer to them and why, administrators see what is still
 * to transfer to each shop and record the transfers.
 */
class FinanceController extends Controller
{
    /** Tiền sàn sẽ chuyển, sổ của gian hàng mình và điều kiện huy hiệu uy tín. */
    public function seller(DomainRequest $request): array
    {
        $shop = Shop::where('owner_id', $request->user()->id)->first();
        abort_unless($shop !== null, 404);

        return ['data' => [
            'payout_owed' => SellerPayoutService::payout($shop->id),
            'shop' => ['id' => (string) $shop->id, 'status' => $shop->status->value, 'is_trusted' => $shop->trusted_at !== null, 'closed_at' => $shop->closed_at?->toISOString()],
            'trusted_criteria' => TrustedShopService::criteria(),
            'unfinished' => ShopClosureService::unfinished($shop),
            'return_window_days' => (int) config('returns.window_days'),
            'entries' => LedgerEntryResource::collection(SellerLedgerEntry::where('shop_id', $shop->id)->with('shopOrder.order:id,order_code')->latest('id')->limit(100)->get()),
        ]];
    }

    /**
     * Doanh thu dịch vụ của tháng và tiền cần chuyển cho các gian hàng.
     *
     * What sellers paid for listing services, what the platform still pays each shop, and for a month (YYYY-MM, default this month) the orders settled and the
     * platform-voucher subsidy it bears. Never a shop's revenue.
     */
    public function admin(FinanceMonthRequest $request, ServiceRevenue $revenue): array
    {
        $month = $request->validated('month') ?: now()->format('Y-m');
        $from = $month.'-01 00:00:00';
        $to = now()->parse($from)->addMonth()->format('Y-m-d H:i:s');
        $totals = SellerLedgerEntry::where('type', SellerLedgerEntry::ORDER)->where('created_at', '>=', $from)->where('created_at', '<', $to)
            ->selectRaw('COUNT(*) AS orders, COALESCE(SUM(platform_subsidy),0) AS subsidy')->first();
        $payouts = SellerLedgerEntry::select('shop_id')->selectRaw(SellerPayoutService::PAYOUT_SQL.' AS payout')->groupBy('shop_id')->havingRaw('payout <> 0')->orderByDesc('payout')->orderBy('shop_id')->limit(200)->pluck('payout', 'shop_id');
        $shops = Shop::withTrashed()->whereIn('id', $payouts->keys())->get(['id', 'name', 'slug', 'status'])->keyBy('id');

        return ['data' => [
            'month' => $month,
            'services' => $revenue->report($month),
            'orders' => (int) $totals->orders,
            'platform_subsidy' => bcadd((string) $totals->subsidy, '0', 2),
            'shops' => $payouts->map(fn ($payout, $id): array => ['shop' => $this->shopSummary($shops[$id] ?? null, (int) $id), 'payout_owed' => bcadd((string) $payout, '0', 2)])->values()->all(),
        ]];
    }

    /** Sổ chuyển tiền của một gian hàng. */
    public function adminShop(DomainRequest $request, Shop $shop): array
    {
        return ['data' => ['shop' => $this->shopSummary($shop, $shop->id), 'payout_owed' => SellerPayoutService::payout($shop->id),
            'entries' => AdminLedgerEntryResource::collection(SellerLedgerEntry::where('shop_id', $shop->id)->with('shopOrder.order:id,order_code')->latest('id')->limit(200)->get())]];
    }

    /** Ghi nhận một khoản sàn đã chuyển cho gian hàng. */
    public function adminPayment(LedgerPaymentRequest $request, Shop $shop, SellerPayoutService $payouts): JsonResponse
    {
        $entry = $payouts->recordPayment($request->user(), $shop, $request->validated());

        return response()->json(['data' => new AdminLedgerEntryResource($entry->load('shopOrder.order:id,order_code')), 'payout_owed' => SellerPayoutService::payout($shop->id)], 201);
    }

    /** Tên gian hàng trong danh sách quản trị. */
    private function shopSummary(?Shop $shop, int $id): array
    {
        return ['id' => (string) $id, 'name' => $shop->name ?? '—', 'slug' => $shop?->slug];
    }
}
