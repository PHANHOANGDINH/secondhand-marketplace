<?php

namespace App\Enums;

/** Vai trò: người dùng, quản trị viên. */
enum UserRole: string
{
    case USER = 'USER';
    case ADMIN = 'ADMIN';
}
