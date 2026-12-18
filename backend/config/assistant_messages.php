<?php

// Lời chào và lời mời của Passi (trợ lý của sàn). Sửa câu chữ ở đây, không cần sửa code.
//
// Each entry: 'message' (at most two short sentences, "mình – bạn") and 'replies' (quick replies; the bubble adds
// "Để sau" itself). A reply does one thing: 'ask' fills the question Passi answers (only then is Gemini called),
// 'to' opens a page of the site, 'remind' sets "Nhắc tôi" for the auction in the payload. 'users' => true: a reply
// shown to signed-in people only. Placeholders: :name, :price... are filled from the nudge's data. Names come with
// their quotes (“…”) already. Keys with a dot-suffix ("product_dwell.live") are variants of one type.
return [
    'greet_new' => [
        'message' => 'Chào bạn! Mình là trợ lý của sàn. Bạn đang tìm món gì? Mình gợi ý giúp nhé.',
        'replies' => [
            ['label' => 'Xem món mới', 'to' => '/products?sort=newest'],
            ['label' => 'Tìm theo ngân sách', 'to' => '/products?sort=price_asc'],
            ['label' => 'Mình muốn bán đồ', 'to' => '/seller/shop'],
        ],
    ],
    'greet_return' => [
        'message' => 'Chào :user, món :name vẫn còn đó, thêm :count món tương tự mới đăng.',
        'replies' => [
            ['label' => 'Xem ngay', 'to' => '/products/:slug'],
            ['label' => 'Gợi ý khác', 'ask' => 'Gợi ý giúp mình vài món giống :name đang bán trên sàn.'],
        ],
    ],
    'greet_return.alone' => [
        'message' => 'Chào :user, món :name bạn xem lần trước vẫn còn đó.',
        'replies' => [
            ['label' => 'Xem ngay', 'to' => '/products/:slug'],
            ['label' => 'Gợi ý khác', 'ask' => 'Gợi ý giúp mình vài món giống :name đang bán trên sàn.'],
        ],
    ],
    'greet_offers' => [
        'message' => ':hello! Hôm nay có :count ưu đãi khách hàng, bạn xem thử không?',
        'replies' => [
            ['label' => 'Xem ưu đãi', 'to' => '/my-vouchers'],
        ],
    ],
    // Greetings by the time of day (Vietnam time): before 11:00, before 14:00, before 18:00, then the evening.
    'hello' => ['morning' => 'Chào buổi sáng', 'noon' => 'Chào buổi trưa', 'afternoon' => 'Chào buổi chiều', 'evening' => 'Chào buổi tối'],
    'greet_auctions' => [
        'message' => 'Sắp có :count phiên đấu giá mở trong 24 giờ tới, có món :name bạn từng xem.',
        'replies' => [
            ['label' => 'Xem lịch đấu giá', 'to' => '/auctions'],
            ['label' => 'Nhắc tôi', 'remind' => true, 'users' => true],
        ],
    ],
    'greet_auctions.any' => [
        'message' => 'Sắp có :count phiên đấu giá mở trong 24 giờ tới, sớm nhất là :name lúc :time.',
        'replies' => [
            ['label' => 'Xem lịch đấu giá', 'to' => '/auctions'],
            ['label' => 'Nhắc tôi', 'remind' => true, 'users' => true],
        ],
    ],
    // One more sentence any greeting carries when there is an auction to introduce (running now, or opening soon),
    // with its quick reply in place of the greeting's third one.
    'auction_line.live' => 'Đang có :spot_count phiên đấu giá, phiên :spot_name kết thúc lúc :spot_time.',
    'auction_line.upcoming' => 'Sắp có :spot_count phiên đấu giá mở, sớm nhất là :spot_name lúc :spot_time.',
    'auction_line.reply' => ['label' => 'Xem phiên đấu giá', 'to' => '/auctions'],
    // Home and listing pages, a few seconds in: an auction worth a look.
    'auction_spotlight' => [
        'message' => 'Đang có :spot_count phiên đấu giá, phiên :spot_name đang ở :spot_price và kết thúc lúc :spot_time.',
        'replies' => [
            ['label' => 'Vào đặt giá', 'to' => '/auctions/:spot_id'],
            ['label' => 'Xem tất cả phiên', 'to' => '/auctions'],
        ],
    ],
    'auction_spotlight.live' => [
        'message' => 'Đang có :spot_count phiên đấu giá, phiên :spot_name đang ở :spot_price và kết thúc lúc :spot_time.',
        'replies' => [
            ['label' => 'Vào đặt giá', 'to' => '/auctions/:spot_id'],
            ['label' => 'Xem tất cả phiên', 'to' => '/auctions'],
        ],
    ],
    'auction_spotlight.upcoming' => [
        'message' => 'Sắp có :spot_count phiên đấu giá mở, sớm nhất là :spot_name lúc :spot_time, giá khởi điểm :spot_price.',
        'replies' => [
            ['label' => 'Nhắc tôi', 'remind' => true, 'users' => true],
            ['label' => 'Xem phiên', 'to' => '/auctions/:spot_id'],
            ['label' => 'Xem tất cả phiên', 'to' => '/auctions'],
        ],
    ],
    'product_dwell' => [
        'message' => 'Bạn đang cân nhắc :name? Bạn có thể trả giá với người bán, hoặc để mình so giá với các món tương tự nhé.',
        'replies' => [
            ['label' => 'Giá này có hợp lý không?', 'ask' => 'Món :name đang bán :price. Giá này có hợp lý không?'],
            ['label' => 'Tìm món tương tự', 'ask' => 'Tìm giúp mình món tương tự :name với giá tốt hơn.'],
        ],
    ],
    'product_dwell.cheaper' => [
        'message' => 'Món :name đang rẻ hơn :percent% so với giá trung bình trên sàn. Bạn muốn mình so kỹ hơn không?',
        'replies' => [
            ['label' => 'So giá giúp mình', 'ask' => 'Món :name đang bán :price, rẻ hơn :percent% so với giá trung bình. Có nên mua không?'],
            ['label' => 'Tìm món tương tự', 'ask' => 'Tìm giúp mình món tương tự :name với giá tốt hơn.'],
        ],
    ],
    'product_dwell.live' => [
        'message' => 'Món :name đang được đấu giá, giá hiện tại :price. Bạn vào đặt giá thử không?',
        'replies' => [
            ['label' => 'Vào đặt giá', 'to' => '/auctions/:auction_id'],
            ['label' => 'Có nên trả giá không?', 'ask' => 'Phiên đấu giá :name đang ở :price. Mình có nên trả giá không?'],
        ],
    ],
    'auction_upcoming' => [
        'message' => 'Món này sẽ lên sàn đấu giá lúc :time, giá khởi điểm :price.',
        'replies' => [
            ['label' => 'Nhắc tôi', 'remind' => true, 'users' => true],
            ['label' => 'Xem phiên', 'to' => '/auctions/:auction_id'],
        ],
    ],
    'auction_ending' => [
        'message' => 'Phiên đấu giá :name bạn quan tâm sắp kết thúc lúc :time, giá hiện tại :price.',
        'replies' => [
            ['label' => 'Vào đặt giá', 'to' => '/auctions/:auction_id'],
        ],
    ],
    'auction_reminder' => [
        'message' => 'Phiên đấu giá :name sẽ mở lúc :time, giá khởi điểm :price.',
        'replies' => [
            ['label' => 'Xem phiên', 'to' => '/auctions/:auction_id'],
        ],
    ],
    'auction_opened' => [
        'message' => 'Phiên :name vừa mở, vào đặt giá nhé.',
        'replies' => [
            ['label' => 'Vào đặt giá', 'to' => '/auctions/:auction_id'],
        ],
    ],
    'search_empty' => [
        'message' => 'Chưa có kết quả cho “:keyword”. Để mình gợi ý cách tìm khác nhé?',
        'replies' => [
            ['label' => 'Gợi ý từ khóa khác', 'ask' => 'Mình tìm “:keyword” mà không ra kết quả. Gợi ý giúp mình từ khóa khác hoặc món tương tự đang bán trên sàn.'],
        ],
    ],
    'cart_combine' => [
        'message' => 'Gian hàng :shop còn :count món khác, thêm vào giỏ để gộp một đơn nhé.',
        'replies' => [
            ['label' => 'Xem gian hàng', 'to' => '/shops/:shop_slug'],
        ],
    ],
    'cart_combine.vouchers' => [
        'message' => 'Gian hàng :shop còn :count món khác, thêm vào giỏ để gộp một đơn nhé. Bạn cũng có :vouchers mã giảm giá dùng được cho giỏ này.',
        'replies' => [
            ['label' => 'Xem gian hàng', 'to' => '/shops/:shop_slug'],
            ['label' => 'Thanh toán', 'to' => '/checkout'],
        ],
    ],
    'cart_combine.only_vouchers' => [
        'message' => 'Bạn có :vouchers mã giảm giá dùng được cho giỏ hàng này, nhớ chọn khi thanh toán nhé.',
        'replies' => [
            ['label' => 'Thanh toán', 'to' => '/checkout'],
        ],
    ],
    'price_hint' => [
        'message' => 'Món tương tự trên sàn đang bán khoảng :low – :high; :note.',
        'replies' => [
            ['label' => 'Hỏi Passi cách định giá', 'ask' => 'Mình đang đăng bán :name giá :price. Giá này có hợp lý không?'],
        ],
    ],
    'price_hint.notes' => ['high' => 'giá bạn nhập (:price) đang cao hơn', 'low' => 'giá bạn nhập (:price) đang thấp hơn', 'within' => 'giá bạn nhập nằm trong khoảng này'],
    'outbid' => [
        'message' => 'Có người vừa trả giá cao hơn bạn ở :name, giá hiện tại :price. Đặt lại giá không?',
        'replies' => [
            ['label' => 'Có nên trả tiếp không?', 'ask' => 'Phiên đấu giá :name đang ở :price. Mình có nên trả giá tiếp không?'],
            ['label' => 'Vào đặt giá', 'to' => '/auctions/:auction_id'],
        ],
    ],
    'price_drop' => [
        'message' => ':name bạn quan tâm vừa giảm từ :old_price còn :price.',
        'replies' => [
            ['label' => 'Giá mới đã tốt chưa?', 'ask' => 'Món :name vừa giảm từ :old_price còn :price. Giá này đã tốt chưa?'],
        ],
    ],
    'low_stock' => [
        'message' => ':name bạn quan tâm chỉ còn :stock món.',
        'replies' => [
            ['label' => 'Có nên mua ngay không?', 'ask' => 'Món :name giá :price chỉ còn :stock món. Mình có nên mua ngay không?'],
        ],
    ],
    'new_in_category' => [
        'message' => 'Có tin mới trong “:category”: :name, :price.',
        'replies' => [
            ['label' => 'Món này giá ổn không?', 'ask' => 'Món :name vừa đăng giá :price. Giá này ổn không?'],
        ],
    ],
    'cart_abandoned' => [
        'message' => 'Giỏ hàng của bạn còn :count món đang chờ.',
        'replies' => [
            ['label' => 'Món nào đáng mua nhất?', 'ask' => 'Giỏ hàng của mình có: :names. Món nào đáng mua nhất?'],
        ],
    ],
    'fee_due' => [
        'message' => 'Gian hàng còn :amount phí sàn cần nộp trước hết ngày :deadline.',
        'replies' => [
            ['label' => 'Nộp phí sàn thế nào?', 'ask' => 'Mình cần nộp :amount phí sàn trước hết ngày :deadline. Nộp thế nào cho nhanh?'],
        ],
    ],
    'fee_threshold' => [
        'message' => 'Doanh thu tháng này của gian hàng đã đạt :revenue, sắp chạm :threshold để thành gian hàng chính thức, có thể nhận huy hiệu uy tín và được ưu tiên trong gợi ý.',
        'replies' => [
            ['label' => 'Gian hàng chính thức là gì?', 'ask' => 'Doanh thu tháng này của mình là :revenue. Khi đạt :threshold và thành gian hàng chính thức thì phí sàn và ký quỹ :deposit thế nào?'],
        ],
    ],
    'deposit_low' => [
        'message' => 'Ký quỹ gian hàng còn thiếu :amount, nộp trước :deadline để tiếp tục nhận đơn COD nhé.',
        'replies' => [
            ['label' => 'Nộp ký quỹ', 'to' => '/seller/finance'],
            ['label' => 'Ký quỹ để làm gì?', 'ask' => 'Ký quỹ gian hàng chính thức dùng để làm gì và khi nào được hoàn lại?'],
        ],
    ],
];
