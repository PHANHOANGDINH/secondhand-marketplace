<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Domain\DomainRequest;
use App\Http\Requests\Domain\LedgerPaymentRequest;
use App\Http\Resources\LedgerEntryResource;
use App\Models\SellerLedgerEntry;
use App\Models\Shop;
use App\Services\CommissionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/** Commission and balances: the seller sees their own shop, administrators see every shop and record payments. */
class FinanceController extends Controller
{
    public function seller(DomainRequest $request): array
    {
        $shop = Shop::where('owner_id', $request->user()->id)->first();
        abort_unless($shop !== null, 404);

        return ['data' => [
            'balance' => CommissionService::balance($shop->id),
            'commission_rate' => CommissionService::rate(),
            'return_window_days' => (int) config('returns.window_days'),
            'entries' => LedgerEntryResource::collection(SellerLedgerEntry::where('shop_id', $shop->id)->with('shopOrder.order:id,order_code')->latest('id')->limit(100)->get()),
        ]];
    }

    /** Platform totals for a month (YYYY-MM, default this month) and every shop with a non-zero balance. */
    public function admin(DomainRequest $request): array
    {
        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', (string) $request->query('month')) ? $request->query('month') : now()->format('Y-m');
        $from = $month.'-01 00:00:00';
        $to = now()->parse($from)->addMonth()->format('Y-m-d H:i:s');
        $totals = SellerLedgerEntry::where('type', SellerLedgerEntry::ORDER)->where('created_at', '>=', $from)->where('created_at', '<', $to)
            ->selectRaw('COUNT(*) AS orders, COALESCE(SUM(gross),0) AS gross, COALESCE(SUM(refunds),0) AS refunds, COALESCE(SUM(commission),0) AS commission, COALESCE(SUM(platform_subsidy),0) AS subsidy')->first();
        $balances = SellerLedgerEntry::select('shop_id', DB::raw('SUM(amount) AS balance'))->groupBy('shop_id')->havingRaw('SUM(amount) <> 0')->orderByRaw('ABS(SUM(amount)) DESC')->limit(200)->get();
        $shops = Shop::withTrashed()->whereIn('id', $balances->pluck('shop_id'))->get(['id', 'name', 'slug'])->keyBy('id');

        return ['data' => [
            'month' => $month,
            'commission_rate' => CommissionService::rate(),
            'orders' => (int) $totals->orders,
            'gross' => bcadd((string) $totals->gross, '0', 2),
            'refunds' => bcadd((string) $totals->refunds, '0', 2),
            'commission' => bcadd((string) $totals->commission, '0', 2),
            'platform_subsidy' => bcadd((string) $totals->subsidy, '0', 2),
            'net' => bcsub((string) $totals->commission, (string) $totals->subsidy, 2),
            'shops' => $balances->map(fn ($row): array => ['shop' => ['id' => (string) $row->shop_id, 'name' => $shops[$row->shop_id]->name ?? '—', 'slug' => $shops[$row->shop_id]->slug ?? null], 'balance' => bcadd((string) $row->balance, '0', 2)])->all(),
        ]];
    }

    public function adminShop(DomainRequest $request, Shop $shop): array
    {
        return ['data' => ['shop' => ['id' => (string) $shop->id, 'name' => $shop->name], 'balance' => CommissionService::balance($shop->id),
            'entries' => LedgerEntryResource::collection(SellerLedgerEntry::where('shop_id', $shop->id)->with('shopOrder.order:id,order_code')->latest('id')->limit(200)->get())]];
    }

    public function adminPayment(LedgerPaymentRequest $request, Shop $shop, CommissionService $commission): JsonResponse
    {
        $entry = $commission->recordPayment($request->user(), $shop, $request->validated());

        return response()->json(['data' => new LedgerEntryResource($entry), 'balance' => CommissionService::balance($shop->id)], 201);
    }
}
