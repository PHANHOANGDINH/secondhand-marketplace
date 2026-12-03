<?php

namespace App\Http\Requests\Domain;

use Illuminate\Validation\Rule;

/** Kiểm tra dữ liệu bật hoặc tắt nhiệm vụ. */
class VoucherMissionStatusRequest extends DomainRequest
{
    public function rules(): array
    {
        return ['expected_status' => ['required', Rule::in(['ACTIVE', 'INACTIVE'])], 'status' => ['required', Rule::in(['ACTIVE', 'INACTIVE'])]];
    }
}
