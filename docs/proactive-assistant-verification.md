# Phase C – Chatbot chủ động (Passi gợi ý trước): kiểm chứng

Ngày: 2026-12-17.

## Nguyên tắc
- Bong bóng gợi ý chỉ dùng luật đơn giản và **không gọi Gemini**. RAG/Gemini chỉ chạy khi người dùng bấm một câu trả lời nhanh: khung chat mở ra và gửi sẵn câu hỏi qua `/advisor/chat` như lúc gõ tay.
- Sự kiện quan trọng (bị trả giá cao hơn, nợ phí sàn) **vẫn gửi thông báo thường** như trước. Bong bóng chỉ là thêm, không thay thế.

## C1. Bảng `assistant_nudges`
Migration `2026_12_17_300000_create_assistant_nudges_table`. Chỉ thêm mới; `down()` xóa bảng và cột.

| Cột | Kiểu |
|---|---|
| `user_id` | FK users, cascade |
| `type` | enum (10 giá trị, bảng dưới) |
| `payload` | json |
| `dedupe_key` | varchar(191): chống gửi trùng cùng một sự kiện |
| `shown_at`, `clicked_at`, `dismissed_at` | datetime(6), nullable |
| `created_at`, `updated_at` | datetime(6) |

Thêm cột `users.proactive_suggestions` (boolean, mặc định `true`): công tắc bật/tắt gợi ý chủ động.

## C2. Gợi ý do trình duyệt xin (`POST /assistant/nudges`)
| Loại | Khi nào | Nơi gọi |
|---|---|---|
| `product_dwell` | Ở trang `/products/:slug` quá 20 giây | `AdvisorChat` → `pageChanged` |
| `search_empty` | Tìm kiếm có từ khóa mà ra 0 kết quả | `ProductsView` |
| `price_hint` | Người bán gõ giá và dừng 1,5 giây (khác giá đang lưu) | `SellerProductEditor` |

- Máy chủ dựng lại nội dung từ dữ liệu thật (sản phẩm còn bán, khoảng giá cùng danh mục). Không đủ dữ liệu thì trả 204, không hiện gì.
- Gợi ý loại này lưu với `shown_at` ghi ngay.

## C3. Gợi ý do máy chủ đẩy
Phát qua kênh riêng `user.{id}` với tên sự kiện `AssistantNudgeCreated` (`ShouldBroadcastNow` và `ShouldDispatchAfterCommit`): **chỉ phát sau khi transaction commit**.

| Loại | Kích hoạt | Khóa chống trùng |
|---|---|---|
| `outbid` | `AuctionNotificationService::outbid` (cạnh notification cũ) | `bid:{id}` |
| `price_drop` | `ProductService::update`: giá mới thấp hơn giá cũ | `price:{sp}:{giá}` |
| `low_stock` | Tồn kho giảm xuống ≤ 2 (trước đó > 2) | `stock:{sp}:{tồn}` |
| `new_in_category` | Lần đăng bán đầu tiên, gửi người đã xem ≥ 2 món cùng danh mục | `new:{sp}` |
| `cart_abandoned` | Lệnh `assistant:nudge-carts` (mỗi giờ): giỏ không đổi > 24 giờ | `cart:{thời điểm giỏ}` |
| `fee_due` | `PlatformFeeService` khi gửi nhắc phí sắp đến hạn | `fee-due:{shop}:{kỳ}` |
| `fee_threshold` | `CommissionService` khi doanh thu tháng vượt 80% ngưỡng miễn phí | `fee-threshold:{shop}:{kỳ}` |

- `price_drop` và `low_stock` gửi cho người có món trong giỏ hoặc trong 10 thao tác gần nhất (`user_activities` của Phase B). Không gửi chủ gian hàng; tối đa 50 người mỗi sự kiện (`assistant.audience_limit`).
- Đơn vị tiền dùng BCMath. Nội dung hiển thị do `present()` dựng bằng tiếng Việt; `type` giữ dạng enum.

## C4. Bong bóng
- `AssistantNudgeBubble.vue` nằm cạnh nút chat, thay lời chào mặc định khi đang có gợi ý.
- Gồm câu gợi ý, tối đa 2 câu trả lời nhanh, nút "Để sau" và nút đóng (`aria-label` "Đóng gợi ý của Passi").
- Bấm một câu trả lời nhanh: mở khung chat và gửi câu hỏi đã soạn sẵn. Chỉ lúc này mới gọi RAG/Gemini.

