<?php

namespace App\Http\Requests\Domain;

use Illuminate\Validation\Rule;

class VoucherMissionStatusRequest extends DomainRequest
{
    public function rules(): array
    {
        return ['expected_status' => ['required', Rule::in(['ACTIVE', 'INACTIVE'])], 'status' => ['required', Rule::in(['ACTIVE', 'INACTIVE'])]];
    }
}
