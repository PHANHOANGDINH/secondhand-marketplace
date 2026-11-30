<?php

namespace App\Enums;

enum PriceOfferStatus: string
{
    case PENDING = 'PENDING';
    case COUNTERED = 'COUNTERED';
    case ACCEPTED = 'ACCEPTED';
    case DECLINED = 'DECLINED';
    case CANCELLED = 'CANCELLED';
    case EXPIRED = 'EXPIRED';
    case ORDERED = 'ORDERED';

    /** @return list<string> */
    public static function openValues(): array
    {
        return [self::PENDING->value, self::COUNTERED->value, self::ACCEPTED->value];
    }

    public function open(): bool
    {
        return in_array($this->value, self::openValues(), true);
    }
}
