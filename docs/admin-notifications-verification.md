# Bỏ trang "Việc cần xử lý", thông báo việc mới cho quản trị viên: kiểm chứng

Ngày 2026-11-30. Yêu cầu chủ dự án: trang "Việc cần xử lý" chỉ hiện các con số, không hữu ích; bỏ trang, và phần
thông báo phải báo cho quản trị viên khi có việc mới cần xử lý.

## Trước khi sửa
- Quản trị viên **không nhận thông báo nào**: mọi thông báo chỉ gửi cho người mua và người bán.
- Thông báo của các tính năng mới mở sai trang: `safeNotificationTarget` chỉ cho phép vài đường dẫn cũ, nên thông báo
  trả giá (`/my-offers`, `/seller/offers`), tài chính (`/seller/finance`), voucher (`/my-vouchers`), kết quả kháng nghị
  (`/seller/shop`) và "phiên đấu giá đã kết thúc" của người bán (`/seller/auctions/{id}`) đều rơi về `/notifications`.
- Nhãn hành động mặc định là "Xem phiên" nên các thông báo mới (trả giá, tài chính, voucher…) hiện "Xem phiên →".

## Thông báo mới cho quản trị viên (`AdminNotificationService`)
Gửi cho **mọi quản trị viên đang hoạt động** (không gửi cho quản trị viên bị khóa, người mua, người bán).
| Loại | Khi nào | Mở trang |
| --- | --- | --- |
| `ADMIN_REPORT` | Có báo cáo vi phạm mới | `/admin/reports?report={id}` (mở sẵn báo cáo) |
| `ADMIN_PRODUCT_REVIEW` | Người bán xin mở lại tin bị gỡ; tin tự ẩn vì nhiều báo cáo | `/admin/products?inspect={id}` |
| `ADMIN_SHOP_APPEAL` | Gian hàng bị khóa gửi kháng nghị | `/admin/shop-appeals` |
| `ADMIN_RETURN_DISPUTE` | Người mua khiếu nại yêu cầu trả hàng | `/admin/returns` |
| `ADMIN_PAYMENT_RECONCILE` | Tiền ZaloPay về sau khi đơn đã hủy, cần đối soát | `/admin/payments?reconciliation=1` |

- Ghi trong cùng transaction với việc gốc (lỗi thì không còn thông báo), broadcast sau commit (`ShouldDispatchAfterCommit`).
- Chống trùng bằng `dedup_key` theo quản trị viên + sự kiện (callback ZaloPay gửi lại không tạo thêm).
- Không thêm thông báo cho "đấu giá quá hạn chưa kết thúc" (dấu hiệu tiến trình định kỳ dừng, không phải việc của quản trị viên).

## Giao diện
- Xóa `AdminActionCenterView.vue` và test của nó; bỏ mục menu, `/admin` chuyển về `/admin/dashboard` (Tổng quan);
  nút chuyển khu vực "Quản trị" mở Tổng quan.
- `safeNotificationTarget` viết lại thành danh sách mẫu, thêm các trang trên; vẫn chặn liên kết ngoài, `javascript:`,
  tham số lạ (`?report=12&next=…`), id 0.
- Nhãn hành động theo từng loại: "Xử lý báo cáo", "Xem xét tin đăng", "Xét kháng nghị", "Xử lý khiếu nại", "Đối soát ngay",
  "Xem thỏa thuận giá", "Xem tài chính", "Xem mã giảm giá", "Xem gian hàng"…

## Kiểm chứng
| Lệnh | Kết quả |
| --- | --- |
| `AdminNotificationTest` (mới) | 4/4: báo cáo mới tới đúng 2 quản trị viên đang hoạt động, một lần, đúng đường dẫn, hiện qua API; tin tự ẩn; xin mở lại tin; kháng nghị (gửi lần 2 bị 409, không thêm thông báo); việc bị từ chối không để lại thông báo |
| `ReturnTest`, `ZaloPayTest` (thêm khẳng định) | khiếu nại trả hàng và đối soát ZaloPay báo đúng một lần |
| Toàn bộ backend | 620/623 (7.590 assertion). 3 lỗi không liên quan, chạy riêng đạt 24/24: `ShopLogoTest` (giới hạn bộ nhớ ảnh, có từ trước) và 2 test `AuctionConcurrencyTest` dùng tiến trình song song ("Workers did not reach barrier" khi máy chậm) |
| `pint --test` (file sửa) | đạt |
| `vitest run` | 627/627 (bỏ 19 test của trang cũ; thêm test đường dẫn thông báo, nhãn, chuyển hướng `/admin`) |
| `oxlint`, `eslint` (không --fix), `npm run build` | đạt |
| `prettier --check` | file sửa đạt; 4 file chỉ đổi chú thích vốn chưa đúng định dạng từ trước, không định dạng lại |

## Còn lại
- API `GET /admin/action-center` và `AdminActionCenterService` vẫn giữ (service còn dùng cho lọc người dùng bị báo cáo
  và thanh toán cần đối soát); giao diện không gọi API này nữa.
- Thông báo chỉ áp dụng cho việc phát sinh từ nay; việc đang chờ từ trước không được gửi bù.
