<?php

namespace App\Enums;

/** Trạng thái trả hàng: đã yêu cầu, chấp nhận, từ chối, khiếu nại, đang gửi về, đã nhận, đã hoàn tiền, đã hủy. */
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

    /**
     * Yêu cầu còn cần xử lý hay không.
     *
     * Not finished yet: someone still has to act.
     */
    public function open(): bool
    {
        return ! in_array($this, [self::REJECTED, self::REFUNDED, self::CANCELLED], true);
    }
}
