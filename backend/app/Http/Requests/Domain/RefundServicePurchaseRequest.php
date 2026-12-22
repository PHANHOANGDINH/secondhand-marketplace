<?php

namespace App\Http\Requests\Domain;

use App\Models\ServicePurchase;
use Illuminate\Validation\Rule;

/**
 * Kiểm tra yêu cầu hoàn tiền dịch vụ của quản trị viên.
 *
 * expected_status: the status the administrator saw. manual: the money was paid back outside ZaloPay.
 */
class RefundServicePurchaseRequest extends DomainRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('reason'))) {
            $this->merge(['reason' => trim($this->input('reason'))]);
        }
    }

    public function rules(): array
    {
        return ['expected_status' => ['required', Rule::in([ServicePurchase::PENDING, ServicePurchase::PAID, ServicePurchase::FAILED, ServicePurchase::REFUNDED])],
            'reason' => ['required', 'string', 'min:5', 'max:500'], 'manual' => ['sometimes', 'boolean']];
    }
}
