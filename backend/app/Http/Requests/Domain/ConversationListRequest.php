<?php

namespace App\Http\Requests\Domain;

/** Kiểm tra tham số danh sách hội thoại. */
class ConversationListRequest extends DomainRequest
{
    public function rules(): array
    {
        return ['page' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'between:1,50']];
    }
}
