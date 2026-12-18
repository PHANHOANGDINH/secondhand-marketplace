# Passi chủ động hơn: mời nhanh hơn, giới thiệu phiên đấu giá

Ngày: 2026-12-19.

Yêu cầu: "passi phải chủ động hơn nữa, chào mời nhanh hơn, kèm giới thiệu phiên đấu giá".

## Quyết định (đã hỏi)

| Câu hỏi | Chốt |
| --- | --- |
| Tốc độ | Nhanh: trang sản phẩm 8 giây (cũ 20), giỏ hàng 1,5 giây (cũ 3). Trang chủ và trang danh sách: mời đấu giá sau 5 giây. |
| Đấu giá | Mọi lời chào kèm thêm một câu về đấu giá, và có thêm lời mời riêng ở trang chủ/danh sách. |
| Giới hạn | 5 lời mời mỗi phiên trình duyệt (cũ 3). Vẫn tối đa 1 lời mời mỗi trang. Đóng hoặc "Để sau" thì loại đó nghỉ 24 giờ. Lời chào và "Nhắc tôi" không tính vào giới hạn. |

## Thay đổi

| Phần | Nội dung |
| --- | --- |
| Loại mới `auction_spotlight` | `AssistantNudgeType` có thêm loại này, nằm trong `client()` và `forGuests()`. Migration `2026_12_22_100000_add_auction_spotlight_nudge_type` chỉ thêm giá trị vào enum `assistant_nudges.type`. `down()` xóa các dòng loại mới rồi trả enum về như cũ. |
| Chọn phiên (`spotlight`) | Ưu tiên phiên đang diễn ra, kết thúc sớm nhất trước. Nếu không có thì lấy phiên sắp mở trong `auction_soon_hours` (24) giờ tới, mở sớm nhất trước. Chỉ lấy phiên của gian hàng `promotable`: đang hoạt động, không bị ẩn hay giảm đề xuất do chế tài, không nợ phí quá hạn. Ưu tiên món người dùng đã xem, rồi đến cùng danh mục. |
| Lời chào | Mọi lời chào (`greet_new`, `greet_return`, `greet_offers`) đều nối thêm `auction_line.live` hoặc `auction_line.upcoming`. Nút thứ ba đổi thành [Xem phiên đấu giá] → `/auctions`. Riêng `greet_auctions` vốn đã nói về đấu giá nên không nối thêm. |
| `greet_auctions` | Đổi từ "mở trong hôm nay" thành "mở trong 24 giờ tới". `openingToday` được đổi tên thành `openingSoon`; nó dùng chung `auctions()` và `pick()` với `spotlight`. |
| Mẫu câu | Nằm trong `config/assistant_messages.php`: `auction_line.*`, `auction_spotlight`, `.live` (nút [Vào đặt giá], [Xem tất cả phiên]) và `.upcoming` (nút [Nhắc tôi] chỉ dành cho tài khoản, [Xem phiên], [Xem tất cả phiên]). |
| Cấu hình | `config/assistant.php`: `session_limit` 5, thêm `auction_soon_hours` 24. |
| Frontend | `useAssistantNudges.js`: `SESSION_LIMIT` 5, `DWELL_MS` 8 000, `CART_PAUSE_MS` 1 500, thêm `SPOTLIGHT_MS` 5 000. Ở `/` và `/products`, sau 5 giây nếu tab đang mở thì xin `auction_spotlight`. Đổi trang thì hủy hẹn giờ. |

Các quy tắc cũ vẫn giữ: không chào hay mời khi đang thanh toán hoặc khi khung chat đang mở; không gọi Gemini; công tắc "Passi chủ động" tắt được tất cả.

## Kiểm thử

| Lệnh | Kết quả |
| --- | --- |
| `artisan test --filter='AssistantGreetingTest\|AssistantNudgeTest\|AuctionReminder'` | 22/22 PASS (237 assertions) |
| `artisan test --filter='Assistant\|Advisor\|Auction\|UserActivity\|ShopSanction'` | 166/166 PASS (1799 assertions) |
| `pint --test` | PASS |
| `vitest run` | 714/714 PASS (78 file) |
| `oxlint .`, `eslint .` | 0 / 0 |
| `npm run build` | PASS |

Test mới và test đã sửa:

- **Trang chủ/danh sách (backend):** không có phiên nào thì trả 204. Có phiên sắp mở thì giới thiệu kèm giờ và giá khởi điểm; khách không thấy nút [Nhắc tôi]. Có phiên đang diễn ra thì giới thiệu phiên kết thúc sớm nhất. Phiên của gian hàng bị hạ hạng không bao giờ được giới thiệu. Lời chào ưu đãi có kèm câu đấu giá. Bấm đóng thì loại đó nghỉ một ngày.
- **Lời chào:** `greet_new` có kèm câu đấu giá, nút thứ ba là [Xem phiên đấu giá]. Phiên mở sau hơn 24 giờ không được tính.
- **Giới hạn:** 5 lời mời mỗi phiên, lời mời thứ 6 trả 204 (backend). Vitest kiểm tra 5 bong bóng mỗi lượt và lời nhắc "Nhắc tôi" vẫn hiện.
- **Vitest:** ở `/` sau 5 giây có xin `auction_spotlight`. Rời trang trước 5 giây, hoặc ở trang không phải danh sách, thì không xin.

## DB dev

- Backup vào `.runtime/spotlight-backup.sql` ("Dump completed", khoảng 1,1 MB).
- Snapshot hash các bảng trước, sau, sau rollback và lần cuối nằm trong `.runtime/spotlight-hash-*.txt`.
- Rollback cho hash giống hệt trước khi migrate. Lần cuối chỉ checksum bảng `migrations` thay đổi.
- Cột `type` đã có giá trị `auction_spotlight`.

## Còn mở

- Trang `/shops` và `/auctions` không có lời mời riêng. Trang đấu giá thì người dùng đã ở đúng chỗ.
- Bộ test backend đầy đủ (khoảng 42 phút) chưa chạy; mới chạy các nhóm liên quan.
