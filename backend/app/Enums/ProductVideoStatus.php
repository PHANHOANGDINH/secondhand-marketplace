<?php

namespace App\Enums;

/** Trạng thái video: đang xử lý, sẵn sàng, đã ẩn, lỗi. */
enum ProductVideoStatus: string
{
    case Processing = 'PROCESSING';
    case Ready = 'READY';
    case Hidden = 'HIDDEN';
    case Failed = 'FAILED';
}
