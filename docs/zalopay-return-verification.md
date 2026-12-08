# ZaloPay: tự quay về trang web sau khi thanh toán — kiểm chứng

Ngày: 2026-12-08 · Chỉ frontend; không đổi backend, DB, cấu hình.

## Hiện tượng
Thanh toán ZaloPay xong, trang ZaloPay không tự quay về Passdi.

## Nguyên nhân
- Backend gửi đúng `redirecturl` (`config('zalopay.redirect_url')` = `http://localhost:5173/payment/result`,
  kèm `?order=<id>`); callback trỏ đúng tunnel. Không lỗi cấu hình.
- Frontend mở ZaloPay **trong tab mới** (`redirectToGateway`), tab cũ chuyển sang `/payment/result` để chờ.
  Sandbox ZaloPay không phải lúc nào cũng chuyển hướng sau khi trả tiền (nhất là quét QR bằng app), nên tab
  ZaloPay nằm lại và người mua phải tự chuyển tab.
- Trang kết quả chỉ hỏi trạng thái 30 giây rồi dừng, chờ người mua quay lại tab mới hỏi tiếp.

## Đã sửa
- `api/payment.api.js`: giữ tay cầm của tab ZaloPay vừa mở (vẫn cắt `opener`); mỗi lần mở mới thì quên tab
  cũ. Thêm `gatewayTabOpen()` và `closeGatewayTab()` (trang tự mở tab bằng script thì được đóng nó).
- `views/PaymentResultView.vue`:
  - Khi tab ZaloPay còn mở: tiếp tục hỏi trạng thái sau 30 giây đầu, 5 giây một lần, tối đa 15 phút (bằng
    hạn đơn ZaloPay `expire_seconds` 900).
  - Có kết quả (PAID, FAILED, CANCELLED, REFUNDED hoặc cần đối soát): đóng tab ZaloPay và `window.focus()`,
    người mua về lại tab Passdi đang hiện kết quả. Nếu ZaloPay đã tự chuyển tab đó về trang kết quả thì tab
    đó cũng được đóng, chỉ còn một tab.
  - Dòng chờ: "Hoàn tất thanh toán ở thẻ ZaloPay. Có kết quả, thẻ đó sẽ tự đóng và bạn quay về đây."
- Trình duyệt chặn tab mới: như cũ, mở ZaloPay ngay trong tab này và `redirecturl` đưa về.
- Trạng thái vẫn chỉ lấy từ máy chủ (không tin tham số trên đường dẫn).

## Test (`PaymentPhase12.spec.js` +2)
- Tab ZaloPay còn mở: 2 phút vẫn hỏi (26–30 lần), không hiện "Kiểm tra lại"; máy chủ báo PAID thì hiện
  "Đã thanh toán", đóng tab đúng 1 lần, gọi `window.focus`.
- `redirectToGateway` + `closeGatewayTab`: cắt opener, đóng đúng tab đã mở, lần hai không đóng gì.
- Test cũ "redirectToGateway … falls back to this tab" từng làm lộ tay cầm tab giả sang test sau → sửa trong
  code (quên tab cũ khi mở mới), không sửa test cũ.

## Kết quả
| Bước | Kết quả |
| --- | --- |
| vitest | 71 file, 666/666 pass |
| oxlint / eslint (không --fix) / build | 0 / 0 / OK |

## Chưa kiểm
- Thanh toán sandbox thật (cần tài khoản/app ZaloPay sandbox): mở đơn ZaloPay, trả tiền ở tab ZaloPay, xem
  tab đó tự đóng và tab Passdi hiện "Đã thanh toán". Safari có thể không cho `focus()` chuyển tab.
