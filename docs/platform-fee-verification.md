# Phí sàn 3% thanh toán qua mã QR, hạn ngày 10, khóa gian hàng khi nợ: kiểm chứng

Ngày 2026-12-01. Yêu cầu: thêm mã QR của chủ sàn để người bán trả phí sàn 3% của mọi đơn thành công (COD, ZaloPay…),
có tổng phí cần trả; không trả đủ thì gian hàng bị khóa.

## Quyết định của chủ dự án
| Câu hỏi | Chọn |
|---|---|
| Mã QR | Dùng **ảnh QR có sẵn** của chủ sàn (người bán tự nhập số tiền và nội dung khi chuyển) |
| Đơn ZaloPay | **Cũng trả qua QR**: sàn chuyển đủ 100% doanh thu ZaloPay cho shop, shop tự nộp 3% của mọi đơn |
| Xác nhận | **Shop báo, admin duyệt**: shop bấm "Tôi đã chuyển khoản", admin đối chiếu rồi xác nhận/từ chối |
| Khóa gian hàng | **Hạn ngày 10 hàng tháng**: phí của các đơn tính trong tháng phải nộp đủ trước hết ngày 10 tháng sau; nhắc từ ngày 7 |

## Cách hoạt động
- **Hai khoản tách riêng** (`CommissionService::position`), tính từ sổ cái có sẵn, **không sửa dữ liệu cũ**:
  - `fee` (shop nợ sàn) = Σ phí của mọi đơn đã tính − Σ khoản shop đã nộp (PAYMENT dương).
  - `payout` (sàn nợ shop) = Σ (amount + commission) của đơn = doanh thu ZaloPay + phần sàn bù mã, − Σ khoản sàn đã chuyển.
  - `amount` mỗi dòng vẫn là chênh lệch ròng như trước, nên `balance = payout − fee` khớp với số cũ.
  - Ghi nhận thanh toán: TO_SHOP không vượt `payout`, FROM_SHOP không vượt `fee` (trước đây cả hai so với số dư ròng).
- **Hạn nộp** (`PlatformFeeService`, giờ Việt Nam; `PLATFORM_FEE_DUE_DAY=10`, `PLATFORM_FEE_REMIND_DAY=7`):
  - Phí của đơn tính trong tháng M hạn hết ngày 10 tháng M+1. Tiền nộp trừ vào phí cũ nhất trước.
  - "Quá hạn" = phí của các đơn tính trước đầu tháng đã qua hạn − tổng đã nộp.
- **`fees:enforce`** (scheduler mỗi giờ):
  - Từ ngày 7 đến 10: nhắc (thông báo `FEE_DUE`, mỗi tháng một lần) cho shop còn nợ phí tháng trước.
  - Shop ACTIVE còn phí quá hạn bị chuyển sang SUSPENDED, ghi `shops.fee_locked_at` và lý do "Tạm khóa tự động… còn X ₫".
  - Kèm theo: audit `shop.fee_locked` (actor null = hệ thống), thông báo `FEE_LOCKED`, hủy phiên đấu giá của shop như khi admin khóa.
- **Mở khóa**: khi một khoản FROM_SHOP được ghi nhận và phần quá hạn về 0, shop đang khóa vì phí sẽ tự ACTIVE lại.
  - Ghi audit `shop.fee_unlocked` và gửi thông báo `FEE_UNLOCKED`.
  - Shop bị admin khóa vì lý do khác (`fee_locked_at` null) **không** tự mở.
  - Mọi quyết định của admin trên gian hàng (moderate) đều xóa `fee_locked_at`.
- **Báo chuyển khoản** (`fee_payment_claims`):
  - Shop gửi số tiền (≤ phí còn nợ), mã giao dịch, ghi chú và ảnh biên lai tùy chọn (JPG/PNG/WebP ≤ 5 MB, đĩa private).
  - Mỗi shop chỉ có một báo cáo chờ duyệt; được ràng buộc bằng unique `pending_shop_id`.
  - Admin nhận thông báo `ADMIN_FEE_CLAIM` (→ `/admin/finance?claims=1`).
  - **Xác nhận** (`expected_status`=PENDING, 409 nếu đã xử lý) ghi dòng PAYMENT qua `recordPayment` (audit, thông báo, mở khóa).
  - **Từ chối** bắt buộc có lý do; người bán nhận `FEE_CLAIM_REJECTED`.
  - Thứ tự khóa: shop → claim, giống ghi nhận thanh toán.
- **Mã QR**: file ảnh trên đĩa private `storage/app/private/platform/fee-qr.png` (`PLATFORM_FEE_QR_PATH`), bị gitignore và
  không commit. Ảnh chỉ trả cho người có gian hàng qua `GET /seller/finance/fee-qr`.
  - Chưa có file: trang ghi "Sàn chưa cài mã QR".
  - Nội dung chuyển khoản gợi ý: `PASSDI PHI <mã gian hàng>`.

