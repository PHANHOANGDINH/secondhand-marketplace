<?php

namespace App\Http\Requests\Domain;

/** Kiểm tra banner trang chủ; ảnh bắt buộc khi thêm mới. */
class HomeBannerRequest extends ContentRequest
{
    protected function fields(): array
    {
        return ['title' => ['required', 'string', 'max:160'], 'link' => SiteLink::RULES, ...$this->schedule(), 'sort_order' => ['required', 'integer', 'min:0', 'max:100000'],
            'image' => [$this->route('banner') ? 'nullable' : 'required', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:2048']];
    }
}
