<?php

namespace App\Enums;

/** Loại dịch vụ tin đăng. */
enum ServicePackageType: string
{
    case BUMP = 'BUMP';
    case PRIORITY = 'PRIORITY';
    case HIGHLIGHT = 'HIGHLIGHT';
    case PRO_SHOP = 'PRO_SHOP';

    /** Mua cho một tin đăng (còn lại: cho cả gian hàng). */
    public function forListing(): bool
    {
        return $this !== self::PRO_SHOP;
    }

    public function label(): string
    {
        return match ($this) {
            self::BUMP => 'Đẩy tin',
            self::PRIORITY => 'Tin ưu tiên',
            self::HIGHLIGHT => 'Tin nổi bật',
            self::PRO_SHOP => 'Cửa hàng Pro',
        };
    }
}
