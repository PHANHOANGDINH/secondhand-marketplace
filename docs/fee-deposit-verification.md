# Phase A: phí sàn và ký quỹ gian hàng (kiểm chứng)

Ngày: 2026-12-17. Commit: xem `git log` (một commit cho Phase A, chưa push).

## Quyết định nghiệp vụ (đã hỏi người dùng)

- Tự động thành gian hàng chính thức khi doanh thu đơn hoàn tất trong tháng (giờ VN) ≥ ngưỡng.
  Phí chỉ tính cho đơn hoàn tất SAU `official_at`, không truy thu. Miễn phí N tháng kể từ `official_at`.
  Không tự hạ về cá nhân.
- Bỏ hẳn quy trình cũ của b3076a4 (ngưỡng lũy tiến, chặn đăng tin, ẩn, khóa vì nợ phí).
  Lần chạy đầu: gỡ chặn/ẩn cũ, mở lại gian hàng bị khóa vì phí (có audit + thông báo).
  Gian hàng bị admin khóa giữ nguyên. Cột cũ giữ lại nhưng không dùng (migration additive).
- Đóng gian hàng chỉ khi hết đơn, trả hàng và phiên đấu giá dở. Tin ACTIVE → HIDDEN.
  Ký quỹ giữ N ngày, sau đó cấn trừ nợ phí và admin hoàn phần còn lại (chuyển tay, ghi nhận).
  Mở lại: hết nợ phí và đủ ký quỹ (nếu là gian hàng chính thức).

## Cấu hình (.env → config/marketplace.php)

PLATFORM_FEE_RATE=0.03, OFFICIAL_SHOP_REVENUE_THRESHOLD=2000000, SHOP_DEPOSIT_MIN=200000,
SHOP_DEPOSIT_GRACE_DAYS=7, SHOP_DEPOSIT_REFUND_HOLD_DAYS=15, FEE_NEW_SHOP_FREE_MONTHS=3,
FEE_OVERDUE_STEPS=0,7,15 (nhắc / giảm hiển thị + mất huy hiệu / chỉ nhận ZaloPay).
ZALOPAY_DEPOSIT_REDIRECT_URL (tùy chọn, mặc định `<frontend>/seller/finance`).

## Dữ liệu

Migration `2026_12_18_100000_add_shop_tiers_and_deposits`:

- `shops`: official_at, deposit_due_at, deposit_cod_blocked_at, fee_demoted_at, fee_cod_blocked_at,
  closed_at, deposit_refund_due_at (datetime(6) nullable); CHECK trạng thái thêm `CLOSED`.
- `shop_deposit_payments`: lượt nộp ký quỹ qua ZaloPay (PENDING/PAID/FAILED), mã giao dịch duy nhất.
- `shop_deposit_entries`: sổ cái ký quỹ (DEPOSIT +, OFFSET −, REFUND −), không lưu số dư.
  unique(shop_id, type, reference) chống ghi trùng; CHECK dấu số tiền theo loại.
- `down()` xóa 2 bảng, trả CHECK cũ, xóa cột.

## Luồng chính

- `PlatformFeeService::enforce` (lịch hằng ngày):
  1. Gỡ quy trình cũ.
  2. Nâng hạng chính thức + yêu cầu ký quỹ.
  3. Đến hạn: cấn trừ ký quỹ, rồi tiền ZaloPay chưa chuyển; ký quỹ thiếu thì yêu cầu nộp bù.
  4. Quá hạn: nhắc, ngày 7 giảm hiển thị, ngày 15 tắt COD. Không bao giờ khóa.
  5. Hết hạn nộp ký quỹ thì tắt COD.
  6. Gian hàng đóng quá hạn giữ: cấn trừ nợ và báo admin hoàn.
  7. Huy hiệu uy tín.
- `CommissionService`: phí 0 cho cá nhân, cho đơn hoàn tất trước `official_at` và trong tháng miễn phí.
- Ký quỹ:
  - `POST /seller/deposits` tạo đơn ZaloPay (mã `_KQ`), callback và `query` xác nhận.
  - Khóa theo thứ tự: tài khoản → gian hàng → lượt nộp. Nộp đủ thì tự bật lại COD.
