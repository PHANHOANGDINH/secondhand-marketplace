<?php

namespace App\Http\Requests\Domain;

use App\Services\DecimalPrice;

/** Kiểm tra số tiền nộp ký quỹ. */
class ShopDepositRequest extends DomainRequest
{
    public function rules(): array
    {
        return ['amount' => ['required', new DecimalPrice]];
    }
}
