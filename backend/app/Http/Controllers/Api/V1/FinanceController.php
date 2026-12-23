<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Domain\DomainRequest;
use App\Http\Requests\Domain\FinanceMonthRequest;
use App\Http\Resources\ServicePurchaseResource;
use App\Models\ServicePurchase;
use App\Models\Shop;
use App\Services\SellerDashboardService;
use App\Services\ServiceRevenue;
use App\Services\ShopClosureService;
use App\Services\TrustedShopService;

/**
 * API tài chính: doanh thu sàn từ gói dịch vụ, và thu nhập bán hàng người bán tự ghi nhận.
 *
 * The platform holds no order money: buyers pay sellers on delivery. The platform earns only from the listing services
 * sellers buy through ZaloPay.
 */
class FinanceController extends Controller
{
    /** Thu nhập bán hàng tự ghi nhận, lịch sử mua gói dịch vụ, huy hiệu uy tín và việc đóng gian hàng. */
    public function seller(DomainRequest $request, SellerDashboardService $dashboard): array
    {
        $shop = Shop::where('owner_id', $request->user()->id)->first();
        abort_unless($shop !== null, 404);

        return ['data' => [
            'income' => $dashboard->income($shop),
            'purchases' => ServicePurchaseResource::collection(ServicePurchase::where('shop_id', $shop->id)->with(['payment', 'product', 'refund'])->latest('id')->limit(50)->get())->resolve($request),
            'shop' => ['id' => (string) $shop->id, 'status' => $shop->status->value, 'is_trusted' => $shop->trusted_at !== null, 'closed_at' => $shop->closed_at?->toISOString()],
            'trusted_criteria' => TrustedShopService::criteria(),
            'unfinished' => ShopClosureService::unfinished($shop),
        ]];
    }

    /** Doanh thu sàn của một tháng (YYYY-MM, mặc định tháng này): gói dịch vụ đã thanh toán, trừ hoàn tiền và dữ liệu mẫu. */
    public function admin(FinanceMonthRequest $request, ServiceRevenue $revenue): array
    {
        $month = $request->validated('month') ?: now()->format('Y-m');

        return ['data' => ['month' => $month, 'services' => $revenue->report($month)]];
    }
}
