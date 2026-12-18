# Phí sàn trừ thẳng vào ký quỹ, không còn nợ phí

Ngày: 2026-12-19.

Yêu cầu: "không có nợ nữa mà kiểu trừ phí, trừ theo kiểu phí thường niên của ngân hàng". Gian hàng có doanh thu đạt 2 triệu thì lên chính thức và nạp 200 000 ₫ ký quỹ. Phí trừ dần vào ký quỹ; còn dưới 50 000 ₫ thì phải nạp thêm. Khi đóng gian hàng, phần ký quỹ còn lại được hoàn.

## Quyết định (đã hỏi)

| Câu hỏi | Chốt |
| --- | --- |
| Cách tính phí | Giữ 3% doanh thu thực của mỗi đơn (chỉ gian hàng chính thức). Phí trừ ngay lúc đối soát, không có kỳ thanh toán. |
| Đơn nào trừ | Mọi đơn, cả COD lẫn ZaloPay, đều trừ vào ký quỹ. Ký quỹ dưới 50 000 ₫ thì sàn tự bù từ tiền đơn ZaloPay mà sàn đang giữ, bù lên đủ 200 000 ₫. Nếu không đủ tiền để bù, người bán phải nạp. |
| Thiếu ký quỹ | Người bán có 7 ngày để nạp đủ 200 000 ₫. Quá hạn thì gian hàng ngưng nhận đơn mới, sản phẩm vẫn hiển thị. Nếu phí lớn hơn số ký quỹ còn lại, ký quỹ bị âm và số âm cộng vào khoản phải nạp. |
| 3 tháng miễn phí | Bỏ. Phí trừ ngay từ đơn đầu tiên sau khi gian hàng lên chính thức. |
| Nợ phí | Bỏ hẳn: không còn nhắc ngày 10, các bậc quá hạn (giảm hiển thị, chỉ nhận ZaloPay) hay báo chuyển khoản phí. Trang admin chỉ ghi "Ký quỹ còn x ₫ · Sàn cần chuyển y ₫". |
| Huy hiệu uy tín | Trong 3 tháng gần nhất, ký quỹ chưa lần nào quá hạn nạp. |

## Thay đổi backend

| Phần | Nội dung |
| --- | --- |
| Migration `2026_12_23_100000_allow_deposit_transfers` | Ràng buộc CHECK `shop_deposit_entries_check` cho phép thêm loại `TRANSFER` (số tiền > 0, không gắn `deposit_payment_id`). `down()` xóa các dòng TRANSFER rồi trả CHECK về như cũ. |
| `ShopDepositService` | `charge()` ghi OFFSET −phí (ký quỹ được phép âm) và một dòng PAYMENT +phí ở sổ người bán (`PHI-{id}`). `refill()` dưới mức 50k thì chuyển tiền từ khoản sàn còn phải trả (`BU-KQ-…`, TRANSFER). Nếu vẫn thiếu thì `requireTopUp` (hạn 7 ngày, thông báo DEPOSIT_REQUIRED). `blockOverdue` ngưng nhận đơn và ghi audit `shop.deposit_orders_blocked`. `restoreIfCovered` mở lại khi ký quỹ ≥ 200k. Khi đóng gian hàng mà ký quỹ âm, phần âm được bù từ khoản sàn còn phải trả. Bỏ `offset()`. |
| `CommissionService::settleDue` | Dòng ORDER có `fee_withheld=false`, sau đó gọi `charge()`. Phí được tính lại ở server bằng BCMath, trong transaction, giữ thứ tự khóa như cũ. |
| `PlatformFeeService::enforce` | Gỡ các bậc quá hạn cũ (`fee_demoted_at`, `fee_cod_blocked_at`). Lên chính thức. Trừ vào ký quỹ phần phí cũ còn nợ (`PHI-CU-…`). Chặn gian hàng quá hạn nạp ký quỹ. Liệt kê ký quỹ cần hoàn. Cập nhật huy hiệu uy tín. |
| Đặt hàng | `OrderLocks::assertTakingOrders` trả 409 `SHOP_NOT_TAKING_ORDERS` cho cả COD lẫn ZaloPay. |
| Bỏ quy trình báo chuyển khoản phí | Bỏ `FeePaymentClaimService`, 2 FormRequest, Resource, 4 route và `AdminNotificationService::feeClaim`. Model và bảng `fee_payment_claims` vẫn giữ cho dữ liệu cũ. `LedgerPaymentRequest` chỉ nhận `TO_SHOP`. |
| `FinanceController` | Người bán thấy `deposit` (số dư, mức nạp, mức thấp, hạn, tổng phí đã trừ, sao kê 50 dòng) và `shop.taking_orders`. Admin thấy `deposit_balance`, `deposit_due_at` và `payout_owed`. |
| Khác | `ShopClosureService` mở lại gian hàng không còn kiểm tra nợ phí. Passi không giới thiệu gian hàng đang ngưng nhận đơn và không còn lời nhắc `fee_due`. Bỏ cấu hình `fee_new_shop_free_months`, `fee_overdue_steps` và các khóa trong `commission.php`; thêm `SHOP_DEPOSIT_LOW`, `TRUSTED_SHOP_PERIODS`. |

