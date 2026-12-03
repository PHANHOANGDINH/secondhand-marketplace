<?php

namespace App\Enums;

/** Trạng thái bình luận: đang hiện, đã ẩn. */
enum VideoCommentStatus: string
{
    case Published = 'PUBLISHED';
    case Hidden = 'HIDDEN';
}
