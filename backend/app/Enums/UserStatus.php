<?php

namespace App\Enums;

/** Trạng thái tài khoản: hoạt động, bị khóa. */
enum UserStatus: string
{
    case ACTIVE = 'ACTIVE';
    case SUSPENDED = 'SUSPENDED';
}
