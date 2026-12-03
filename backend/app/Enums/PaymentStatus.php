<?php

namespace App\Enums;

/** Trạng thái thanh toán: chờ, đã trả, thất bại, đã hủy, đã hoàn tiền. */
enum PaymentStatus: string
{
    case PENDING = 'PENDING';
    case PAID = 'PAID';
    case FAILED = 'FAILED';
    case CANCELLED = 'CANCELLED';
    case REFUNDED = 'REFUNDED';
}
