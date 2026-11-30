<?php

namespace App\Http\Requests\Domain;

class VoucherOptionsRequest extends DomainRequest
{
    public function rules(): array
    {
        return ['cart_item_ids' => ['sometimes', 'array', 'min:1', 'max:100'], 'cart_item_ids.*' => ['required', 'integer', 'min:1', 'distinct']];
    }
}
