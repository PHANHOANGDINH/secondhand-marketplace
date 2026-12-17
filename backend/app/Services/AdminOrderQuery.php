<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Database\Eloquent\Builder;

/** Câu truy vấn danh sách đơn hàng cho quản trị viên. */
class AdminOrderQuery
{
    public const RELATIONS = ['buyer:id,name,deleted_at', 'shopOrders.shop:id,name,slug,deleted_at'];

    /** Lọc đơn theo trạng thái, người mua và khoảng ngày. */
    public function apply(array $filters): Builder
    {
        $query = OrderSummary::filter(Order::query(), $filters['overall_status'] ?? null);
        if (isset($filters['shop_order_status'])) {
            $query->whereHas('shopOrders', fn (Builder $q) => $q->where('status', $filters['shop_order_status']));
        }
        // Đơn có khoản ZaloPay cần đối soát: chưa xử lý (open) hoặc đã xử lý (resolved).
        if (isset($filters['reconciliation'])) {
            $query->whereHas('payments', fn (Builder $q) => $q->where('reconciliation_required', true)
                ->when($filters['reconciliation'] === 'open', fn (Builder $q) => $q->whereNull('reconciliation_resolved_at'), fn (Builder $q) => $q->whereNotNull('reconciliation_resolved_at')));
        }
        if (isset($filters['buyer'])) {
            $query->where('buyer_id', $filters['buyer']);
        }
        if (isset($filters['from'])) {
            $range = SellerReportRange::fromFilters($filters);
            $query->where('created_at', '>=', $range->startUtc())->where('created_at', '<', $range->endUtc());
        }

        return $query->with(self::RELATIONS)->orderByDesc('id');
    }
}
