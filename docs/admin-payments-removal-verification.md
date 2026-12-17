# Bỏ trang "Đối soát thanh toán", chuyển việc đối soát vào Đơn hàng: kiểm chứng

Ngày: 2026-12-17. Phương án người dùng chọn: "Chuyển vào Đơn hàng".

## Vì sao không xóa hẳn
Trang cũ là nơi duy nhất admin xử lý tiền ZaloPay về sau khi đơn đã hủy hoặc bị thừa. Khoản chưa đối soát chặn xử lý đơn và yêu cầu trả hàng (409 "Payment requires reconciliation"). Vì vậy chức năng giữ nguyên, chỉ đổi chỗ đặt.

## Thay đổi
**Frontend:**
- Xóa `views/AdminPaymentsView.vue`. Bỏ mục "Đối soát thanh toán" ở menu quản trị (`AdminShell`) và mục "Đối soát" ở menu chuyển chế độ (`ModeSwitcher`).
- Route `/admin/payments` (tên `admin-payments`, giữ để link cũ không gãy) chuyển sang `/admin/orders?reconciliation=open`.
- Component mới `components/admin/PaymentReconciliation.vue` chứa phần chi tiết khoản tiền và hộp "Xử lý đối soát", chuyển nguyên từ trang cũ:
  - Hai bước xác nhận khi ghi "đã hoàn tiền".
  - Gửi `expected_status`; 409 báo tải lại.
  - Ghi chú bắt buộc.
- `AdminOrdersView`:
  - Bộ lọc mới "Đối soát thanh toán": Tất cả / Cần đối soát / Đã đối soát. Đọc từ `?reconciliation=open|resolved|1`.
  - Chi tiết đơn có mục "Đối soát thanh toán" khi đơn có khoản cần đối soát, kèm cảnh báo đơn đang bị chặn.
  - Xử lý xong thì cập nhật chi tiết và tải lại danh sách.
- Thông báo: cho phép link `/admin/orders?order={id}`. Link cũ `/admin/payments?reconciliation=1` vẫn hợp lệ nhờ route chuyển hướng.
- Kịch bản e2e (`journeys.mjs`, `theme.mjs`) trỏ sang trang Đơn hàng.

**Backend** (không có migration; API đối soát giữ nguyên):
- `GET /admin/orders` thêm `reconciliation=open|resolved`: đơn có khoản ZaloPay cần đối soát chưa hoặc đã xử lý.
- `GET /admin/payments` thêm `order={id}`: hàng đợi đối soát của đúng một đơn.
- Chi tiết đơn của admin **vẫn không trả và không truy vấn** danh sách lần thanh toán. Hai test cũ khẳng định điều này vẫn qua. Trang chi tiết hỏi hàng đợi đối soát, nơi chỉ có các khoản từng bị đánh dấu.
- Thông báo `ADMIN_PAYMENT_RECONCILE` trỏ thẳng tới `/admin/orders?order={order_id}`.

## Kiểm chứng
**Backend** (chỉ chạy trên `secondhand_marketplace_test`):
- Nhóm `ZaloPay|AdminPhase11|AdminActionCenter|AdminNotification|AdminOrder|Notification|Return|ShopOrder`: **120/120 PASS**.
- `ZaloPayTest` kiểm thêm các điểm sau:
  - Bộ lọc open/resolved, và `all` trả 422.
  - `payments?order=` đúng đơn; `order=0` trả 422.
  - Link thông báo mới.
  - Sau khi đối soát, đơn rời bộ lọc "open".
- `pint --test`: PASS.

**Frontend:**
- Vitest: **696/696 PASS** (77 file).
- Spec mới `AdminOrderReconciliation.spec.js` có 4 test:
  - Link cũ chuyển hướng, bộ lọc gọi API đúng.
  - Đối soát hai bước trong chi tiết đơn, sau đó tải lại danh sách.
  - Lỗi 409 giữ hộp thoại mở và báo tải lại.
  - Đơn không có khoản cần đối soát thì không hiện mục.
- Cập nhật `AdminUI.spec` (menu còn 13 mục, không còn `/admin/payments`), `Layout.spec`, `Notifications.spec` và `AdminPhase11.spec` (mock hàng đợi rỗng).
- oxlint 0, eslint 0 (không `--fix`), build PASS.
- `AdminOrdersView`, `ModeSwitcher` và `Layout.spec` vốn chưa theo prettier ở HEAD nên sửa tay. File mới chạy prettier.

## Câu hỏi mở
- Danh sách đơn không có nhãn riêng cho từng đơn cần đối soát: muốn biết phải dùng bộ lọc. Thêm nhãn thì danh sách phải truy vấn bảng thanh toán, điều các test hiện tại đang tránh.
