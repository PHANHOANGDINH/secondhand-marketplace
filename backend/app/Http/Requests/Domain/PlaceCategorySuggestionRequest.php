<?php

namespace App\Http\Requests\Domain;

/** Kiểm tra yêu cầu xếp các sản phẩm "Khác" mang một tên đề xuất vào danh mục có sẵn hoặc danh mục mới. */
class PlaceCategorySuggestionRequest extends DomainRequest
{
    public function rules(): array
    {
        return ['key' => ['required', 'string', 'max:80'],
            'category_id' => ['nullable', 'required_without:name', 'integer', 'min:1', 'exists:categories,id'],
            'name' => ['nullable', 'required_without:category_id', 'prohibits:category_id', 'string', 'min:2', 'max:100'],
            'parent_id' => ['nullable', 'integer', 'min:1', 'exists:categories,id'], 'reason' => ['required', 'string', 'max:1000']];
    }
}
