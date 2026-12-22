<?php

namespace App\Http\Requests\Domain;

use Illuminate\Validation\Rule;

/**
 * Lọc các lượt mua dịch vụ cho quản trị viên.
 *
 * month (YYYY-MM, Vietnam time, by the day of the purchase); status: a purchase status, or REFUND_OPEN for the
 * refunds still to finish (waiting to be paid by hand, or refused by ZaloPay).
 */
class AdminServicePurchaseListRequest extends DomainRequest
{
    public function rules(): array
    {
        return ['month' => ['nullable', 'string', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/D'], 'status' => ['nullable', Rule::in(['PENDING', 'PAID', 'FAILED', 'REFUNDED', 'REFUND_OPEN'])],
            'page' => ['sometimes', 'integer', 'min:1', 'max:10000']];
    }
}
