<?php

namespace App\Enums;

/** Trạng thái gian hàng: chờ duyệt, hoạt động, bị khóa, bị từ chối. */
enum ShopStatus: string
{
    case PENDING = 'PENDING';
    case ACTIVE = 'ACTIVE';
    case SUSPENDED = 'SUSPENDED';
    case REJECTED = 'REJECTED';
}