## Thay đổi frontend

| Phần | Nội dung |
| --- | --- |
| Tài chính người bán | Thẻ ký quỹ, dòng "Đã trừ phí sàn tổng cộng" và sao kê ký quỹ kiểu sao kê ngân hàng (Nộp ký quỹ / Trừ phí sàn / Bù từ tiền đơn ZaloPay / Hoàn ký quỹ). Bỏ mã QR, mục báo chuyển khoản và cảnh báo quá hạn. |
| `SellerTierDeposit` | "Cần nộp thêm … trước …". Quá hạn thì báo tạm ngưng nhận đơn mới. Có nút nạp thêm tự nguyện. Bỏ chữ "miễn phí". |
| Tài chính admin | Mỗi dòng gian hàng có huy hiệu "Ngưng nhận đơn", "Ký quỹ còn … (cần nạp trước …)" và "Sàn cần chuyển …". Form chỉ còn một chiều: sàn chuyển tiền cho gian hàng. |
| Khác | `LedgerTable` hiển thị nhãn "Phí sàn trừ vào ký quỹ" và "Chuyển vào ký quỹ". Thông báo có thêm DEPOSIT_ORDERS_BLOCKED và DEPOSIT_TRANSFER. Thêm thông điệp lỗi `SHOP_NOT_TAKING_ORDERS`. Số tiền âm hiển thị có dấu (−51.500 ₫), không còn "—". |

## Kiểm thử

| Bước | Kết quả |
| --- | --- |
| Backend toàn bộ (`secondhand_marketplace_test`) | 678/683, 8418 assertion. 5 lỗi (ShopLogoTest ×4, StockOnlyUpdateTest ×1) đều là "image exceeds the pixel or processing memory limit", chỉ xảy ra khi chạy cả bộ dài. Chạy riêng 2 file đó: 23/23 PASS. Không liên quan thay đổi này. |
| Nhóm liên quan (Commission, PlatformFee, ShopDeposit, Checkout, ShopClos, Finance, Return, AssistantNudge…) | 104/104 PASS |
| `pint --test` | PASS |
| Vitest | 713/713 PASS (78 file) |
| oxlint, eslint (không --fix), build | PASS |
| DB dev | Đã mysqldump vào `.runtime/fee-deposit-backup.sql`. Chạy migrate rồi rollback: CHECKSUM mọi bảng và định nghĩa CHECK đều khớp bản trước. Sau đó migrate lại. |

Các tình huống mới có test:

- Gian hàng cá nhân lên chính thức, bị yêu cầu nạp ký quỹ, quá hạn thì ngưng nhận đơn COD và ZaloPay (409), nạp đủ thì mở lại.
- Phí trừ ngay, không có tháng miễn phí.
- Ký quỹ dưới 50k thì sàn bù từ tiền đơn ZaloPay.
- Ký quỹ âm cộng vào khoản phải nạp.
- Đóng gian hàng được hoàn 170 000 ₫; mở lại phải nạp đủ ký quỹ.
- Huy hiệu uy tín tính theo 3 tháng.
- Phí cũ còn nợ được trừ vào ký quỹ.

## Còn mở

- Thanh toán phiên đấu giá đã thắng vẫn được phép khi gian hàng đang ngưng nhận đơn, để người thắng không mất món đã đấu.
- Cột `deposit_cod_blocked_at` được dùng lại với nghĩa "ngưng nhận đơn mới", nên không cần thêm cột.
- Dữ liệu mẫu trên DB dev chưa có dòng trừ phí nào. Đơn cũ của Đồ Gia Dụng Tốt có phí 0 vì thời điểm đó còn miễn phí. Các đơn đối soát từ nay sẽ trừ phí.
