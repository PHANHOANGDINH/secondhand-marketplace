<?php

namespace App\Http\Requests\Domain;

use Illuminate\Validation\Rule;

/** An administrator confirms a reported fee transfer, or rejects it with a reason the seller will read. */
class FeeClaimActionRequest extends DomainRequest
{
    public function rules(): array
    {
        return [
            'action' => ['required', Rule::in(['CONFIRM', 'REJECT'])],
            'expected_status' => ['required', Rule::in(['PENDING'])],
            'reason' => ['required_if:action,REJECT', 'nullable', 'string', 'max:900'],
        ];
    }
}
