<?php

// Lời chào và lời mời của Passi, như lúc đầu. Câu chữ đang dùng nằm trong CSDL (trang Quản lý nội dung).
//
// Each set: 'message' (at most two short sentences, "mình – bạn") and 'replies' (quick replies; the bubble adds "Để sau"
// itself). A reply does one thing: 'ask' fills the question Passi answers (only then is Gemini called), 'to' opens a page
// of the site, 'remind' sets "Nhắc tôi" for the auction in the payload. 'users' => true: shown to signed-in people only.
// Placeholders such as {tên} are filled from the nudge's data (AssistantMessages::PLACEHOLDERS); names come with their
// quotes (“…”) already. A key with a dot-suffix ("product_dwell.live") is a variant of one type.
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
        'message' => 'Chào {khách}, món {tên} vẫn còn đó, thêm {n} món tương tự mới đăng.',
        'replies' => [
            ['label' => 'Xem ngay', 'to' => '/products/:slug'],
            ['label' => 'Gợi ý khác', 'ask' => 'Gợi ý giúp mình vài món giống {tên} đang bán trên sàn.'],
        ],
    ],
    'greet_return.alone' => [
        'message' => 'Chào {khách}, món {tên} bạn xem lần trước vẫn còn đó.',
        'replies' => [
            ['label' => 'Xem ngay', 'to' => '/products/:slug'],
            ['label' => 'Gợi ý khác', 'ask' => 'Gợi ý giúp mình vài món giống {tên} đang bán trên sàn.'],
        ],
    ],
    'greet_offers' => [
        'message' => '{lời chào}! Hôm nay có {n} ưu đãi khách hàng, bạn xem thử không?',
        'replies' => [
            ['label' => 'Xem ưu đãi', 'to' => '/my-vouchers'],
        ],
    ],
    // {lời chào} by the time of day (Vietnam time): before 11:00, before 14:00, before 18:00, then the evening.
    'hello.morning' => ['message' => 'Chào buổi sáng', 'replies' => []],
    'hello.noon' => ['message' => 'Chào buổi trưa', 'replies' => []],
    'hello.afternoon' => ['message' => 'Chào buổi chiều', 'replies' => []],
    'hello.evening' => ['message' => 'Chào buổi tối', 'replies' => []],
    'greet_auctions' => [
        'message' => 'Sắp có {n} phiên đấu giá mở trong 24 giờ tới, có món {tên} bạn từng xem.',
        'replies' => [
            ['label' => 'Xem lịch đấu giá', 'to' => '/auctions'],
            ['label' => 'Nhắc tôi', 'remind' => true, 'users' => true],
        ],
    ],
    'greet_auctions.any' => [
        'message' => 'Sắp có {n} phiên đấu giá mở trong 24 giờ tới, sớm nhất là {tên} lúc {giờ}.',
        'replies' => [
            ['label' => 'Xem lịch đấu giá', 'to' => '/auctions'],
            ['label' => 'Nhắc tôi', 'remind' => true, 'users' => true],
        ],
    ],
    // One more sentence any greeting carries when there is an auction to introduce (running now, or opening soon),
    // with its quick reply in place of the greeting's third one.
    'auction_line.live' => [
        'message' => 'Đang có {số phiên} phiên đấu giá, phiên {tên phiên} kết thúc lúc {giờ phiên}.',
        'replies' => [
            ['label' => 'Xem phiên đấu giá', 'to' => '/auctions'],
        ],
    ],
    'auction_line.upcoming' => [
        'message' => 'Sắp có {số phiên} phiên đấu giá mở, sớm nhất là {tên phiên} lúc {giờ phiên}.',
        'replies' => [
            ['label' => 'Xem phiên đấu giá', 'to' => '/auctions'],
        ],
    ],
    // Home and listing pages, a few seconds in: an auction worth a look.
    'auction_spotlight' => [
        'message' => 'Đang có {số phiên} phiên đấu giá, phiên {tên phiên} đang ở {giá phiên} và kết thúc lúc {giờ phiên}.',
        'replies' => [
            ['label' => 'Vào đặt giá', 'to' => '/auctions/:spot_id'],
            ['label' => 'Xem tất cả phiên', 'to' => '/auctions'],
        ],
    ],
    'auction_spotlight.live' => [
        'message' => 'Đang có {số phiên} phiên đấu giá, phiên {tên phiên} đang ở {giá phiên} và kết thúc lúc {giờ phiên}.',
        'replies' => [
            ['label' => 'Vào đặt giá', 'to' => '/auctions/:spot_id'],
            ['label' => 'Xem tất cả phiên', 'to' => '/auctions'],
        ],
    ],
    'auction_spotlight.upcoming' => [
        'message' => 'Sắp có {số phiên} phiên đấu giá mở, sớm nhất là {tên phiên} lúc {giờ phiên}, giá khởi điểm {giá phiên}.',
        'replies' => [
            ['label' => 'Nhắc tôi', 'remind' => true, 'users' => true],
            ['label' => 'Xem phiên', 'to' => '/auctions/:spot_id'],
            ['label' => 'Xem tất cả phiên', 'to' => '/auctions'],
        ],
    ],
    // The bubble before went unanswered for 15 seconds: another listing, a paid one first.
    'product_spotlight' => [
        'message' => 'Bạn xem thử {tên} nhé, đang bán {giá}.',
        'replies' => [
            ['label' => 'Xem món này', 'to' => '/products/:slug'],
            ['label' => 'Tìm món tương tự', 'ask' => 'Tìm giúp mình món tương tự {tên} với giá tốt.'],
        ],
    ],
    'product_spotlight.sponsored' => [
        'message' => 'Tin ưu tiên: {tên}, đang bán {giá}. Bạn xem thử nhé?',
        'replies' => [
            ['label' => 'Xem món này', 'to' => '/products/:slug'],
            ['label' => 'Tìm món tương tự', 'ask' => 'Tìm giúp mình món tương tự {tên} với giá tốt.'],
        ],
    ],
    'product_dwell' => [
        'message' => 'Bạn đang cân nhắc {tên}? Bạn có thể trả giá với người bán, hoặc để mình so giá với các món tương tự nhé.',
        'replies' => [
            ['label' => 'Giá này có hợp lý không?', 'ask' => 'Món {tên} đang bán {giá}. Giá này có hợp lý không?'],
            ['label' => 'Tìm món tương tự', 'ask' => 'Tìm giúp mình món tương tự {tên} với giá tốt hơn.'],
        ],
    ],
    'product_dwell.cheaper' => [
        'message' => 'Món {tên} đang rẻ hơn {phần trăm}% so với giá trung bình trên sàn. Bạn muốn mình so kỹ hơn không?',
        'replies' => [
            ['label' => 'So giá giúp mình', 'ask' => 'Món {tên} đang bán {giá}, rẻ hơn {phần trăm}% so với giá trung bình. Có nên mua không?'],
            ['label' => 'Tìm món tương tự', 'ask' => 'Tìm giúp mình món tương tự {tên} với giá tốt hơn.'],
        ],
    ],
    'product_dwell.live' => [
        'message' => 'Món {tên} đang được đấu giá, giá hiện tại {giá}. Bạn vào đặt giá thử không?',
        'replies' => [
            ['label' => 'Vào đặt giá', 'to' => '/auctions/:auction_id'],
            ['label' => 'Có nên trả giá không?', 'ask' => 'Phiên đấu giá {tên} đang ở {giá}. Mình có nên trả giá không?'],
        ],
    ],
    'auction_upcoming' => [
        'message' => 'Món này sẽ lên sàn đấu giá lúc {giờ}, giá khởi điểm {giá}.',
        'replies' => [
            ['label' => 'Nhắc tôi', 'remind' => true, 'users' => true],
            ['label' => 'Xem phiên', 'to' => '/auctions/:auction_id'],
        ],
    ],
    'auction_ending' => [
        'message' => 'Phiên đấu giá {tên} bạn quan tâm sắp kết thúc lúc {giờ}, giá hiện tại {giá}.',
        'replies' => [
            ['label' => 'Vào đặt giá', 'to' => '/auctions/:auction_id'],
        ],
    ],
    'auction_reminder' => [
        'message' => 'Phiên đấu giá {tên} sẽ mở lúc {giờ}, giá khởi điểm {giá}.',
        'replies' => [
            ['label' => 'Xem phiên', 'to' => '/auctions/:auction_id'],
        ],
    ],
    'auction_opened' => [
        'message' => 'Phiên {tên} vừa mở, vào đặt giá nhé.',
        'replies' => [
            ['label' => 'Vào đặt giá', 'to' => '/auctions/:auction_id'],
        ],
    ],
    'search_empty' => [
        'message' => 'Chưa có kết quả cho “{từ khóa}”. Để mình gợi ý cách tìm khác nhé?',
        'replies' => [
            ['label' => 'Gợi ý từ khóa khác', 'ask' => 'Mình tìm “{từ khóa}” mà không ra kết quả. Gợi ý giúp mình từ khóa khác hoặc món tương tự đang bán trên sàn.'],
        ],
    ],
    'cart_combine' => [
        'message' => 'Gian hàng {gian hàng} còn {n} món khác, thêm vào giỏ để gộp một đơn nhé.',
        'replies' => [
            ['label' => 'Xem gian hàng', 'to' => '/shops/:shop_slug'],
        ],
    ],
    'cart_combine.vouchers' => [
        'message' => 'Gian hàng {gian hàng} còn {n} món khác, thêm vào giỏ để gộp một đơn nhé. Bạn cũng có {số mã} mã giảm giá dùng được cho giỏ này.',
        'replies' => [
            ['label' => 'Xem gian hàng', 'to' => '/shops/:shop_slug'],
            ['label' => 'Thanh toán', 'to' => '/checkout'],
        ],
    ],
    'cart_combine.only_vouchers' => [
        'message' => 'Bạn có {số mã} mã giảm giá dùng được cho giỏ hàng này, nhớ chọn khi thanh toán nhé.',
        'replies' => [
            ['label' => 'Thanh toán', 'to' => '/checkout'],
        ],
    ],
    'price_hint' => [
        'message' => 'Món tương tự trên sàn đang bán khoảng {giá thấp} – {giá cao}; {nhận xét}.',
        'replies' => [
            ['label' => 'Hỏi Passi cách định giá', 'ask' => 'Mình đang đăng bán {tên} giá {giá}. Giá này có hợp lý không?'],
        ],
    ],
    // {nhận xét} in the price hint: how the price typed compares.
    'price_note.high' => ['message' => 'giá bạn nhập ({giá}) đang cao hơn', 'replies' => []],
    'price_note.low' => ['message' => 'giá bạn nhập ({giá}) đang thấp hơn', 'replies' => []],
    'price_note.within' => ['message' => 'giá bạn nhập nằm trong khoảng này', 'replies' => []],
    'outbid' => [
        'message' => 'Có người vừa trả giá cao hơn bạn ở {tên}, giá hiện tại {giá}. Đặt lại giá không?',
        'replies' => [
            ['label' => 'Có nên trả tiếp không?', 'ask' => 'Phiên đấu giá {tên} đang ở {giá}. Mình có nên trả giá tiếp không?'],
            ['label' => 'Vào đặt giá', 'to' => '/auctions/:auction_id'],
        ],
    ],
    'price_drop' => [
        'message' => '{tên} bạn quan tâm vừa giảm từ {giá cũ} còn {giá}.',
        'replies' => [
            ['label' => 'Giá mới đã tốt chưa?', 'ask' => 'Món {tên} vừa giảm từ {giá cũ} còn {giá}. Giá này đã tốt chưa?'],
        ],
    ],
    'low_stock' => [
        'message' => '{tên} bạn quan tâm chỉ còn {còn lại} món.',
        'replies' => [
            ['label' => 'Có nên mua ngay không?', 'ask' => 'Món {tên} giá {giá} chỉ còn {còn lại} món. Mình có nên mua ngay không?'],
        ],
    ],
    'new_in_category' => [
        'message' => 'Có tin mới trong “{danh mục}”: {tên}, {giá}.',
        'replies' => [
            ['label' => 'Món này giá ổn không?', 'ask' => 'Món {tên} vừa đăng giá {giá}. Giá này ổn không?'],
        ],
    ],
    'service_bump' => [
        'message' => 'Tin {tên} mới có {lượt xem} lượt xem trong {số ngày} ngày qua. Đẩy tin lên đầu danh mục để nhiều người thấy hơn nhé.',
        'replies' => [
            ['label' => 'Xem gói đẩy tin', 'to' => '/seller/services?product=:product_id'],
            ['label' => 'Cách bán nhanh hơn?', 'ask' => 'Tin {tên} của mình giá {giá} ít người xem. Mình nên sửa gì để bán nhanh hơn?'],
        ],
    ],
    'cart_abandoned' => [
        'message' => 'Giỏ hàng của bạn còn {n} món đang chờ.',
        'replies' => [
            ['label' => 'Món nào đáng mua nhất?', 'ask' => 'Giỏ hàng của mình có: {các món}. Món nào đáng mua nhất?'],
        ],
    ],
];
