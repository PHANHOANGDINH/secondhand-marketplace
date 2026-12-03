<?php

namespace App\Http\Requests\Domain;

use App\Enums\ProductCondition;
use Illuminate\Validation\Rule;

/** Kiểm tra dữ liệu xin gợi ý giá. */
class PriceSuggestionRequest extends DomainRequest
{
    public function rules(): array
    {
        return [
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'condition' => ['sometimes', 'nullable', Rule::enum(ProductCondition::class)],
            'name' => ['sometimes', 'nullable', 'string', 'max:200'],
            'exclude_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ];
    }
}
