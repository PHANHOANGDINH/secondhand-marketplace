<?php

namespace App\Enums;

/** Tình trạng món đồ: như mới, tốt, đã dùng nhiều, cần sửa chữa. */
enum ProductCondition: string
{
    case LIKE_NEW = 'LIKE_NEW';
    case GOOD = 'GOOD';
    case FAIR = 'FAIR';
    case POOR = 'POOR';
}
