# Trang Hỏi Passi, × trên Passi, kéo bong bóng chat — kiểm chứng

Ngày: 2026-12-08 · Phạm vi: chỉ frontend (không đổi API, backend, DB).

## Yêu cầu
1. Bong bóng chat với người dùng (QH, KV…) kéo được như Passi.
2. Passi (chat AI) có nút × để ẩn.
3. Thêm trang chatbot riêng, đặt ở chỗ trống trên thanh menu đầu trang.

## Đã làm
- **Cuộc trò chuyện dùng chung** — `composables/usePassi.js` giữ lượt hỏi/đáp, ảnh đính kèm, gửi câu hỏi,
  thả tin đăng, đếm trả lời chưa đọc. `DefaultLayout` cung cấp một bản cho cả trang (`providePassi`), đổi
  tài khoản thì xóa. Khi dùng riêng lẻ (test) component tự tạo bản của mình.
- **`AdvisorConversation.vue`** — danh sách tin (mốc giờ, nhóm tin, Đã gửi/Đã xem, nguồn, thẻ tin đăng) và ô
  nhập, tách ra từ `AdvisorChat.vue`, giữ nguyên các `data-advisor-*`.
- **Trang `/passi`** (`views/PassiView.vue`, cần đăng nhập vì API advisor cần đăng nhập):
  - Desktop: cột trái giới thiệu Passi (3 việc Passi làm, nút "Cuộc trò chuyện mới", ghi chú giá tham khảo),
    cột phải khung chat cao gần hết màn hình.
  - Điện thoại/tablet: hàng tiêu đề ngắn + nút làm mới, khung chat chiếm phần còn lại, không đè thanh tab.
  - Robot nổi ẩn trên trang này; câu hỏi ở trang hiện lại khi mở robot ở trang khác (cùng một cuộc trò chuyện).
  - Nếu robot đã bị ẩn bằng ×, trang có nút "Hiện lại ở góc màn hình".
- **Lối vào**: link "Hỏi Passi" (icon robot, màu thương hiệu) trong khay Trang chủ / Đấu giá / Video ở đầu
  trang chủ; thêm vào menu ☰; nút mở rộng trong đầu khung chat nổi. 992–1199px: thu padding khay để vừa.
- **× trên Passi**: góc trên trái robot (hiện khi rê chuột/focus, luôn hiện trên màn hình cảm ứng), ẩn khi khung
  chat đang mở hoặc đang kéo. Bấm: ẩn Passi trong lần truy cập, có "Hiện lại" như thả vào thùng ×.
- **Kéo bong bóng chat** (`ChatDrawer.vue`): kéo bất kỳ bong bóng nào, cả chồng đi theo; thả ra thì xếp dọc ở
  cạnh gần hơn, đúng độ cao đã thả, nhớ trong localStorage `chat-heads-spot`. Cú click kết thúc kéo không mở
  hội thoại. Cửa sổ chat mở bên cạnh khi bong bóng ở cạnh trái. Phím Home trên bong bóng đưa về hàng cũ cạnh
  Passi. Trên điện thoại không đè thanh tab.
- Icon mới: `expand`, `bot`. Tiêu đề trang: "Hỏi Passi".

## Test
- `Advisor.spec.js` +2: × trên robot ẩn/hiện lại và link sang `/passi`; trang và robot dùng chung cuộc trò
  chuyện, trả lời đọc ở trang không tính chưa đọc, "Cuộc trò chuyện mới" xóa, nút hiện lại robot.
- `Messaging.spec.js` +1: kéo chồng bong bóng (ngưỡng 6px, vị trí khi kéo, dính cạnh trái, lưu chỗ, click
  sau kéo không mở, cửa sổ `is-left`, kéo quá mép phải dừng ở mép, Home về chỗ cũ).
- `Layout.spec.js`: khay đầu trang có thêm "Hỏi Passi" → `/passi`.
- `UiCore.spec.js` (có sẵn): route `passi` có tên trang.

## Kết quả
| Bước | Kết quả |
| --- | --- |
| vitest | 71 file, 663/663 pass |
| oxlint | 0 lỗi |
| eslint (không --fix) | 0 lỗi |
| build | OK |

Chụp Chrome headless (dữ liệu hội thoại mẫu, người dùng giả):
- Trang chủ 1440px và 1024px: khay có "Hỏi Passi", không chèn logo hay icon.
- `/passi` 1440px sáng, 390px sáng và tối.
- `/products` 1440px: kéo 2 bong bóng sang trái → xếp dọc ở mép trái, cửa sổ mở bên cạnh; × hiện trên Passi
  khi rê chuột.
- 390px: kéo bằng cảm ứng, bong bóng dính mép trái, × luôn hiện.

## Chưa kiểm
- Gọi chatbot thật (Gemini) từ trang mới — người dùng giả nhận 401.
- Kéo trên Safari/Firefox thật.
