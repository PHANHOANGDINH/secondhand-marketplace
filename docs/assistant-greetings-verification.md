# Phase C (phần bổ sung): Passi chào khi vào sàn, mời theo ngữ cảnh, "Nhắc tôi" phiên đấu giá

Ngày: 2026-12-17. Phần trước của Phase C (a2b9fda) đã có:

- Bảng `assistant_nudges` và bong bóng gợi ý.
- Các lời mời: ở lâu trang sản phẩm, tìm không ra, người bán nhập giá, bị trả giá cao hơn, giảm giá/sắp hết,
  tin mới, giỏ bỏ quên, phí sàn.
- Thời gian nghỉ 24 giờ và công tắc trong trang Tài khoản.

Phase này thêm những phần spec còn thiếu.

## Quyết định (đã hỏi)

- "Nhắc tôi" dùng bảng riêng `auction_reminders` đúng spec. "Theo dõi phiên" giữ nguyên.
- Lời nhắc 15 phút trước giờ mở dùng chung khóa chống trùng với lời nhắc của "Theo dõi", nên người làm cả hai
  chỉ nhận một thông báo.
- Phiên đấu giá đã có `starts_at` và trạng thái `SCHEDULED` ("Sắp diễn ra"), nên không cần thêm cột.

## Dữ liệu

Migration `2026_12_19_100000_add_assistant_greetings_and_auction_reminders`:

- `assistant_nudges`:
  - `user_id` cho phép null.
  - Thêm `guest_key` (khách) và `session_key` (phiên trình duyệt).
  - CHECK: phải có `user_id` hoặc `guest_key`.
  - Enum `type` thêm 10 loại: `greet_new`, `greet_return`, `greet_offers`, `greet_auctions`, `auction_upcoming`,
    `auction_ending`, `auction_reminder`, `auction_opened`, `cart_combine`, `deposit_low`.
- `auction_reminders(user_id, auction_id, remind_at, sent_at, opened_sent_at)`, unique(user_id, auction_id).
- `down()`: xóa bảng mới, xóa các dòng mà schema cũ không chứa được (của khách, loại mới), trả enum và cột cũ.

## Lời chào (C2): `GET /assistant/greeting`

Dùng header `X-Guest-Key` và `X-Assistant-Session`. Mỗi phiên trình duyệt chỉ chào một lần (kiểm cả ở máy chủ).
Chào xong thì ghi `shown_at` ngay.

| Thứ tự | Loại | Khi nào |
| --- | --- | --- |
| 1 | `greet_new` | Lần đầu (chưa có lời mời nào, chưa có thao tác). Nút: Xem món mới / Tìm theo ngân sách / Mình muốn bán đồ |
| 2 | `greet_return` | Món xem gần nhất còn bán. "Chào {tên}, món … vẫn còn đó, thêm {n} món tương tự mới đăng." Nút: Xem ngay / Gợi ý khác |
| 3 | `greet_auctions` | Có phiên mở trong hôm nay (giờ VN). Nêu món người dùng từng xem, hoặc phiên sớm nhất. Nút: Xem lịch đấu giá / Nhắc tôi |
| 4 | `greet_offers` | Có mã công khai của sàn còn dùng được. "Chào buổi sáng/trưa/chiều/tối! Hôm nay có {n} ưu đãi khách hàng…" |

## Mời theo ngữ cảnh (C3, C4, C4b)

Phía trình duyệt (`POST /assistant/nudges`, khách cũng dùng được):

- Trang sản phẩm, ngay khi vào: `auction_upcoming`, "Món này sẽ lên sàn đấu giá lúc {giờ}, giá khởi điểm {giá}".
  Nút [Nhắc tôi] chỉ hiện cho người đã đăng nhập.
- Trang sản phẩm, sau 20 giây: `product_dwell`, chọn một trong ba câu:
  - Đang đấu giá: mời vào đặt giá.
  - Rẻ hơn ≥ 5% so với giá trung bình của ít nhất 3 tin cùng danh mục: "rẻ hơn x%".
  - Còn lại: mời trả giá hoặc so giá.
- Giỏ hàng (`/cart`, sau 3 giây): `cart_combine`. Báo gian hàng còn món khác để gộp đơn, và số mã giảm giá dùng
  được (tính bằng `VoucherService::options`).

Phía máy chủ, phát sau commit:

- `auction_ending`: phiên sắp kết thúc trong 30 phút, gửi người đã trả giá, đang theo dõi hoặc vừa xem món.
- `deposit_low`: ký quỹ thiếu, gửi khi gian hàng bị yêu cầu nộp bù (Phase A).
- Lời mời gần ngưỡng chính thức có nói thêm lợi ích (huy hiệu, ưu tiên trong gợi ý).

"Nhắc tôi":

- API: `GET/POST/DELETE /auctions/{id}/reminder`. Có nút "Nhắc tôi khi mở" trên trang phiên `SCHEDULED`.
- Lệnh `assistant:auctions` chạy mỗi phút:
  - Gửi nhắc 15 phút trước giờ mở (`AUCTION_STARTING`), rồi lúc phiên mở (`AUCTION_OPENED`).
  - Mỗi lần gồm thông báo thường và bong bóng. Mỗi người mỗi mốc một lần (khóa dòng, có `sent_at`).
  - Phiên bị hủy thì không gửi.

## Câu chữ (C5)

