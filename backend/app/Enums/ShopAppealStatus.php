<?php

namespace App\Enums;

/** Trạng thái kháng nghị: chờ, chấp nhận, từ chối. */
enum ShopAppealStatus: string
{
    case PENDING = 'PENDING';
    case APPROVED = 'APPROVED';
    case REJECTED = 'REJECTED';
}
