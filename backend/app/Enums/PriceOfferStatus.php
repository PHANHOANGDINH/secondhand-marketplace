<?php

namespace App\Enums;

/** Trạng thái thương lượng: chờ trả lời, người bán đưa giá khác, đã chốt, từ chối, hủy, hết hạn, đã đặt hàng. */
enum PriceOfferStatus: string
{
    case PENDING = 'PENDING';
    case COUNTERED = 'COUNTERED';
    case ACCEPTED = 'ACCEPTED';
    case DECLINED = 'DECLINED';
    case CANCELLED = 'CANCELLED';
    case EXPIRED = 'EXPIRED';
    case ORDERED = 'ORDERED';

    /**
     * Các trạng thái còn đang thương lượng.
     *
     * @return list<string>
     */
    public static function openValues(): array
    {
        return [self::PENDING->value, self::COUNTERED->value, self::ACCEPTED->value];
    }

    /** Thương lượng còn mở hay không. */
    public function open(): bool
    {
        return in_array($this->value, self::openValues(), true);
    }
}
