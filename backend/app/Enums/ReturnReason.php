<?php

namespace App\Enums;

/** Lý do trả hàng. */
enum ReturnReason: string
{
    case NOT_AS_DESCRIBED = 'NOT_AS_DESCRIBED';
    case DAMAGED = 'DAMAGED';
    case WRONG_ITEM = 'WRONG_ITEM';
    case MISSING_PARTS = 'MISSING_PARTS';
    case CHANGED_MIND = 'CHANGED_MIND';
    case OTHER = 'OTHER';

    /**
     * Lý do thuộc lỗi người bán hay không (người mua không mất phí).
     *
     * The item did not match the sale: once the seller (or an administrator) accepts, the buyer pays no fee.
     */
    public function sellerFault(): bool
    {
        return ! in_array($this, [self::CHANGED_MIND, self::OTHER], true);
    }
}
