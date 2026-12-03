<?php

namespace App\Http\Requests\Domain;

use Illuminate\Validation\Rule;

/** Kiểm tra quyết định về kháng nghị. */
class DecideShopAppealRequest extends DomainRequest
{
    public function rules(): array
    {
        return ['expected_status' => ['required', Rule::in(['PENDING'])], 'decision' => ['required', Rule::in(['APPROVED', 'REJECTED'])], 'reason' => ['required', 'string', 'max:1000']];
    }
}