## Giao diện
- **Người bán** (`/seller/finance`):
  - Thẻ "Phí sàn cần nộp" (kèm "Cần nộp X trước hết ngày 10/MM") và thẻ "Sàn cần chuyển cho bạn".
  - Cảnh báo đỏ khi quá hạn hoặc gian hàng đang khóa.
  - Khung "Thanh toán phí sàn": ảnh QR, số tiền và nội dung chuyển khoản (có nút sao chép), form "Tôi đã chuyển khoản".
  - Danh sách các lần báo (Chờ sàn xác nhận / Đã xác nhận / Bị từ chối + lý do).
- **Admin** (`/admin/finance`):
  - Mục "Người bán báo đã chuyển phí sàn": nút "Đã nhận tiền" hoặc "Từ chối" (có lý do), xem biên lai.
  - "Công nợ với gian hàng" tách "Nợ phí sàn" và "Sàn cần chuyển", có nhãn "Khóa vì nợ phí".
  - Form ghi nhận có chọn chiều "Gian hàng nộp phí sàn" / "Sàn chuyển tiền cho gian hàng".

## Migration DB dev
- `2026_12_01_100000_create_fee_payment_claims_table`: bảng mới, thêm cột `shops.fee_locked_at`. `down()` xóa cả hai.
- Sao lưu trước khi migrate: `.runtime/fees/dev-before.sql` (mysqldump MySQL 26.7, "Dump completed", 634 KB).
  Có một cảnh báo quyền về bảng hệ thống masking policy; không ảnh hưởng dữ liệu.
- So snapshot trước/sau (`.runtime/fees/snapshot-*.json`):
  - Bảng mới `fee_payment_claims` (0 dòng); `migrations` thêm 1 dòng.
  - `shops` đổi do có thêm cột null.
  - `payments` đổi vì scheduler `zalopay:reconcile` cập nhật đơn #256 lúc 00:35 UTC, không liên quan migration.
  - Các bảng khác giữ nguyên.
- Trước khi migrate đã xem (`.runtime/fees/overdue.php`): 6 gian hàng còn nợ phí, tất cả là phí tháng 11, hạn 10/12/2026.
  Không gian hàng nào quá hạn nên **không ai bị khóa**. Nhắc nộp bắt đầu 07/12, khóa từ 11/12 nếu chưa nộp.

## Kiểm chứng
- `PlatformFeeTest` 4 test:
  1. ZaloPay được trả đủ doanh thu, nợ phí như COD; giới hạn TO_SHOP/FROM_SHOP; danh sách admin tách hai khoản.
  2. QR (404 khi chưa có, 200 khi có file); báo chuyển khoản kèm biên lai, các lỗi 409/422; biên lai chỉ chủ shop/admin xem.
     Từ chối có lý do, xác nhận tạo dòng PAYMENT, audit và thông báo.
  3. Mốc thời gian: ngày 6 chưa nhắc, ngày 7 nhắc một lần, 23:59 ngày 10 chưa khóa, 00:00 ngày 11 khóa (lệnh `fees:enforce`).
     Đơn tháng 11 không tính quá hạn; nộp thiếu vẫn khóa, nộp đủ thì mở; phí tháng 11 khóa lại sau 10/12.
  4. Shop bị admin khóa vì lý do khác không tự mở khi nộp phí.
- `CommissionTest` vẫn đạt. Toàn bộ backend: 631/636. 5 lỗi "ảnh vượt giới hạn bộ nhớ" (ShopLogoTest ×4, StockOnlyUpdateTest ×1) chỉ
  xảy ra khi chạy cả bộ; chạy riêng cùng các test liên quan thì đạt 40/40. pint đạt.
- Frontend:
  - `Finance.spec.js` 8 test: thẻ phí/hạn/QR/nội dung, báo chuyển khoản FormData + biên lai, shop bị khóa và không có QR,
    admin hai chiều thanh toán, xác nhận/từ chối.
  - vitest 638/638; oxlint, eslint, prettier (file đã sạch ở HEAD), build đạt.

## Chưa làm / giới hạn
- Ảnh QR VietQR (BIDV) của chủ sàn đã đặt ở `backend/storage/app/private/platform/fee-qr.png` trên máy dev (gitignore,
  không commit); máy khác cần tự chép vào. Chưa có trang để admin tải QR lên.
- `qr_url` và link biên lai là đường dẫn tương đối, đi cùng địa chỉ với trang nên cookie đăng nhập được gửi kèm
  (`http://127.0.0.1:8000/...` sẽ không có cookie khi trang mở ở `localhost:5173`). Ảnh chụp trang thật:
  `.runtime/fees/seller-finance.png` (QR hiện 300px, bấm để mở cỡ lớn).
- Ảnh QR tĩnh nên người bán tự nhập số tiền và nội dung; admin đối chiếu sao kê bằng tay, chưa có kết nối ngân hàng tự động.
- Gian hàng đã bị khóa vẫn xem được trang Thu nhập và báo chuyển khoản; phiên đấu giá đã hủy khi khóa không tự mở lại.
- Admin mở khóa thủ công khi shop vẫn còn nợ quá hạn thì lần chạy `fees:enforce` kế tiếp (≤ 1 giờ) sẽ khóa lại.
