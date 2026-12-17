<?php

namespace App\Http\Requests\Domain;

use App\Services\DecimalPrice;

/** Kiểm tra khoản hoàn ký quỹ quản trị viên ghi nhận. */
class DepositRefundRequest extends DomainRequest
{
    public function rules(): array
    {
        return ['amount' => ['required', new DecimalPrice], 'reference' => ['required', 'string', 'max:100'], 'note' => ['required', 'string', 'min:5', 'max:1000']];
    }
}
