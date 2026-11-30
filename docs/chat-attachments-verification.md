# Nhắn tin kèm ảnh và video — kiểm chứng

## Phạm vi (mục 2)
Tin nhắn có thể kèm **tối đa 5 ảnh** (JPG/PNG/WebP, ≤ 5 MB mỗi ảnh) **hoặc 1 video** (MP4/WebM, ≤ 50 MB); có thể chỉ gửi tệp,
không cần chữ. Tệp lưu **riêng tư** (disk `local`), chỉ hai người trong hội thoại xem được.

## Backend
- Migration `2026_11_29_400000_create_message_attachments_table` (`message_id` xóa theo tin nhắn, `kind` IMAGE/VIDEO, CHECK).
- `SendMessageRequest`: `body` bắt buộc khi không có tệp; `attachments` ≤ 5, kiểu MIME; ảnh > 5 MB báo lỗi theo từng tệp.
- `MessagingService::send`: kiểm tra MIME thật, lưu tệp trước, rồi tạo tin nhắn + tệp trong khóa hội thoại sẵn có;
  quá 1 video hoặc video kèm ảnh → 422; lỗi ở bất kỳ bước nào → xóa tệp đã lưu.
- `GET /conversations/{id}/attachments/{file}`: `Gate view` hội thoại, tệp phải thuộc hội thoại đó (khác → 404), trả `private` cache.
- `MessageResource` thêm `attachments` (id, kind, mime, size, url); danh sách tin nhắn eager-load; payload realtime cũng có.

## Frontend
- Khung chat: nút đính kèm (ảnh/video), danh sách tệp đã chọn có nút bỏ, kiểm tra trước số lượng/dung lượng; nút Gửi bật khi có
  chữ hoặc tệp. Tin nhắn hiển thị ảnh thu nhỏ (mở tab mới) và video có điều khiển.
- `sendMessage(id, body, files)`: không có tệp → JSON như cũ; có tệp → multipart (`attachments[]`).

## Migration DB dev
| Bước | Kết quả |
|---|---|
| Sao lưu | `.runtime/chat-attachments-backup.sql` ("Dump completed") |
| Snapshot | `.runtime/chat-attachments-snapshot-{before,after}.json`: 43/43 bảng cũ không đổi; `migrations` 44 → 45; thêm `message_attachments` |
| Rollback | Trên `secondhand_marketplace_test`: `down()` xóa bảng, migrate lại thành công |

## Kiểm chứng
| Lệnh | Kết quả |
|---|---|
| `MessageAttachmentTest` + `MessagingTest` + `MessagingRealtimeTest` | 19/19 (payload realtime thêm khóa `attachments` — cập nhật test cũ) |
| `pint --test` | đạt |
| `vitest` Messaging + ChatAttachmentsApi | 18/18 |

## Giới hạn
- Video không được nén/chuyển mã; không có ảnh xem trước cho video.
- Chưa có báo cáo tệp vi phạm riêng trong chat.
