# Tin nhắn thành bong bóng chat — kiểm chứng

Sửa giao diện: `frontend/src/components/chat/ChatDrawer.vue`, thêm icon `minus` vào `AppIcon.vue`.
`useMessaging.js` (tải, gửi, đánh dấu đã đọc, realtime, polling) và backend không đổi.

## Hành vi
- **Cửa sổ nổi**: "Tin nhắn" mở thành cửa sổ nhỏ ở góc phải (bên trái Passi, phía trên hàng bong bóng), không che
  trang: trang phía sau vẫn cuộn và bấm được (`aria-modal="false"`, không khóa cuộn). Một cột: danh sách hội thoại
  → bấm vào → cuộc trò chuyện, nút ← về danh sách. Điện thoại: toàn màn hình như trước.
- Thanh trên cùng: ← · chữ cái đầu tên · tên người kia · **–** thu nhỏ · **×** đóng. Dưới đó ghim tin đăng của hội
  thoại (tên · giá, bấm mở tin).
- **Bong bóng**: mỗi hội thoại đã mở thành một bong bóng tròn (chữ cái đầu tên, ví dụ "KV"), xếp hàng ngang bên
  trái Passi, tối đa 4, mới nhất sát Passi. Chấm đỏ đếm tin chưa đọc (ẩn với hội thoại đang mở).
  - Bấm bong bóng: mở hội thoại; bấm lần nữa: thu nhỏ.
  - × trên bong bóng (hiện khi rê chuột/focus, luôn hiện trên màn hình cảm ứng): bỏ bong bóng, đóng hội thoại đó.
  - **–** hay Esc: thu nhỏ, giữ bong bóng. **×** của cửa sổ: đóng và bỏ bong bóng của hội thoại đang mở.
  - Chuyển trang: cửa sổ thu lại (như trước), bong bóng vẫn còn để mở lại.
  - Bong bóng giữ trong lần truy cập, theo từng tài khoản (`sessionStorage` `chat-heads:<id người dùng>`).
- **Tin nhắn kiểu Zalo**: nền xám nhạt; tin của mình bên phải nền hồng nhạt, của người kia bên trái nền trắng có
  chữ cái đầu tên ở tin cuối nhóm; tin liền nhau gom nhóm, giờ ở tin cuối nhóm; mốc giờ ("15:41 Hôm nay") khi bắt
  đầu và khi cách hơn 10 phút. Danh sách hội thoại có ảnh đại diện chữ cái, giờ bên phải, tin chưa đọc in đậm.
- Ô soạn tin một dòng bo tròn, tự cao theo nội dung; nút đính kèm và Gửi cùng hàng.

## Kết quả
| Lệnh | Kết quả |
|---|---|
| `npx vitest run` | 71 file, **660/660 pass** (`Messaging.spec.js`: thêm test bong bóng; cập nhật `aria-modal` và nút ←) |
| `npx oxlint .` / `npx eslint .` | sạch |
| `npm run build` | thành công |
| Chrome 1440 px sáng | cửa sổ danh sách, cuộc trò chuyện nhóm tin + mốc giờ, 2 bong bóng KV/QH có chấm đỏ cạnh Passi, không đè lời chào của Passi |
| Chrome 390 px tối | bong bóng trên thanh tab cạnh Passi; cuộc trò chuyện toàn màn hình |

## Chưa kiểm
- Ảnh chụp dùng user giả và hội thoại mẫu đưa thẳng vào trạng thái trình duyệt; API tin nhắn thật (401 với user giả)
  chưa chạy qua giao diện mới. Hai tài khoản thật nhắn qua lại vẫn cần thử.
