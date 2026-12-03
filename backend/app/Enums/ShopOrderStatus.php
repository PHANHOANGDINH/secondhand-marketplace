<?php

namespace App\Enums;

/** Trạng thái phần đơn: chờ, đã xác nhận, đang chuẩn bị, đang giao, hoàn thành, đã hủy. */
enum ShopOrderStatus: string
{
    case PENDING = 'PENDING';
    case CONFIRMED = 'CONFIRMED';
    case PROCESSING = 'PROCESSING';
    case SHIPPING = 'SHIPPING';
    case COMPLETED = 'COMPLETED';
    case CANCELLED = 'CANCELLED';
}
