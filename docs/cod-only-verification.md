# Sàn không giữ hộ tiền đơn hàng: kiểm chứng

Nhánh `feat/listing-services`. Không push. Migration chỉ thêm, không xóa bảng hay cột nào.

## Bước 0: những chỗ sàn giữ hộ hoặc chuyển tiền cho gian hàng (trước khi sửa)

| Chỗ | Trước | Sau |
|---|---|---|
| Đặt hàng, đặt hàng đấu giá (UI, API) | Chọn COD hoặc ZaloPay, mở cổng ZaloPay | Chỉ COD; API trả 422 với ZALOPAY |
| `ZaloPayService::retry` / `canRetry` | Đơn ZaloPay thanh toán lại được | 409, `can_retry_payment` luôn false |
| `SellerPayoutService`, `ledger:settle` | Hằng ngày ghi sổ, sàn nợ gian hàng tiền đơn ZaloPay | Đã xóa code và lịch chạy |
| `DepositReleaseService`, `deposits:release` | Trả ký quỹ cũ qua sổ | Đã xóa code |
| `GET /admin/finance/shops/{shop}`, `POST …/payments` | Sổ của gian hàng, ghi lần chuyển khoản | Đã xóa route (404) |
| `/admin/finance` | Doanh thu dịch vụ + "Tiền đơn hàng sàn giữ hộ" + danh sách "Sàn cần chuyển" | Chỉ doanh thu sàn |
| `/seller/finance` | "Sàn cần chuyển cho bạn", bảng sổ | Doanh thu tự ghi nhận + lịch sử mua gói |
| `LedgerTable.vue`, `adminShopLedger`, `recordLedgerPayment` | Bảng sổ, gọi API chuyển tiền | Đã xóa |
| Thông báo đóng gian hàng, `ShopClosure.vue`, `ReturnCard.vue` | "Tiền sàn còn giữ vẫn được chuyển", "sàn trả lại khi chốt sổ" | Đã bỏ |
| Trang Giới thiệu / An toàn / Trợ giúp / Điều khoản, FAQ, slide trang chủ, khung đăng nhập | "ZaloPay hoặc COD", "Sàn giữ hộ tiền…" | Nói rõ COD, sàn không thu hộ |

Bảng `seller_ledger_entries`, `shop_deposit_entries`, `shop_deposit_payments`, `fee_payment_claims` và cột của chúng
giữ nguyên: không đọc, không ghi nữa (docblock model ghi "dữ liệu cũ").

## Quyết định

- Voucher sàn: vẫn dùng, người bán chịu (trả lời câu hỏi). Trang Thu nhập ghi rõ: "Mã giảm giá của sàn … do gian hàng chịu".
- `config('zalopay.order_payments')` = false, không đọc từ `.env`. Chỉ test bật lên để dựng lại đơn ZaloPay cũ, vì đơn
  cũ vẫn nhận callback, đối soát, hủy và hoàn tiền như trước. Đơn ZaloPay cũ chỉ hiển thị.
- ZaloPay còn dùng cho gói dịch vụ: callback (mã `_DV`), `/v2/query`, hết hạn 15 phút. Thêm: lượt mua chưa gửi được
  sang ZaloPay quá 15 phút chuyển FAILED (khi người bán mở lại, và trong `zalopay:reconcile`).

## Quy tắc ghi nhận doanh thu

- Doanh thu sàn (`ServiceRevenue`, dùng chung cho `/admin/finance` và dashboard): tổng `service_purchases` trạng thái
  PAID (vào PAID khi callback ZaloPay hợp lệ hoặc `/v2/query` trả thành công). REFUNDED là trạng thái khác nên không
  tính; lượt mua mẫu (`is_sample`, mã `MAU_`) không tính. Có theo ngày, 12 tháng, theo loại gói (đẩy tin, ưu tiên,
  nổi bật, Pro, lượt đấu giá), theo gói, và số người bán đã mua.
- Doanh thu người bán (`SellerDashboardService::NET_REVENUE_SQL`, dùng cho dashboard và trang Thu nhập):
  `shop_orders.total_amount` (tiền khách trả cho phần đơn, đã trừ voucher shop và voucher sàn) trừ tổng
  `refund_amount` của yêu cầu trả hàng REFUNDED, không âm. Tính theo ngày phần đơn COMPLETED (giờ Việt Nam), không tính
  lúc thanh toán. Áp dụng cho cả COD và đơn ZaloPay cũ. Đơn hủy, đang giao, trả hàng chưa hoàn tiền không bị tính/trừ.

## Dữ liệu

- Migration `2026_12_29_100400_update_site_text_for_cash_on_delivery`: chỉ sửa câu còn đúng nguyên văn mặc định
  (trang: thay từng câu; FAQ: khớp cả câu hỏi và trả lời; slide: khớp tiêu đề, mô tả và điểm nhấn), ghi revision cho
  trang đã sửa; `down()` đổi lại khi câu mới còn nguyên. Câu admin đã tự sửa không bị ghi đè.
