# Kéo tin đăng vào Passi — kiểm chứng

## Hành vi
- Kéo ảnh hoặc thẻ của một tin đăng (thẻ sản phẩm, hero, banner, gợi ý, ảnh trên trang chi tiết) thả vào khung
  Passi, hoặc thả lên con robot khi khung đang đóng: khung mở ra và hiện ngay thẻ thông tin của tin đó.
- Thẻ tin: ảnh, tên, giá (giá gốc gạch và nhãn -% khi tin có giảm giá), tình trạng, trạng thái đấu giá nếu có,
  gian hàng · tỉnh, đánh giá, số còn lại, 160 ký tự đầu của mô tả. Nút **Xem tin** mở tin, nút
  **Giá này có hợp lý không?** gửi câu hỏi kèm tên, tình trạng và giá cho chatbot.
- Thả tin **không** gọi chatbot (không tốn lượt Gemini). Dữ liệu đọc từ `GET /api/v1/products/:slug` công khai sẵn có.
- Thả file ảnh từ máy: đính kèm như nút gửi ảnh (giữ kiểm tra JPG/PNG/WebP, tối đa 5 MB).
- Link ngoài sàn: báo "Passi chỉ đọc được tin đăng của Passdi hoặc ảnh từ máy bạn." Tin đã gỡ (404): "Tin này không
  còn trên sàn."
- Khi kéo qua khung: viền nét đứt và lớp "Thả vào đây · Passi sẽ hiện thông tin món đồ ngay".

## Cách làm (`components/advisor/AdvisorChat.vue`)
- `dragstart` trên `document` ghi nhớ slug khi lần kéo bắt đầu trong một link `/products/:slug` (hoặc ảnh trên trang
  chi tiết tin); kéo từ tab khác thì đọc `text/uri-list`, chỉ nhận link cùng origin.
- Lịch sử gửi cho chatbot có ngữ cảnh của tin đã thả (`context`), nên câu hỏi tiếp theo hiểu "món này".
  Backend yêu cầu `history.*.text` không rỗng: cả hai lượt đều có `context`.
- Chỉ thu hồi object URL `blob:`; ảnh của tin là URL thường.
- Backend không đổi.

## Kết quả
| Lệnh | Kết quả |
|---|---|
| `npx vitest run` | 71 file, **655/655 pass** (thêm 2 test trong `Advisor.spec.js`) |
| `npx oxlint .` / `npx eslint .` | sạch |
| `npm run build` | thành công |
| Chrome headless 1440 px sáng/tối | kéo ảnh thẻ sản phẩm thật trên trang chủ → lớp "Thả vào đây" hiện; thả → thẻ tin MacBook Air đúng giá, tình trạng, gian hàng, tồn kho, mô tả |

## Chưa kiểm
- Passi chỉ hiện khi đã đăng nhập; lần chụp gán user giả trong Pinia phía trình duyệt (không qua server), nên chưa bấm
  "Giá này có hợp lý không?" với chatbot thật.
- Kéo thả bằng chuột thật trên Edge/Firefox/Safari (headless dùng `DragEvent` + `DataTransfer` của Chrome).
- Điện thoại không có kéo thả: hành vi trên điện thoại không đổi.
