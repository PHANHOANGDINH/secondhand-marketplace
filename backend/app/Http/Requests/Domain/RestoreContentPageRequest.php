<?php

namespace App\Http\Requests\Domain;

/** Kiểm tra yêu cầu khôi phục một phiên bản cũ của trang thông tin. */
class RestoreContentPageRequest extends ContentRequest
{
    protected function fields(): array
    {
        return ['revision_id' => ['required', 'integer', 'min:1']];
    }
}
