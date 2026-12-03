<?php

namespace App\Enums;

/** Phương thức thanh toán: COD, ZaloPay, VNPay. */
enum PaymentMethod: string
{
    case COD = 'COD';
    case ZALOPAY = 'ZALOPAY';
    case VNPAY = 'VNPAY';
}
