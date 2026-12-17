# Passi chủ động: chào và mời đúng lúc, không gọi Gemini

Ngày: 2026-12-18.

## Bước 0: khảo sát

Spec này trùng với Phase C đã commit:

- `a2b9fda`: bong bóng gợi ý, các lời mời phía máy chủ, công tắc.
- `c83c45c`: lời chào, lời mời theo ngữ cảnh, "Nhắc tôi" phiên đấu giá, trang tỉ lệ bấm.

Phần đã có không làm lại. Lần này chỉ bổ sung những gì còn thiếu.

| Mục spec | Hiện trạng trong code |
| --- | --- |
| Component, chat | `AdvisorChat.vue`, có bong bóng `AssistantNudgeBubble.vue`. Chat dùng `POST /advisor/ask` (RAG + Gemini). Khung chat mở/đóng bằng `toggle()`. |
| Kênh Reverb | `private-user.{id}`, sự kiện `AssistantNudgeCreated`. Frontend nghe qua `subscribeRealtime` trong `useAssistantNudges.js`. |
| Thao tác người dùng | `user_activities` (10 thao tác gần nhất, commit `2f67862`). |
| Đấu giá có `starts_at` | Đã có `starts_at` và trạng thái `SCHEDULED`. Không cần thêm cột, không phải dừng hỏi. |
| Ưu đãi, cờ gian hàng | Ưu đãi lấy từ `VoucherService::options` và mã giảm giá đang chạy. Cờ gian hàng: `Shop::demoted` (nợ phí bậc giảm hiển thị hoặc chế tài giảm đề xuất), `sanction_hidden_at`, `status`, `PlatformFeeService::overdue`. Cả bốn được gom trong `AssistantNudgeService::promotable`. |

## Quyết định (đã hỏi)

Spec gọi tên bảng là `passi_nudges`. Đã hỏi và chốt **giữ bảng `assistant_nudges`**: bảng này đã có đủ cột spec cần (`user_id` / `guest_key`, `type`, `payload`, `shown_at`, `clicked_at`, `dismissed_at`, `created_at`) và đang có dữ liệu. Không tạo bảng trùng.

## Đối chiếu spec

| Spec | Ở đâu |
| --- | --- |
| 1. `auction_reminders`, mẫu câu trong file riêng | Bảng `auction_reminders` (thêm cả `opened_sent_at`). Mẫu câu ở `config/assistant_messages.php`. |
| 1. Index theo `shown_at` | **Mới:** migration `2026_12_21_100000_add_shown_indexes_to_assistant_nudges`, thêm (user_id, type, shown_at) và (guest_key, type, shown_at). |
| 2. Lời chào: khách mới, người quay lại, theo buổi kèm ưu đãi, phiên đấu giá sắp mở | `GET /assistant/greeting` và `AssistantNudgeService::greeting`. |
| 3. Mời theo trang: ở lâu trang sản phẩm (so giá trung bình, trả giá/đặt giá), phiên sắp mở, tìm không ra, giỏ hàng, người bán nhập giá, sắp đạt ngưỡng gian hàng chính thức | `POST /assistant/nudges`: số liệu do backend tính. Thêm `price_hint` và `fee_threshold`. |
| 4. Mời theo sự kiện, đẩy qua Reverb sau commit | Có các loại `outbid`, `auction_ending`, `price_drop`, `low_stock`, `cart_abandoned`, `new_in_category`. Lời nhắc chạy bằng lệnh `assistant:auctions`, mỗi phút. |
| 5. Giọng điệu | Mỗi câu ≤ 2 câu, xưng mình – bạn. Luôn có nút trả lời nhanh và "Để sau". Chỉ nêu số khi backend có trả số. |
| 6. Tối đa 1 lời chào/phiên, 3 lời mời/phiên, 1/trang; cooldown 24 giờ; không bật ở trang thanh toán; khách lưu theo guest_key; [Nhắc tôi] luôn được gửi | Kiểm ở cả máy chủ và trình duyệt. |
| 6. Không bật khi người dùng đang gõ trong khung chat | **Mới:** `chatChanged(open)`. Khi khung chat mở, bong bóng ẩn (không tính là đóng) và không có lời mời mới. Đóng chat thì lời chào hoặc lời mời đang chờ mới hiện. |
| 6. Công tắc "Passi chủ động" | **Đổi nhãn:** "Gợi ý chủ động" thành "Passi chủ động". Mô tả nói rõ lời nhắc [Nhắc tôi] và thông báo thường vẫn đến khi tắt. |
| 6. Không mời gian hàng bị chế tài hoặc nợ phí | `promotable()`: gian hàng ACTIVE, không bị ẩn, không bị hạ hạng, không quá hạn phí. |
| 7. Đo lường | Ghi `shown`, `clicked`, `dismissed`. Trang admin `/admin/assistant` xem tỉ lệ bấm theo từng loại. |

## Thay đổi lần này

- `backend/database/migrations/2026_12_21_100000_add_shown_indexes_to_assistant_nudges.php`: thêm 2 index. `down()` xóa lại đúng 2 index đó.
- `frontend/src/composables/useAssistantNudges.js`:
  - `chatChanged()`.
  - `room()` trả false khi khung chat đang mở.
- `frontend/src/components/advisor/AdvisorChat.vue`: `watch(open, nudges.chatChanged)`.
- `frontend/src/components/ProactiveSuggestionsSetting.vue`: nhãn "Passi chủ động" và câu mô tả.
- Test:
  - `AssistantNudgeTest`: kiểm tra 2 index.
  - `AssistantNudges.spec`: không hiện gì khi chat đang mở; đóng chat thì lời mời đang chờ hiện ra.

## DB dev

- Sao lưu: `.runtime/passi-backup.sql` ("Dump completed").
- Hash trước khi migrate: `.runtime/passi-hash-before.txt` (55 bảng).
- Sau migrate: `assistant_nudges` từ 5 lên 7 index. Chỉ checksum bảng `migrations` thay đổi, dữ liệu các bảng khác giữ nguyên.
- Rollback: còn 5 index, hash **khớp** với trước khi migrate.
- Migrate lại: 7 index (`passi-hash-final.txt`).

## Kiểm chứng

| Bước | Kết quả |
| --- | --- |
| Backend: AssistantNudgeTest, AssistantGreetingTest, AuctionReminderTest, Advisor* | **32/32 PASS**, 375 assertion |
| Spec mục 8 (backend) | Các test đã có từ Phase C và vẫn qua: chào khách mới / người quay lại đúng mẫu, chào 1 lần/phiên, giới hạn 3, cooldown 24 giờ, công tắc tắt, `Http::assertNothingSent` (không gọi Gemini), broadcast sau commit (giao dịch rollback thì không phát), nhắc 15 phút trước và lúc mở, mỗi mốc một lần, phiên hủy không gửi, phiên chưa mở không nhận giá. |
| Pint | PASS |
| Vitest | **713/713 PASS** (78 file). Lần chạy đầu `Layout.spec` bị quá thời gian vì máy bận; chạy riêng 7/7 và chạy lại cả bộ đều qua. |
| oxlint · eslint (không --fix) · build | 0 · 0 · PASS |

## Còn mở

- Chưa chạy toàn bộ bộ test backend (~42 phút), mới chạy nhóm trợ lý. Các nhóm khác không bị đụng tới.
- Tên bảng giữ `assistant_nudges` thay vì `passi_nudges` (đã chốt).
