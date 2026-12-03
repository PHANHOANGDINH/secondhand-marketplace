<?php

namespace App\Http\Requests\Domain;

/**
 * Kiểm tra đề nghị giá đầu tiên của người mua.
 *
 * A buyer's first offer on a product. Price rules are checked by PriceOfferService.
 */
class PriceOfferRequest extends DomainRequest
{
    public function rules(): array
    {
        return [
            'price' => ['required', 'string', 'regex:/^\d{1,13}(\.\d{1,2})?$/'],
            'quantity' => ['required', 'integer', 'min:1', 'max:99'],
            'message' => ['nullable', 'string', 'max:500'],
        ];
    }
}
