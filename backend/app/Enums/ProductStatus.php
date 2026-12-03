<?php

namespace App\Enums;

/** Trạng thái tin: nháp, chờ duyệt, đang bán, đã bán, đã ẩn, bị từ chối. */
enum ProductStatus: string
{
    case DRAFT = 'DRAFT';
    case PENDING = 'PENDING';
    case ACTIVE = 'ACTIVE';
    case SOLD = 'SOLD';
    case HIDDEN = 'HIDDEN';
    case REJECTED = 'REJECTED';
}
