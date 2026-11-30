<?php

namespace App\Enums;

enum ReturnStatus: string
{
    case REQUESTED = 'REQUESTED';
    case APPROVED = 'APPROVED';
    case REJECTED = 'REJECTED';
    case DISPUTED = 'DISPUTED';
    case RETURN_SHIPPING = 'RETURN_SHIPPING';
    case RECEIVED = 'RECEIVED';
    case REFUNDED = 'REFUNDED';
    case CANCELLED = 'CANCELLED';

    /** Not finished yet: someone still has to act. */
    public function open(): bool
    {
        return ! in_array($this, [self::REJECTED, self::REFUNDED, self::CANCELLED], true);
    }
}
