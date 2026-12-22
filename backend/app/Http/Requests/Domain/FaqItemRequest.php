<?php

namespace App\Http\Requests\Domain;

/** Kiểm tra câu hỏi thường gặp (chữ thuần, không HTML). */
class FaqItemRequest extends ContentRequest
{
    protected function fields(): array
    {
        return ['group_name' => ['required', 'string', 'max:80'], 'question' => ['required', 'string', 'max:300'], 'answer' => ['required', 'string', 'max:5000'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:100000'], 'is_active' => ['required', 'boolean']];
    }
}
