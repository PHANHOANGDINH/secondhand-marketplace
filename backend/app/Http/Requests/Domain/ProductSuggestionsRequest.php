<?php

namespace App\Http\Requests\Domain;

/** Kiểm tra từ khóa gợi ý tìm kiếm. */
class ProductSuggestionsRequest extends DomainRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('q'))) {
            $this->merge(['q' => trim($this->input('q'))]);
        }
    }

    public function rules(): array
    {
        return ['q' => ['required', 'string', 'min:2', 'max:100']];
    }
}
