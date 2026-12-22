<?php

namespace App\Http\Requests\Domain;

/** Kiểm tra dòng thông báo toàn trang; luôn có hạn hiển thị. */
class SiteAnnouncementRequest extends ContentRequest
{
    protected function fields(): array
    {
        return ['message' => ['required', 'string', 'max:300'], 'link' => SiteLink::RULES, ...$this->schedule(), 'ends_at' => ['required', 'date', 'after:starts_at']];
    }
}
