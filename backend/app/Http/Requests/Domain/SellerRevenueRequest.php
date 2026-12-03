<?php

namespace App\Http\Requests\Domain;

/** Kiểm tra khoảng ngày và cách gộp doanh thu. */
class SellerRevenueRequest extends SellerDashboardRequest
{
    public function rules(): array
    {
        return [...parent::rules(), 'group_by' => ['sometimes', 'in:day,month']];
    }
}