- Đóng/mở: `POST /seller/shop/close` (expected_status ACTIVE + reason) và `/reopen` (expected_status CLOSED).
  - 409 có mã: SHOP_HAS_OPEN_WORK, FEE_DEBT, DEPOSIT_REQUIRED.
- Admin:
  - `GET /admin/deposits/refunds`.
  - `POST /admin/deposits/{shop}/refund`: số tiền phải bằng số dư, phải cấn trừ xong; audit và thông báo.
- Thanh toán COD bị chặn 409 `COD_UNAVAILABLE` khi gian hàng đang chỉ nhận ZaloPay
  (giỏ hàng và đấu giá).
- Mọi thao tác đổi trạng thái: transaction + lockForUpdate, audit, thông báo phát sau commit.

## Giao diện

- `SellerTierDeposit.vue` trong trang Thu nhập:
  - Hạng gian hàng và tiến độ tới ngưỡng.
  - Ký quỹ: số dư, phần thiếu, hạn nộp, nút nộp qua ZaloPay, xác nhận khi quay lại `?deposit=`.
  - Các hạn chế đang áp dụng.
  - Đóng (kèm lý do) và mở lại gian hàng.
- Trang Thu nhập: thông báo quá hạn theo các bậc mới; bỏ nội dung về ngưỡng lũy tiến và khóa.
- `DepositRefunds.vue` trong trang Doanh thu sàn của admin.
- Thêm nhãn trạng thái `CLOSED` "Đã đóng", nút hành động cho các loại thông báo mới,
  đích `/admin/finance?deposits=1`, câu lỗi tiếng Việt cho 4 mã 409 mới.

## Kiểm chứng

| Hạng mục | Kết quả |
| --- | --- |
| Backend test liên quan (DB `secondhand_marketplace_test`) | 377/377 PASS (4544 assertions, ~17 phút) |
| Pint `--test` | PASS |
| Vitest | 701/701 (77 file) PASS |
| oxlint | 0 lỗi (exit 0) |
| eslint (không --fix) | 0 lỗi (exit 0) |
| `npm run build` | PASS |

Bộ lọc backend: AssistantNudge, Auction*, Cart, Checkout*, Commission, OrderNotification, OrderWorkflow,
PlatformFee*, Product*, Shop*, UserActivity*, ZaloPay, AdminPhase11, Finance, Notification.
Toàn bộ suite backend (~42 phút) chưa chạy.

Test mới hoặc viết lại:

- Backend:
  - PlatformFeePolicyTest: đạt ngưỡng và thời hạn ký quỹ; phí sau khi chính thức và tháng miễn phí;
    cấn trừ vào ký quỹ và nộp bù; đóng, giữ, hoàn, mở lại; nợ lớn hơn ký quỹ thì chặn mở lại;
    cấn trừ ZaloPay; chủ còn nợ không mở được gian hàng khác; huy hiệu uy tín.
  - PlatformFeeTest: các bậc không bao giờ khóa, COD bị chặn ở ngày 15; gỡ quy trình cũ một lần,
    khóa của admin vẫn giữ.
  - AssistantNudgeTest: nhắc sắp chạm ngưỡng chính thức.
- Frontend:
  - PlatformFeePolicy.spec: bậc quá hạn, người bán cá nhân, nộp ký quỹ ZaloPay, quay lại từ
    ZaloPay, đóng/mở gian hàng, hoàn ký quỹ (admin), mã lỗi.
  - Finance.spec và Notifications.spec cập nhật theo dữ liệu mới.

## Migrate DB dev

- Backup: `.runtime/deposit-backup.sql`. Có "Dump completed", 51 bảng. Cảnh báo quyền
  `column_masking_policy` của mysqldump không ảnh hưởng nội dung.
- Hash: `.runtime/deposit-hash-{before,after,rollback,final}.txt`.
  - rollback == before (khớp hoàn toàn).
  - final khác before chỉ ở `migrations`, `shops` (cột mới) và 2 bảng mới rỗng.

## Còn mở

- Gian hàng đã đóng: lần chạy lịch sau hạn giữ mới cấn trừ nợ. Trước đó danh sách hoàn có thể
  hiện gian hàng còn nợ: nút hoàn bị tắt và có ghi chú.
- Nudge "ký quỹ dưới mức tối thiểu" và hạ đề xuất cho gian hàng bị giảm hiển thị:
  làm ở Phase B/C theo kế hoạch.
