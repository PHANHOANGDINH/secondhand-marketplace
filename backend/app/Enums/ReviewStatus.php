<?php

namespace App\Enums;

/** Trạng thái đánh giá: đang hiện, đã ẩn. */
enum ReviewStatus: string
{
    case PUBLISHED = 'PUBLISHED';
    case HIDDEN = 'HIDDEN';
}
