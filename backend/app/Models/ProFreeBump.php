<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Một lượt đẩy tin miễn phí của Cửa hàng Pro, tính theo tháng (giờ Việt Nam). */
class ProFreeBump extends Model
{
    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = ['shop_id', 'listing_boost_id', 'product_id', 'month'];
}
