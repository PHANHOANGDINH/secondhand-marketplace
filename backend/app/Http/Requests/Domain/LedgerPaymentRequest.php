<?php

namespace App\Http\Requests\Domain;

use App\Services\DecimalPrice;
use Illuminate\Validation\Rule;

/** Kiểm tra khoản chuyển khoản cần ghi nhận. */
class LedgerPaymentRequest extends DomainRequest
{
    public function rules(): array
    {
        return ['direction' => ['required', Rule::in(['TO_SHOP', 'FROM_SHOP'])], 'amount' => ['required', new DecimalPrice], 'reference' => ['required', 'string', 'max:100'], 'note' => ['sometimes', 'nullable', 'string', 'max:1000']];
    }
}
