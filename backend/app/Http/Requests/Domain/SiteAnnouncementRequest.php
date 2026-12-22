<?php

namespace App\Http\Requests\Domain;

/** Kiểm tra dòng thông báo toàn trang; luôn có hạn hiển thị. Mức ưu tiên 0–10: cao hơn hiện trước. */
class SiteAnnouncementRequest extends ContentRequest
{
    protected function fields(): array
    {
        return ['message' => ['required', 'string', 'max:300'], 'link' => SiteLink::RULES, 'priority' => ['sometimes', 'integer', 'min:0', 'max:10'], ...$this->schedule(), 'ends_at' => ['required', 'date', 'after:starts_at']];
    }
}
