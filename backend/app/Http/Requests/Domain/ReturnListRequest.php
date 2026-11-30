<?php

namespace App\Http\Requests\Domain;

use App\Enums\ReturnStatus;
use Illuminate\Validation\Rule;

class ReturnListRequest extends DomainRequest
{
    public function rules(): array
    {
        return ['status' => ['sometimes', Rule::enum(ReturnStatus::class)], 'page' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:50']];
    }
}
