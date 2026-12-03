<?php

namespace App\Exceptions;

/** Lỗi nội bộ: giỏ hàng thay đổi trong lúc đặt hàng, cần thử lại. */
class CheckoutPlanChanged extends \RuntimeException {}
