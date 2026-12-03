<?php

namespace App\Enums;

/** Trạng thái chung của đơn: chờ xử lý, đang xử lý, hoàn thành, hoàn thành một phần, đã hủy. */
enum OrderStatus: string
{
    case PENDING = 'PENDING';
    case IN_PROGRESS = 'IN_PROGRESS';
    case COMPLETED = 'COMPLETED';
    case PARTIALLY_COMPLETED = 'PARTIALLY_COMPLETED';
    case CANCELLED = 'CANCELLED';
}
