# Phase 3 – Quản trị nội dung: kiểm chứng

Quản trị viên sửa nội dung trang web ở `/admin/content`, không cần sửa mã: gói dịch vụ, 6 trang thông tin, banner trang chủ,
dòng thông báo, câu hỏi thường gặp, câu chữ của Passi. `/admin/finance` thành báo cáo doanh thu dịch vụ.

## CSDL (chỉ thêm)

| Migration | Nội dung |
|---|---|
| `2026_12_27_100000` | `content_pages`, `content_page_revisions`, `home_banners`, `site_announcements`, `faq_items`, `assistant_templates` (`code` duy nhất, `message`, `replies` JSON), `assistant_switches` (`type` duy nhất, `is_enabled`). `down()` xóa đúng 7 bảng này |
| `2026_12_27_100100` | Nội dung đầu: 6 trang (mỗi trang một phiên bản đầu), 6 câu hỏi, 36 bộ câu Passi. `down()` xóa đúng các dòng đó |

Nội dung đầu lấy từ chữ đang có trên trang (`database/content/pages.php`, `faqs.php`, `assistant_messages.php`). Trang
"Chính sách bảo mật" có mục "Lượt xem tin đăng", "Quy chế" có mục "Dịch vụ tin đăng"; không trang nào còn nhắc phí sàn
hay ký quỹ. `config/assistant_messages.php` đã chuyển sang CSDL và được xóa.

## Quy tắc chung

- Chỉ ADMIN (`EnsureAdmin`); người dùng thường nhận 403, khách nhận 401.
- Mỗi lần lưu gửi kèm `expected_updated_at`; người khác đã lưu trước thì trả 409. Ghi trong giao dịch, khóa dòng.
- Mọi thay đổi ghi nhật ký `content.created` / `content.updated` / `content.deleted`, nêu trường nào đổi, từ gì sang gì.
- Khách đọc qua API công khai `/api/v1/content/{pages/{slug},faqs,site}` có cache. Cache được xóa sau khi giao dịch lưu
  xong, nên thay đổi hiện ngay. Banner và thông báo được lọc theo thời gian lúc đọc, không cache kết quả lọc.

## Từng mục

| Mục | Thực hiện |
|---|---|
| Gói dịch vụ | Thêm, sửa, ẩn/hiện. Loại gói không đổi sau khi tạo. Giá ≥ 1.000 ₫, tối đa 9 chữ số. Lượt mua cũ giữ bản chụp lúc mua, đổi giá chỉ áp dụng cho lượt sau |
| Trang thông tin | Soạn bằng trình soạn thảo cơ bản (đậm, nghiêng, tiêu đề, danh sách, trích dẫn, liên kết). Mỗi lần đổi tiêu đề hoặc nội dung lưu một phiên bản; xem và khôi phục phiên bản cũ (khôi phục tạo phiên bản mới, không xóa gì). Có thể ẩn trang |
| Làm sạch HTML | `symfony/html-sanitizer` trên máy chủ, khi lưu. Chỉ giữ p, br, h2, h3, strong, b, em, i, u, ul, ol, li, blockquote, hr và `a[href]` (https, mailto, tel, đường dẫn trong trang), luôn thêm `rel="noopener"`. Bỏ script, style, iframe, sự kiện `on*`, `javascript:` |
| Banner trang chủ | Ảnh cắt 3:1, liên kết, thời gian hiển thị, thứ tự, bật/tắt |
| Thông báo | Một dòng trên đầu trang, bắt buộc có ngày hết hạn, tự ẩn khi hết hạn. Người xem đóng được (nhớ trong phiên) |
| Câu hỏi thường gặp | Theo nhóm, hiện ở trang Trợ giúp |
| Câu chữ Passi | Sửa lời và nút trả lời theo từng bộ. Biến như `{tên}`, `{n}`, `{giá}` được kiểm khi lưu: biến không có trong bộ đó thì báo lỗi. Số nút và loại nút giữ nguyên. Công tắc bật/tắt từng loại lời mời; lời nhắc người dùng tự bấm "Nhắc tôi" luôn được gửi |

## Doanh thu dịch vụ (`/admin/finance`)

Theo tháng chọn:
- tổng doanh thu và số lượt mua;
- theo gói (tên và tiền lấy từ bản chụp lúc mua);
- theo ngày giờ Việt Nam, và 12 tháng gần nhất;
- số tin được đẩy;
- tỉ lệ người bán có mua (trên số gian hàng đang mở).

Chỉ tính lượt đã thanh toán, theo ngày ZaloPay xác nhận tiền; lượt chờ và lượt hoàn tiền không tính. Tiền cộng bằng BCMath.
Phần tiền đơn hàng cần chuyển cho gian hàng vẫn ở cuối trang. Trang Tổng quan có ô doanh thu dịch vụ tháng này và biểu đồ
12 tháng.

## DB dev

- Sao lưu `.runtime/p3-dev-backup.sql`; trước đó đã chạy thử trên CSDL test (migrate, rollback 2 bước, migrate).
- Trên DB dev, migrate rồi rollback 2 bước: bảng và CHECK khớp trước khi migrate (`p3-before.txt` = `p3-rolledback.txt`).
- Migrate lại: chỉ thêm 7 bảng và đổi `migrations` (`p3-migrated.txt`).
- Gọi API trên DB dev: `/content/pages/about` 200, trang không có 404, `/content/faqs` 2 nhóm, `/content/site` 200.

## Kiểm chứng

| Kiểm tra | Kết quả |
|---|---|
| Backend, trọn bộ, 3 tiến trình nối tiếp | 716/716 qua (351 + 306 + 59 lớp dựng lại CSDL mỗi test), 8838 assertion |
| `SiteContentTest` (13), `ServiceRevenueTest` (1) | qua: chỉ admin sửa, HTML độc bị làm sạch, khôi phục phiên bản, 409, banner và thông báo theo thời gian, biến Passi, công tắc, đổi giá không ảnh hưởng lượt mua cũ |
| Pint | qua |
| Vitest | 737/737, 81 tệp. Mới: `SiteContent.spec.js` (8), `StaticPages.spec.js` đọc nội dung từ API. Sửa test cũ: số mục menu quản trị, bỏ thẻ "bước tiếp theo" của trang tĩnh cũ |
| oxlint, eslint (không --fix), build | qua |
| Ảnh chụp 1440 và 390 | `/admin/content` (gói, trang, Passi), `/admin/finance`, `/admin/dashboard`, trang chủ có banner và thông báo, `/about`, `/help`: không tràn ngang, không lỗi trang |

## Lưu ý

- Cài thêm `symfony/html-sanitizer` 8.2.2 (đã được đồng ý); Composer không đổi gói nào khác. `composer` báo các cảnh báo
  bảo mật của gói cũ, có từ trước, không thuộc phạm vi việc này.
- Lúc kiểm tra, máy chủ dev (cổng 8000) không chạy, nên API được gọi qua HTTP kernel của Laravel thay vì qua mạng.
- Ảnh chụp dùng API giả lập, không dùng dữ liệu thật.

## Câu hỏi đã được trả lời

1. Giữ một dòng thông báo; đã thêm mức ưu tiên (xem `docs/dich-vu-bo-sung-verification.md`).
2. Chèn ảnh vào trang thông tin: chưa làm, ghi ở phần hạn chế của `docs/dich-vu-bo-sung-verification.md`.
