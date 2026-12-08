# Passi kiểu Zalo — kiểm chứng

Một file: `frontend/src/components/advisor/AdvisorChat.vue`. Backend không đổi.

## Robot nổi (chat head)
- Robot là bong bóng tròn 64 px (viền sáng, đổ bóng).
- Kéo đi đâu cũng được; thả ra thì tự trượt về mép trái hoặc phải gần nhất, giữ độ cao. Đóng khung chat cũng
  đưa robot về mép.
- Đang kéo: nút × hiện ở giữa đáy màn hình (trên thanh tab ở điện thoại). Kéo lại gần thì robot hút vào ×, ×
  chuyển đỏ. Thả vào đó: ẩn Passi trong lần truy cập này (`sessionStorage`), hiện thông báo **Đã ẩn Passi… ·
  Hiện lại** trong 8 giây. Vị trí cũ được giữ cho lần hiện lại.
- Trả lời đến khi khung chat đang đóng: chấm đỏ đếm số trả lời trên robot; nhãn đọc màn hình "Hỏi Passi, N trả
  lời mới". Mở khung là xóa số.
- Tọa độ làm tròn pixel nguyên.

## Tin nhắn
- Nền khung chat xám nhạt. Tin của bạn bên phải, nền hồng nhạt chủ đạo; tin của Passi bên trái, nền trắng, viền mảnh.
- Tin liền nhau cùng một bên được gom nhóm: góc phía người nói bo nhỏ lại, mặt Passi và giờ gửi chỉ ở tin cuối nhóm.
- Mốc giờ ở giữa ("09:41 Hôm nay") khi mở cuộc trò chuyện và khi cách nhau hơn 10 phút.
- Dưới câu hỏi mới nhất: **Đã gửi** khi Passi chưa trả lời, **Đã xem** khi đã trả lời.
- Đang tìm: bong bóng ba chấm nhảy kèm "Passi đang tìm trong dữ liệu của sàn…".
- Giảm chuyển động: không trượt, không nhảy chấm, không hiệu ứng ×.

## Kết quả
| Lệnh | Kết quả |
|---|---|
| `npx vitest run` | 71 file, **659/659 pass** (`Advisor.spec.js`: test kéo viết lại; thêm test thả vào × và test mốc giờ / Đã gửi / Đã xem / chấm đỏ) |
| `npx oxlint .` / `npx eslint .` | sạch |
| `npm run build` | thành công |
| Chrome 1440 px sáng/tối | khung chat có mốc giờ, nhóm tin, Đã gửi → Đã xem, ba chấm; robot tròn có chấm đỏ "2"; kéo tới × → × đỏ, thả → ẩn và thông báo Hiện lại |

## Chưa kiểm
- Lần chụp gán user giả và đưa tin mẫu thẳng vào trạng thái component (không gọi chatbot thật).
- Kéo thật trên Safari iOS / Firefox.