- DB test: migrate → rollback → migrate đạt (đếm câu cũ 0 → 1 → 0).
- DB dev: `mysqldump` vào `.runtime/p10-dev-backup.sql` trước khi migrate; hash bảng `.runtime/p10-before.txt` /
  `p10-after.txt`. Đổi: `content_pages`, `content_page_revisions`, `faq_items`, `home_slides`, `migrations`.
  `service_payments` cũng đổi nhưng không do migration: `zalopay:reconcile` (qua `schedule:work`) hỏi lại 2 lượt mua
  gói #52, #53 (đã FAILED từ 08:12, trước bản sao lưu) và chỉ cập nhật `updated_at`.

## Sửa thêm: mua gói báo "Server Error"

- Hiện tượng: `/seller/services` bấm thanh toán báo "Server Error"; 3 lượt mua thật trên DB dev (#52–#54) đều FAILED
  ngay khi tạo. ZaloPay sandbox trả `-401 Dữ liệu yêu cầu không hợp lệ`.
- Nguyên nhân: mã giao dịch gói dịch vụ dài 41 ký tự (`yymmdd_DV` + 32 hex), ZaloPay chỉ nhận tối đa 40. Có từ trước
  lần sửa này. Đã thử thẳng trên sandbox: 41 ký tự thì -401, 40 ký tự thì trả `order_url`.
- Sửa: `yymmdd_DV` + 31 hex = 40 ký tự, vẫn có `_DV` để callback vào đúng lượt mua dịch vụ. Thêm kiểm tra trong
  `ListingServicesTest`. ListingServices + ZaloPay + CashOnDeliveryOnly: 60/60 đạt, pint đạt.
- Câu "Server Error" thay cho câu tiếng Việt vì `bootstrap/app.php` thay mọi phản hồi API ≥ 500 (kể cả 502 "Chưa mở được
  trang thanh toán ZaloPay") bằng "Server Error". Chưa đổi (câu hỏi mở).

## Kiểm thử

Mới / sửa:
- `CashOnDeliveryOnlyTest`: đơn mới không tạo được thanh toán ZaloPay (422, không có đơn/payment), COD vẫn đặt được;
  đơn ZaloPay cũ hiển thị, `retry` 409; không còn API chuyển tiền (404) và khóa `payout_owed`, `entries`, `shops`;
  doanh thu người bán = 5 phần đơn hoàn tất (COD và ZaloPay cũ), không tính đơn đã thanh toán nhưng bị hủy, đang giao,
  trừ phần hoàn do trả hàng, trả hàng chưa hoàn không trừ, gian hàng khác và tháng khác không lẫn; trang/FAQ công khai
  nói COD và sàn không thu hộ.
- `AuctionSettlementTest::test_a_won_auction_is_paid_on_delivery_only`.
- `ListingServicesTest`: mua gói vẫn thanh toán ZaloPay; lượt chưa gửi được hết hạn sau 15 phút; doanh thu chỉ tính
  PAID, không tính REFUNDED, PENDING, `MAU_`; bảng theo loại gói.
- `SellerDashboardTest`: doanh thu = tiền khách trả phần đơn hoàn tất.
- Đã xóa `SellerPayoutTest` và phần chốt sổ trong `ReturnTest` (tính năng đã bỏ).
- Frontend: `Finance.spec` (trang Thu nhập, Doanh thu sàn theo loại gói, không còn chữ chuyển tiền),
  `PaymentPhase12.spec` / `AuctionCheckout.spec` (chỉ COD, bỏ lượt lưu ZaloPay cũ), `Returns.spec`.

Kết quả:
- Backend toàn bộ: 730/733 ở lượt đầu; 3 lỗi do chính thay đổi này (câu mặc định mới, migration ghi thêm revision,
  test voucher dựng đơn ZaloPay và đếm doanh thu theo `subtotal`) đã sửa, chạy lại 2 tệp đó 30/30 đạt.
- Pint đạt. Vitest 750/750 (3 phần). Oxlint, ESLint (không `--fix`) đạt. Build 490 module.
- Trình duyệt thật 1440 px và 360 px: `/checkout`, `/seller/finance`, `/`, `/help`, `/pages/about`, `/admin/finance`,
  `/admin/dashboard`: không lỗi console, request, tràn ngang. Menu admin đổi thành "Doanh thu sàn". Tháng 12 doanh thu
  sàn trên DB dev là 0 ₫ vì các lượt đã thanh toán đều là lượt mẫu `MAU_` (đúng quy tắc).

## Hướng phát triển (không làm lần này)

- Chuyển tiền cho người bán: sổ cũ còn 9.573.500 ₫ sàn ghi nợ 4 gian hàng (tiền đơn ZaloPay cũ), dữ liệu để nguyên.
  Cần quyết định cách trả (chuyển khoản ngoài hệ thống rồi ghi nhận, hoặc cổng chi hộ) và màn hình đối soát riêng.
- 7 phần đơn ZaloPay cũ chưa xong (6 chờ xác nhận, 1 đang giao) vẫn chạy luồng cũ; khi hoàn tất, tiền vẫn ở sàn.
- Ký quỹ cũ: `shop_deposit_entries` (11 dòng, 2 gian hàng) cộng lại 0 ₫, không còn ký quỹ phải trả.
- Có thể gắn cờ `is_sample` cho lượt mua `DEMO_` của seeder nếu cũng là dữ liệu mẫu (câu hỏi mở).
