<?php

namespace App\Http\Requests\Domain;

use App\Enums\PriceOfferStatus;
use Illuminate\Validation\Rule;

/**
 * Kiểm tra một bước thương lượng giá.
 *
 * One turn of a negotiation. Which actions a role may take is checked by PriceOfferService.
 */
class PriceOfferActionRequest extends DomainRequest
{
    public function rules(): array
    {
        $counter = $this->input('action') === 'counter';

        return [
            'action' => ['required', Rule::in(['accept', 'counter', 'decline', 'cancel'])],
            'expected_status' => ['required', Rule::enum(PriceOfferStatus::class)],
            'price' => [$counter ? 'required' : 'prohibited', 'string', 'regex:/^\d{1,13}(\.\d{1,2})?$/'],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
