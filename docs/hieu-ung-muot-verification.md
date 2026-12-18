# Hiệu ứng mượt hơn, phiên đấu giá mẫu cho Passi

Ngày: 2026-12-19.

Yêu cầu: "thực hiện thêm 1 số hiệu ứng để mượt mà hơn" và "chat bot mất cái giới thiệu sắp có 1 số phiên đấu giá đang mở".

## Quyết định (đã hỏi)

| Câu hỏi | Chốt |
| --- | --- |
| Nhóm hiệu ứng | Cả 4: hiện dần khi cuộn, phản hồi thao tác, nội dung đổi mượt, số liệu đếm lên. Tất cả tắt khi máy đặt chế độ giảm chuyển động. |
| Passi không giới thiệu đấu giá | Không phải lỗi code: DB dev không còn phiên nào đang mở hay sắp mở (11 phiên đã kết thúc hoặc bị hủy, phiên cuối kết thúc 09/12). Chốt: tạo phiên mẫu, không sửa code. |

## Thay đổi

| Phần | Nội dung |
| --- | --- |
| Hiện dần khi cuộn | `src/directives/reveal.js` (`v-reveal`) gắn vào `ProductCard` và `AuctionCard`. Thẻ trượt lên 14 px và rõ dần; các thẻ vào màn hình cùng lúc hiện cách nhau 60 ms (tối đa 6 bậc). Lớp ẩn chỉ do JS gắn vào, nên thiếu IntersectionObserver hoặc chọn giảm chuyển động thì thẻ hiện ngay. Chạy xong, lớp và biến được gỡ. |
| Phản hồi thao tác | Số trên giỏ hàng (`CartLink`) nảy khi tăng; không nảy lúc tải lần đầu hay khi giảm. Tim yêu thích (`FavoriteButton`) nảy khi vừa lưu. Nút bấm vốn đã lún nhẹ khi nhấn (core.css), giữ nguyên. |
| Nội dung đổi mượt | `.motion-enter` (mờ dần và trượt lên) cho nội dung thay khung chờ ở trang sản phẩm, giỏ hàng, tài chính người bán và các ô số ở tổng quan người bán. Dòng trong giỏ và dòng thông báo trượt vào và ra bằng `TransitionGroup name="motion-list"`. Thông báo `.alert` có `role="alert"` hoặc `role="status"` trượt xuống khi hiện. |
| Số liệu đếm lên | `components/ui/AnimatedNumber.vue`: chạy từ số cũ (lần đầu từ 0) sang số mới trong 0,7 giây. Trình đọc màn hình chỉ nghe số cuối. `LteSmallBox` có thêm prop `format`; có prop này thì số đếm lên. Áp dụng cho ký quỹ và tiền sàn cần chuyển (tài chính người bán), 4 ô số ở tài chính admin, doanh thu và số đơn ở tổng quan người bán, các ô tổng ở tổng quan admin. |
| CSS | Mọi thứ nằm trong `@media (prefers-reduced-motion: no-preference)` ở `styles/motion.css`. `.motion-enter`, `.reveal-in` và `.alert` dùng `animation-fill-mode: backwards`, nên chạy xong không để lại transform và hộp thoại `position: fixed` bên trong không bị lệch. |
| Khác | Sửa chú thích lịch chạy `fees:enforce` trong `routes/console.php` cho đúng cách trừ phí vào ký quỹ. |

## Dữ liệu mẫu (DB dev, không commit)

- Trước khi chạy đã sao lưu DB dev vào `.runtime/auction-samples-backup.sql`. Script là `.runtime/auction-samples.php`, chạy trong một giao dịch và tạo phiên qua `AuctionService::create`.
- 6 sản phẩm mới (mỗi món 1 chiếc) của các gian hàng mẫu, mỗi món một phiên:
  - 3 phiên đang diễn ra: Nikon FM2, áo da Levi's, bộ Harry Potter (kết thúc 20–22/12).
  - 3 phiên mở hôm nay lúc 09:00, 14:00 và 20:00: máy pha cà phê DeLonghi, túi Charles & Keith, Polaroid SX-70. Lệnh `auctions:sync` tự mở các phiên này.
- Sau khi tạo, `spotlight` trả về phiên đang diễn ra "Bộ Harry Potter 7 tập bản in đầu" (3 phiên đang mở).

## Kiểm thử

| Bước | Kết quả |
| --- | --- |
| Vitest | 720/720 PASS (79 file). Có thêm `Motion.spec.js` với 7 test: số đếm lên, giảm chuyển động, `LteSmallBox`, `v-reveal`, nảy số giỏ hàng, CSS nằm sau no-preference. Lần chạy đầu `Layout.spec` lỗi 1 test do quá thời gian (9 giây); chạy riêng đạt 7/7, chạy lại cả bộ đạt hết. |
| oxlint, eslint (không --fix), build | PASS |
| pint `routes/console.php` | PASS (chỉ sửa chú thích, backend không đổi logic) |

## Còn mở

- Chưa xem trực tiếp trên trình duyệt; mới kiểm bằng test và build.
- Lời chào của Passi chỉ hiện một lần mỗi phiên trình duyệt: muốn thấy lại câu giới thiệu đấu giá thì mở tab mới hoặc tab ẩn danh.
