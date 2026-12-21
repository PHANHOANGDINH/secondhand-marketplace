# Phase 1 – Bỏ phí sàn và ký quỹ: kiểm chứng

Mô hình mới: đăng tin và bán hàng miễn phí. Không còn phần trăm trên đơn, không ký quỹ, không nợ phí.

## Đã gỡ

| Phần | Nội dung |
|---|---|
| Dịch vụ | `CommissionService`, `PlatformFeeService`, `ShopDepositService`, `config/commission.php`, mọi khóa phí/ký quỹ trong `config/marketplace.php` và `.env.example` |
| Lệnh lập lịch | `fees:enforce` |
| API | `seller/deposits*`, `admin/deposits*`; các trường phí, ký quỹ, hạng gian hàng trong `seller/finance` và `admin/finance`; `platform_fee*` trong tổng quan quản trị |
| Chặn đơn | `SHOP_NOT_TAKING_ORDERS`, `COD_UNAVAILABLE`, `DEPOSIT_REQUIRED` |
| Passi | lời mời `fee_due`, `fee_threshold`, `deposit_low` (dòng cũ trong bảng vẫn còn, không đọc nữa) |
| Hạ hạng vì nợ phí | `Shop::demoted()` chỉ còn chế tài "Giảm đề xuất" |
| Giao diện | thẻ ký quỹ, thẻ hoàn ký quỹ, biểu đồ phí sàn, mọi câu "phí sàn 3%", "ký quỹ" |

Không xóa bảng hay cột nào. Các cột `shops.fee_*`, `shops.official_at`, `shops.deposit_*` và các bảng `fee_payment_claims`,
`shop_deposit_payments` giữ nguyên dữ liệu, không còn mã nào đọc hay ghi.

## Còn giữ

- `seller_ledger_entries` cũng là sổ tiền đơn ZaloPay sàn giữ hộ, nên phần chốt sổ và chuyển tiền được giữ trong
  `SellerPayoutService`, với phí luôn bằng 0. Sàn chuyển đủ tiền hàng cho người bán.
- Dòng sổ cũ vẫn hiện "Phí sàn cũ" để số liệu đã chốt không đổi. Cột này chỉ hiện khi có dòng như vậy.
- Đóng và mở lại gian hàng: mở lại không cần điều kiện tiền.

## Huy hiệu "Gian hàng uy tín" (tiêu chí đã chốt)

Từ 5 đơn hoàn tất, điểm trung bình từ 4,5 với ít nhất 2 đánh giá đang hiện, mở từ 30 ngày, không có chế tài trong 90 ngày.
`shops:refresh-trust` xét lại mỗi giờ. Chế tài đã được chấp nhận kháng nghị thì không tính. Ngưỡng nằm ở `config/marketplace.php`.

## Trả ký quỹ còn lại

- Migration `2026_12_25_100000` chỉ nới CHECK của sổ để nhận dòng `DEPOSIT`. `down()` xóa các dòng trả ký quỹ ở cả hai sổ rồi
  trả lại CHECK cũ.
- `php artisan deposits:release` liệt kê; thêm `--apply` mới ghi. Mỗi gian hàng một giao dịch có khóa dòng, ghi nhật ký
  `deposit.released`, báo cho chủ gian hàng. Chạy lại không trả thêm.

DB dev (sao lưu `.runtime/p1-dev-backup.sql`, băm 127 dòng gồm mọi bảng và CHECK):

- migrate → rollback: 127/127 dòng băm khớp với trước. Migrate lại: chỉ đổi `migrations` và CHECK `seller_ledger_type_check`.
- `deposits:release --apply`: gian hàng 312 nhận 147.500 ₫, gian hàng 314 nhận 200.000 ₫ vào "Sàn cần chuyển". Chạy lần hai: 0 khoản.
  Chỉ 5 bảng đổi: `audit_logs`, `notifications`, `seller_ledger_entries`, `shop_deposit_entries`, `shops`.
- `shops:refresh-trust`: 1 gian hàng đạt huy hiệu.

## Kiểm chứng

| Kiểm tra | Kết quả |
|---|---|
| Backend, trọn bộ (28 phút) | 676/681 qua. 5 test lỗi vì giới hạn bộ nhớ ảnh khi chạy chung một tiến trình (`ShopLogoTest` ×4, `StockOnlyUpdateTest` ×1), đã có từ trước |
| Hai lớp đó chạy riêng | qua hết (24/24, gồm cả test huy hiệu 90 ngày) |
| Pint | qua |
| Vitest | 718/718, 79 tệp |
| oxlint, eslint, build | qua |

## Lưu ý

- Lượt nộp ký quỹ ZaloPay đang dở (mã `_KQ`) sẽ bị từ chối khi ZaloPay gọi về. DB dev không có lượt nào đang chờ.
- `docs/bang-tra-cuu-ten.md` và các báo cáo phase cũ là tài liệu lịch sử nên không sửa.
