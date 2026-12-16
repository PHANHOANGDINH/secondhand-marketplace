<?php

namespace App\Enums;

/** Thao tác được lưu để gợi ý: xem sản phẩm, xem gian hàng, tìm kiếm, thêm vào giỏ. */
enum UserActivityAction: string
{
    case VIEW_PRODUCT = 'view_product';
    case VIEW_SHOP = 'view_shop';
    case SEARCH = 'search';
    case ADD_TO_CART = 'add_to_cart';
}
