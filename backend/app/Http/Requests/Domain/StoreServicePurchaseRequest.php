<?php

namespace App\Http\Requests\Domain;

/** Kiểm tra dữ liệu mua dịch vụ tin đăng. */
class StoreServicePurchaseRequest extends DomainRequest
{
    public function rules(): array
    {
        return ['service_package_id' => ['required', 'integer', 'min:1'], 'product_id' => ['nullable', 'integer', 'min:1'], 'expected_price' => ['required', 'decimal:0,2', 'gt:0']];
    }
}
