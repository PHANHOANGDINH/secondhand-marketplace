<?php

// The information pages as first published: slug => [title, HTML]. Administrators change them in /admin/content.
// Seed of 2026_12_27_100100 only; 2026_12_29_100400 rewrites the sentences about payment (orders are cash on delivery).
return [
    'help' => ['Trợ giúp', <<<'HTML'
        <p>Những việc thường làm trên sàn, và nơi bắt đầu từng việc.</p>
        <h2>Mua hàng</h2>
        <p>Tìm món đồ bằng ô tìm kiếm hoặc danh mục, thêm vào giỏ hoặc bấm "Mua ngay", chọn địa chỉ và phương thức thanh toán. Đơn mua nằm ở mục "Đơn mua".</p>
        <p><a href="/products">Xem sản phẩm</a></p>
        <h2>Đăng tin</h2>
        <p>Bấm "Đăng tin", điền thông tin, tải ảnh rồi đăng. Tin hiện ngay, không chờ duyệt. Theo dõi ở "Quản lý tin".</p>
        <p><a href="/my-ads">Mở Quản lý tin</a></p>
        <h2>Đấu giá</h2>
        <p>Vào "Sàn đấu giá" để ra giá. Giá và thời gian do máy chủ xác nhận; người thắng thanh toán trong thời hạn được thông báo.</p>
        <p><a href="/auctions">Vào sàn đấu giá</a></p>
        <h2>Mã giảm giá</h2>
        <p>Nhập mã của sàn hoặc mã của gian hàng ở bước thanh toán rồi bấm "Áp dụng". Mỗi đơn dùng một mã của sàn và một mã cho mỗi gian hàng.</p>
        <p><a href="/cart">Mở giỏ hàng</a></p>
        <h2>Xác minh tài khoản</h2>
        <p>Sau khi đăng ký, bấm nút trong thư chúng tôi gửi hoặc nhập mã 6 số trong thư, rồi đăng nhập. Không nhận được thư thì yêu cầu gửi lại.</p>
        <p><a href="/verify-email">Trang xác minh</a></p>
        HTML],
    'safety' => ['An toàn mua bán', <<<'HTML'
        <p>Bốn thói quen giúp bạn mua bán yên tâm.</p>
        <blockquote>Không chuyển khoản riêng cho người bán, kể cả khi họ yêu cầu. Chỉ thanh toán qua giỏ hàng và bước đặt hàng.</blockquote>
        <h2>Thanh toán trên sàn</h2>
        <p>Chỉ thanh toán qua giỏ hàng và bước đặt hàng. Không chuyển khoản riêng cho người bán theo yêu cầu ngoài hệ thống.</p>
        <h2>Kiểm tra món đồ</h2>
        <p>Đọc kỹ mô tả tình trạng, xem ảnh và video đánh giá. Khi nhận hàng, kiểm tra trước khi xác nhận.</p>
        <h2>Báo cáo</h2>
        <p>Thấy tin đăng, gian hàng hoặc bình luận có dấu hiệu bất thường, hãy dùng nút "Báo cáo". Quản trị viên sẽ xem xét.</p>
        <p><a href="/reports">Xem báo cáo của tôi</a></p>
        <h2>Bảo vệ tài khoản</h2>
        <p>Không chia sẻ mật khẩu và mã xác minh. Đăng xuất khi dùng máy chung.</p>
        HTML],
    'contact' => ['Liên hệ', <<<'HTML'
        <p>Chọn đúng nơi để được trả lời nhanh nhất.</p>
        <blockquote>Passdi không có tổng đài hay hộp thư hỗ trợ: mọi trao đổi diễn ra ngay trên sàn, qua Chat và nút "Báo cáo".</blockquote>
        <h2>Người mua và người bán</h2>
        <p>Trao đổi về một món đồ bằng nút "Nhắn người bán" ở trang sản phẩm; tin nhắn nằm trong mục Chat.</p>
        <p><a href="/products">Tìm món đồ</a></p>
        <h2>Quản trị viên</h2>
        <p>Các vấn đề về nội dung được gửi qua nút "Báo cáo" ở tin đăng hoặc gian hàng.</p>
        <p><a href="/reports">Xem báo cáo của tôi</a></p>
        HTML],
    'about' => ['Giới thiệu', <<<'HTML'
        <p>Mỗi món đồ cũ là một đời mới cho ai đó.</p>
        <p>Passdi là sàn mua bán đồ đã qua sử dụng giữa người với người.</p>
        <blockquote>Mọi thanh toán đi qua giỏ hàng (ZaloPay hoặc COD) để người mua và người bán đều được bảo vệ.</blockquote>
        <h2>Đăng tin</h2>
        <p>Chụp ảnh, đặt giá và đăng. Tin hiện ngay cho người mua gần bạn.</p>
        <p><a href="/my-ads">Mở Quản lý tin</a></p>
        <h2>Mua giá cố định</h2>
        <p>Thêm vào giỏ hoặc mua ngay, thanh toán ngay trên sàn.</p>
        <p><a href="/products">Xem sản phẩm</a></p>
        <h2>Đấu giá</h2>
        <p>Ra giá trực tiếp, thắng phiên là thanh toán.</p>
        <p><a href="/auctions">Vào sàn đấu giá</a></p>
        <h2>Gian hàng</h2>
        <p>Xem người bán, đánh giá và video của từng gian hàng, rồi trò chuyện với họ.</p>
        <p><a href="/shops">Khám phá gian hàng</a></p>
        <h2>Bán hàng miễn phí</h2>
        <p>Đăng tin và bán hàng trên Passdi không mất phí, không có phần trăm trên đơn hàng. Người bán có thể tự chọn mua dịch vụ để tin được nhiều người thấy hơn; mã giảm giá của sàn do sàn chịu.</p>
        <p><a href="/seller/shop">Mở gian hàng</a></p>
        HTML],
    'terms' => ['Quy chế hoạt động', <<<'HTML'
        <p>Những quy định áp dụng cho người mua, người bán và quản trị viên.</p>
        <h2>Tin đăng</h2>
        <p>Người bán mô tả trung thực tình trạng món đồ. Tin đăng và gian hàng hiển thị ngay, không chờ duyệt; quản trị viên xem xét các tin bị báo cáo.</p>
        <h2>Đơn hàng</h2>
        <p>Giá và tồn kho được máy chủ kiểm tra lại khi đặt hàng. Đơn có thể bị hủy theo các trạng thái cho phép; tồn kho được hoàn lại khi hủy.</p>
        <h2>Đấu giá</h2>
        <p>Người bán không tự ra giá cho phiên của mình. Quản trị viên có thể hủy phiên vi phạm kèm lý do.</p>
        <h2>Xử lý vi phạm</h2>
        <p>Quản trị viên có thể ẩn tin đăng, ẩn bình luận hoặc tạm đình chỉ gian hàng; mọi thao tác đều được ghi nhật ký.</p>
        <h2>Dịch vụ tin đăng</h2>
        <p>Đăng tin và bán hàng miễn phí. Người bán có thể tự chọn mua dịch vụ để tin được nhiều người thấy hơn; tin trả phí luôn có nhãn. Gian hàng đang bị chế tài không mua được dịch vụ, dịch vụ đang chạy tạm dừng và chạy tiếp thời gian còn lại khi hết chế tài.</p>
        HTML],
    'privacy' => ['Chính sách bảo mật', <<<'HTML'
        <p>Sàn lưu gì về bạn, và lưu ở đâu.</p>
        <h2>Dữ liệu được lưu</h2>
        <p>Thông tin tài khoản, địa chỉ giao hàng, đơn hàng, tin nhắn và báo cáo bạn gửi.</p>
        <h2>Thư điện tử và mật khẩu</h2>
        <p>Thư điện tử dùng để đăng nhập, xác minh tài khoản và lấy lại mật khẩu. Mật khẩu và mã xác minh chỉ được lưu ở dạng băm, không lưu bản gốc.</p>
        <h2>Gợi ý sản phẩm</h2>
        <p>Khi bạn đã đăng nhập, sàn ghi lại sản phẩm bạn xem và từ khóa bạn tìm để gợi ý tin đăng. Không lưu địa chỉ IP. Khách chưa đăng nhập không bị ghi.</p>
        <h2>Trên trình duyệt</h2>
        <p>Khu vực đã chọn, chế độ sử dụng và trạng thái đã xem hướng dẫn được lưu trong trình duyệt của bạn, không gửi lên máy chủ.</p>
        <h2>Thanh toán</h2>
        <p>Sàn không lưu thông tin thẻ hay tài khoản ngân hàng.</p>
        <h2>Lượt xem tin đăng</h2>
        <p>Sàn đếm tổng số lượt xem và lượt nhấp mỗi ngày của từng tin để người bán biết hiệu quả. Chỉ lưu con số, không lưu ai đã xem.</p>
        HTML],
];
