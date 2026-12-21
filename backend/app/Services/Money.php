<?php

namespace App\Services;

/** Định dạng số tiền cho câu chữ hiển thị (không dùng để tính). */
class Money
{
    /** Số tiền kiểu Việt Nam: 1.250.000 ₫. */
    public static function vnd(string $amount): string
    {
        return number_format((float) $amount, 0, ',', '.').' ₫';
    }
}
