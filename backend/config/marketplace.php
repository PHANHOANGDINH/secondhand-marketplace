<?php

// Cấu hình chung của sàn. Đăng tin và bán hàng miễn phí: không có phí sàn, không có ký quỹ.
return [
    // Danh mục "Khác": món không thuộc danh mục nào; người bán ghi tên danh mục mong muốn, quản trị viên xếp lại.
    'other_category_slug' => 'khac',

    // Huy hiệu "Gian hàng uy tín" (TrustedShopService): số đơn hoàn tất tối thiểu, điểm trung bình tối thiểu trên ít
    // nhất ngần này đánh giá gian hàng, mở ít nhất ngần này ngày, không có chế tài trong ngần này ngày gần nhất.
    'trusted_shop' => [
        'orders' => (int) env('TRUSTED_SHOP_ORDERS', 5),
        'rating' => env('TRUSTED_SHOP_RATING', '4.5'),
        'reviews' => (int) env('TRUSTED_SHOP_REVIEWS', 2),
        'open_days' => (int) env('TRUSTED_SHOP_OPEN_DAYS', 30),
        'clean_days' => (int) env('TRUSTED_SHOP_CLEAN_DAYS', 90),
    ],
];
