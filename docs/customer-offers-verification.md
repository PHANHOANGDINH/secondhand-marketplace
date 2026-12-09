# Ưu đãi khách hàng và trang Mã giảm giá dạng tổng quan — kiểm chứng

Ngày: 08/12/2026

## Yêu cầu
"Nhiệm vụ nhận voucher" đổi thành "Ưu đãi khách hàng", và thiết kế lại dashboard. Người dùng đã chọn:
- Dashboard là trang Mã giảm giá của người bán (`/seller/vouchers`) và quản trị (`/admin/vouchers`).
- Đổi chữ ở cả phía người mua.

## Trước đây
- Trang Mã giảm giá có bảng mã; khung "Nhiệm vụ tặng voucher" nằm cuối trang, form tạo mở ngay trong khung.
- Không có số liệu tổng nào; danh sách mã chia trang nên không tự cộng được ở giao diện.

## Đã đổi
Giao diện (`VouchersView.vue`, `VoucherMissionsPanel.vue`):
- Tiêu đề "Mã giảm giá & ưu đãi". 4 thẻ số liệu: Mã đang áp dụng (trên tổng số mã), Lượt dùng mã,
  Ưu đãi đang chạy (trên tổng số ưu đãi), Voucher đã tặng.
- 2 tab "Mã giảm giá" và "Ưu đãi khách hàng" có số đếm (role tablist/tab/tabpanel). Tab được giữ trên
  địa chỉ (`?tab=offers`); nút ở đầu trang đổi theo tab ("+ Tạo mã" / "+ Tạo ưu đãi").
- Tab ưu đãi: dải 3 bước "Khách hoàn tất đơn → Hết hạn trả hàng → Nhận voucher riêng"; mỗi ưu đãi là một
  thẻ: "Khách mua từ X → Tặng voucher Y", hạn dùng, thời gian áp dụng, "Đã tặng n / tối đa" có thanh tiến độ
  (khi có giới hạn), nút Tạm dừng / Bật lại; quản trị thấy tên gian hàng hoặc "Toàn sàn", ưu đãi của gian
  hàng chỉ xem. Ưu đãi tạm dừng có nền xám.
- Chưa có ưu đãi: khung trống có giải thích và nút "Tạo ưu đãi đầu tiên".
- Form tạo ưu đãi chuyển vào hộp thoại (AccessibleDialog), cùng các trường và cùng dữ liệu gửi đi như cũ.
- Điện thoại: thẻ số liệu 2 cột, ẩn biểu tượng; tab bỏ biểu tượng để vừa 390px; thẻ ưu đãi 1 cột.
- AppIcon thêm `gift`, `arrow-right`.

Đổi chữ (API/DB giữ `MISSION`, `voucher-missions`):
- Kho voucher: nhãn "Ưu đãi khách hàng" (trước "Thưởng nhiệm vụ"), hai câu mô tả.
- Chọn voucher khi thanh toán: "Quà ưu đãi" (trước "Quà nhiệm vụ").
- Thông báo khi được tặng: `Ưu đãi khách hàng "<tên>": bạn nhận voucher giảm …` (trước "Hoàn thành nhiệm vụ").
- Không còn chữ "nhiệm vụ" nào người dùng nhìn thấy (grep `frontend/src`, chuỗi trong backend chỉ còn ở comment).

Backend (chỉ đọc, không migration):
- `GET seller/vouchers`, `GET admin/vouchers` trả thêm `summary: {total, active, used}` cho mọi trang, tính
  trước khi lọc trạng thái (admin vẫn theo phạm vi đang lọc). Một câu truy vấn gộp; "active" khớp state
  ACTIVE của VoucherResource (đang bật, đã bắt đầu, chưa hết hạn, còn lượt).
- Test "số câu truy vấn không đổi theo số mã" vẫn pass.

## Test
- `VoucherTest`: summary của người bán qua `per_page=1` (4 mã: 2 đang áp dụng, 1 hết lượt, 1 chưa bắt đầu,
  5 lượt dùng); summary của quản trị theo phạm vi.
- `VoucherWalletMissionTest`: câu thông báo mới.
- `Vouchers.spec.js` +1: thẻ số liệu (1.350 lượt, 25 voucher đã tặng…), tab mặc định, đổi tab ghi `?tab=offers`,
  ẩn/hiện panel, thanh tiến độ chỉ khi có giới hạn, không còn chữ "nhiệm vụ", mở hộp thoại tạo ưu đãi.
- `VoucherWallet.spec.js`: tạo ưu đãi qua hộp thoại (khung trống → hộp thoại → gửi đúng dữ liệu → đóng);
  nhãn mới ở Kho voucher và lúc chọn voucher.

## Kết quả
| Bước | Kết quả |
| --- | --- |
| VoucherTest + VoucherWalletMissionTest + AdvisorTest | 30/30 pass |
| `php artisan test` toàn bộ, chạy một mình | 633/638; 5 lỗi bộ nhớ xử lý ảnh quen thuộc (ShopLogoTest ×4, StockOnlyUpdateTest ×1), chạy riêng thì pass |
| pint | pass |
| vitest | 71 file, 668/668 pass |
| oxlint / eslint (không --fix) / build | 0 / 0 / OK |
| Ảnh chụp 1280px và 390px, hai tab, dữ liệu mẫu | không tràn ngang (scrollWidth 390), tab vừa khung |

## Chưa kiểm
- Bảng mã ở 1280px vẫn cuộn ngang (cột Thao tác) như trước; chưa đổi bảng.
- Chưa xem với dữ liệu thật của một gian hàng (ảnh chụp dùng dữ liệu chèn vào trang).
