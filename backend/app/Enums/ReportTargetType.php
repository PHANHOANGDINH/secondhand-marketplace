<?php

namespace App\Enums;

/** Loại nội dung bị báo cáo: sản phẩm, gian hàng, bình luận video. */
enum ReportTargetType: string
{
    case Product = 'PRODUCT';
    case Shop = 'SHOP';
    case VideoComment = 'VIDEO_COMMENT';

    /** Tên tiếng Việt của loại nội dung. */
    public function label(): string
    {
        return match ($this) {
            self::Product => 'Sản phẩm',
            self::Shop => 'Gian hàng',
            self::VideoComment => 'Bình luận video',
        };
    }
}
