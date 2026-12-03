<?php

namespace App\Enums;

/** Trạng thái danh mục: hoạt động, ngừng hoạt động. */
enum CategoryStatus: string
{
    case ACTIVE = 'ACTIVE';
    case INACTIVE = 'INACTIVE';
}