## C5. Chống làm phiền
| Luật | Cài đặt |
|---|---|
| Tối đa 2 bong bóng mỗi phiên | `sessionStorage` `passi-nudges-shown`, `SESSION_LIMIT = 2` |
| Tối đa 1 bong bóng mỗi trang | Gợi ý đến sau xếp hàng, hiện ở trang kế tiếp |
| Đóng hoặc "Để sau" thì loại đó nghỉ 24 giờ | Trình duyệt: `localStorage` `passi-nudge-rest`. Máy chủ: `allowed()` kiểm tra `dismissed_at` trong `assistant.cooldown_hours` |
| Công tắc bật/tắt | "Gợi ý chủ động từ Passi" trong trang Tài khoản (`PATCH /profile`, `proactive_suggestions`). Tắt thì máy chủ không tạo, trình duyệt không xin và không hiện |
| Không gửi lại cùng sự kiện | `dedupe_key` trong 24 giờ |

## C6. Đo tỉ lệ bấm
`PATCH /assistant/nudges/{id}` với `event` là `shown`, `clicked` hoặc `dismissed`. Mỗi mốc ghi một lần; gợi ý của người khác trả 404. Tỉ lệ bấm = `clicked_at` / `shown_at`. Chưa có màn hình xem.

`GET /assistant/nudges/pending` trả các gợi ý chưa hiện và chưa đóng trong 24 giờ qua, cho trường hợp người dùng vào sau khi sự kiện đã phát.

## Kiểm chứng
**Backend** (chỉ chạy trên `secondhand_marketplace_test`):
- `AssistantNudgeTest`: 8/8 PASS. Các nội dung được kiểm:
  - Gợi ý từ trình duyệt.
  - Nghỉ 24 giờ sau khi đóng.
  - Công tắc tắt.
  - Broadcast chỉ sau commit: rollback thì không phát và không lưu.
  - `pending` và `mark` (người khác nhận 404).
  - `outbid`, `price_drop`, `low_stock`, `new_in_category`.
  - Giỏ bỏ quên.
  - Phí sắp đến hạn và gần ngưỡng.
- Nhóm liên quan (`Assistant|Auction|Product|PlatformFee|Commission|Profile|CartTest|UserActivity|AdminPhase11|Auth`): **319/319 PASS**.
- `pint --test`: PASS, sau khi sửa định dạng `CommissionService.php` và `routes/api.php`.

**Frontend:**
- Vitest: **692/692 PASS** (76 file).
- Spec mới `AssistantNudges.spec.js` có 6 test:
  - Bong bóng hiện câu gợi ý, đúng 2 câu trả lời nhanh và phát đúng sự kiện.
  - Một bong bóng mỗi trang, hai mỗi phiên, gợi ý realtime xếp hàng.
  - Đóng thì loại đó nghỉ 24 giờ (giả lập thời gian).
  - Hiện sau 20 giây ở trang sản phẩm, rời trang sớm thì không; công tắc tắt thì không xin, không hiện.
  - Bấm câu trả lời nhanh: mở chat và gọi `/advisor/chat` đúng câu hỏi.
  - Công tắc trong trang Tài khoản, kể cả khi lưu lỗi (trả lại trạng thái cũ).
- `Advisor.spec.js` thêm Pinia vì AdvisorChat giờ đọc tài khoản.
- oxlint 0 lỗi, eslint 0 lỗi (không `--fix`), `npm run build` PASS.
- Prettier chỉ chạy `--write` trên các file vốn sạch ở HEAD. `ProductsView` và `SellerProductEditor` sửa tay.

**DB dev** (`secondhand_marketplace`):
- Backup: `.runtime/nudges-backup.sql`.
- Hash: `.runtime/nudges-hash-{before,after,rollback,final}.txt` (`CHECKSUM TABLE`, 50 bảng).
- Sau migrate: thêm `assistant_nudges` (0 dòng). Chỉ `users` (cột mới) và `migrations` đổi hash.
- `migrate:rollback --step=1`: hash **trùng khớp trước khi migrate**. Sau đó migrate lại.
- 27 người dùng, tất cả mặc định bật gợi ý.

## Câu hỏi mở
1. Tồn kho giảm do đặt hàng (checkout) chưa kích hoạt `low_stock`. Hiện chỉ có khi người bán sửa tồn kho. Có cần nối vào luồng đặt hàng không?
2. Tỉ lệ bấm mới chỉ được ghi lại. Có cần màn hình thống kê cho admin không?
3. Chưa chạy toàn bộ bộ test backend (khoảng 42 phút), chỉ chạy các nhóm liên quan.