Toàn bộ mẫu câu nằm trong `config/assistant_messages.php`, sửa ở đó mà không cần đụng code.

- Mỗi lời mời ≤ 2 câu, xưng "mình – bạn".
- Mỗi nút làm một việc: `ask` (hỏi Passi, chỉ lúc này mới gọi Gemini), `to` (mở trang) hoặc `remind`.
- Bong bóng luôn có "Để sau" và nút đóng.

## Chống làm phiền (C6, C7)

- Trình duyệt:
  - Lời chào 1 lần/phiên và không tính vào giới hạn lời mời.
  - Tối đa 3 lời mời/phiên, 1 bong bóng/trang.
  - Trang thanh toán (`/checkout`, `/auctions/:id/checkout`) không hiện gì; lời mời đến lúc đó chờ trang sau.
- Máy chủ cũng kiểm 3 lời mời/phiên theo `session_key`.
- Thời gian nghỉ 24 giờ tính theo tài khoản hoặc theo `guest_key`.
- Công tắc tắt thì không chào, không mời. Thông báo thường của "Nhắc tôi" vẫn gửi.
- Lời nhắc người dùng tự bấm "Nhắc tôi" luôn hiện: bỏ qua giới hạn phiên và thời gian nghỉ.
- `AssistantNudgeService::promotable`: không mời tin hoặc phiên của gian hàng không hoạt động, bị hạ hạng
  (`Shop::demoted`, Phase B/D) hoặc đang nợ phí quá hạn.
- Khách thấy Passi (lời chào, lời mời). Bấm vào robot hoặc chọn câu hỏi thì được đưa tới trang đăng nhập.

## Đo tỉ lệ bấm (C8)

- API `GET /admin/assistant/nudges/stats?days=` trả về theo từng loại: đã hiện, được bấm, bị đóng, tỉ lệ bấm.
- Trang admin "Lời mời của trợ lý" (`/admin/assistant`, có trong menu quản trị).

## Kiểm chứng

| Hạng mục | Kết quả |
| --- | --- |
| AssistantGreetingTest (mới, 7) + AuctionReminderTest (mới, 5) + AssistantNudgeTest (8) | 20/20 PASS |
| Nhóm liên quan (Assistant, Auction, Product, Cart, Checkout, PlatformFee, Commission, Profile, UserActivity, AdminPhase11, Voucher, Advisor, Notification) | 349/349 PASS (4301 assertions, ~32 phút) |
| Pint `--test` | PASS |
| Vitest | 706/706 (77 file) PASS |
| oxlint / eslint (không --fix) | 0 / 0 |
| `npm run build` | PASS |

Test mới, backend:

- Chào khách lần đầu đúng mẫu, mỗi phiên một lần; phiên sau chào theo buổi và mời ưu đãi.
- Khách đóng lời chào bằng khóa của mình (khóa khác nhận 404), loại đó nghỉ 24 giờ.
- Người quay lại nghe đúng mẫu; gian hàng bị hạ hạng không được nhắc; công tắc tắt.
- Phiên mở trong hôm nay; khách không có nút [Nhắc tôi].
- Giới hạn 3 lời mời/phiên; lời chào không tính.
- "Rẻ hơn 20%"; món sắp lên đấu giá; gian hàng bị hạ hạng không được mời.
- Gộp đơn và mã giảm giá trong giỏ.
- Mọi test lời chào đều kiểm `Http::assertNothingSent()`: không gọi Gemini.
- Phiên chưa mở không nhận giá trước `starts_at`.
- Nhắc 15 phút trước và lúc mở, mỗi mốc một lần, không trùng với "Theo dõi".
- Đặt nhắc muộn; hủy nhắc; phiên bị hủy thì không gửi; không nhắc phiên của chính mình hoặc phiên đã mở.
- Nhắc vẫn gửi khi loại đó đang nghỉ; công tắc tắt thì chỉ còn thông báo thường.
- Phiên sắp kết thúc: gửi người trả giá và người theo dõi, mỗi người một lần.
- Broadcast sau commit: đã kiểm trong AssistantNudgeTest.

Test mới, Vitest (AssistantNudges.spec):

- Khung chat tự chào khách với 3 nút trả lời nhanh mở trang; có header khóa khách; chỉ chào một lần.
- Khách chọn câu hỏi thì được đưa tới đăng nhập.
- 3 lời mời/phiên; nhắc đã đặt vẫn hiện.
- Không hiện ở trang thanh toán.
- Nút [Nhắc tôi] trong bong bóng.
- Nút "Nhắc tôi khi mở" trên trang phiên.
- Trang thống kê admin.

Advisor.spec giờ chạy với tài khoản đã đăng nhập (trò chuyện cần đăng nhập). AdminUI.spec: menu có 14 mục.

## Migrate DB dev

- Backup: `.runtime/greetings-backup.sql` (có "Dump completed", 53 bảng).
- Hash: `.runtime/greetings-hash-{before,after,rollback,final}.txt`.
  - rollback == before (khớp hoàn toàn).
  - final khác before ở `assistant_nudges` (cột mới, 1 dòng cũ vẫn còn), `migrations`, và bảng mới
    `auction_reminders` (rỗng).

## Còn mở

- "Gợi ý khác" ở lời chào người quay lại là câu hỏi cho Passi (cần đăng nhập, gọi Gemini khi bấm).
- Chưa chạy toàn bộ bộ test backend (~42 phút).
