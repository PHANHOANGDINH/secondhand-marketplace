<?php

namespace App\Http\Requests\Domain;

use App\Enums\ShopAppealStatus;
use Illuminate\Validation\Rule;

/** Kiểm tra bộ lọc kháng nghị. */
class ShopAppealListRequest extends DomainRequest
{
    public function rules(): array
    {
        return ['status' => ['sometimes', Rule::enum(ShopAppealStatus::class)], 'page' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:50']];
    }
}
