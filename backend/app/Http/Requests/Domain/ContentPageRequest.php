<?php

namespace App\Http\Requests\Domain;

/** Kiểm tra trang thông tin; HTML được làm sạch khi lưu (ContentHtml). */
class ContentPageRequest extends ContentRequest
{
    protected function fields(): array
    {
        return ['title' => ['required', 'string', 'max:160'], 'body' => ['required', 'string', 'max:100000'], 'is_published' => ['required', 'boolean']];
    }
}
