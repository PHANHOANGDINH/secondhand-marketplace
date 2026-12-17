<?php

namespace App\Http\Requests\Domain;

use App\Enums\OrderStatus;
use App\Enums\ShopOrderStatus;
use Illuminate\Validation\Rule;

/** Kiểm tra bộ lọc đơn hàng (quản trị). */
class AdminOrderListRequest extends SellerDashboardRequest
{
    public function rules(): array
    {
        return [...parent::rules(), 'overall_status' => ['sometimes', Rule::enum(OrderStatus::class)], 'shop_order_status' => ['sometimes', Rule::enum(ShopOrderStatus::class)], 'buyer' => ['sometimes', 'integer', 'min:1'], 'reconciliation' => ['sometimes', Rule::in(['open', 'resolved'])], 'page' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100']];
    }
}
