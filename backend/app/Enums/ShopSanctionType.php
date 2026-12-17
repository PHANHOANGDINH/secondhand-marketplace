<?php

namespace App\Enums;

/** Chế tài admin đặt cho gian hàng sau một tố cáo. */
enum ShopSanctionType: string
{
    case WARNING = 'WARNING';
    case DEMOTE = 'DEMOTE';
    case REMOVE_BADGE = 'REMOVE_BADGE';
    case HIDE = 'HIDE';
    case LOCK = 'LOCK';

    /** Có thời hạn N ngày (bắt buộc). */
    public function timed(): bool
    {
        return in_array($this, [self::DEMOTE, self::REMOVE_BADGE, self::HIDE], true);
    }

    /** Được kháng nghị (một lần). */
    public function appealable(): bool
    {
        return $this !== self::WARNING;
    }

    public function label(): string
    {
        return match ($this) {
            self::WARNING => 'Cảnh cáo',
            self::DEMOTE => 'Giảm đề xuất',
            self::REMOVE_BADGE => 'Gỡ huy hiệu uy tín',
            self::HIDE => 'Tạm ẩn gian hàng',
            self::LOCK => 'Khóa gian hàng',
        };
    }
}
