# Phase A – Phí sàn bền vững: kiểm chứng

Ngày: 2026-12-17.

## Bước 0 – Khảo sát (trước khi sửa)
- **Cách tính phí trước đây:**
  - Phí 3% tính theo từng đơn khi chốt sổ: `CommissionService::settleDue`, chạy qua `ledger:settle` 10 phút một lần, sau khi hết hạn đổi trả.
  - Kết quả lưu ở `seller_ledger_entries`.
  - Lệnh `fees:enforce` chạy mỗi giờ: nhắc từ ngày 7, **quá ngày 10 là khóa ngay** (SUSPENDED + `fee_locked_at`). Đóng đủ thì gian hàng tự mở lại.
  - Kháng nghị đi qua `ShopAppealService`.
- **Payout có tồn tại:** sàn giữ tiền đơn ZaloPay rồi admin chuyển cho người bán (TO_SHOP). Trước đây phí của đơn ZaloPay vẫn cộng vào nợ phí.
- **Một tài khoản chỉ có một gian hàng, vĩnh viễn:** `shops.owner_id` là unique và có kiểm tra cả bản ghi đã xóa mềm.

## Quyết định đã chốt với người dùng
1. Phí đơn ZaloPay trừ ngay vào tiền sàn chuyển, không thành nợ.
   - Phí đơn COD là nợ của tài khoản, qua gian hàng duy nhất của tài khoản đó; không tạo bảng nợ riêng.
   - Đến hạn thì tự cấn trừ vào tiền ZaloPay chưa chuyển: ghi 2 dòng PAYMENT +X/−X, không có tiền thật chuyển đi.
2. Lũy tiến tính theo **tháng chốt sổ** (giờ Việt Nam): tính "phần biên" khi chốt từng đơn. Các đơn đã chốt trước đây giữ nguyên.
3. Bỏ cơ chế khóa ngay, thay bằng thang 0/7/15/30 ngày: nhắc → chặn đăng tin → ẩn → khóa. Đóng đủ thì gỡ hết các bậc.
4. Huy hiệu uy tín: N=2. Kỳ không phát sinh phí vẫn tính là đúng hạn. Gian hàng phải tồn tại đủ N kỳ.

## Thay đổi
**Cấu hình `config/marketplace.php`** (đọc từ `.env`, có mặc định):

| Khóa | Mặc định |
|---|---|
| `PLATFORM_FEE_RATE` (dự phòng: `PLATFORM_COMMISSION_RATE`) | 0.03 |
| `FEE_FREE_MONTHLY_THRESHOLD` | 2000000 |
| `FEE_NEW_SHOP_FREE_MONTHS` | 3 |
| `FEE_OVERDUE_STEPS` | 0,7,15,30 |
| `TRUSTED_SHOP_PERIODS` | 2 |

Ngày đến hạn, ngày nhắc và QR vẫn ở `config/commission.php`.

**Migration `2026_12_17_100000_add_fee_ladder_and_trust_columns`** (chỉ thêm cột):
- `seller_ledger_entries.fee_withheld`: boolean, mặc định 0.
- `shops.fee_listing_blocked_at`, `shops.fee_hidden_at`, `shops.trusted_at`: datetime(6), cho phép null.
- `down()` xóa đúng các cột trên.

**`CommissionService`:**
- Lúc chốt sổ khóa ShopOrder → Shop, giữ thứ tự Order → ShopOrder → Shop của `ShopOrderService`/`ReturnService`. Hai đơn của cùng một gian hàng chốt đồng thời không dùng chung được ngưỡng miễn phí.
- `feeBasis()`:
  - Đơn hoàn tất trong N tháng đầu kể từ ngày mở gian hàng: tỉ lệ 0, phí 0.
  - Còn lại: lấy doanh thu đã chốt trong tháng (giờ Việt Nam) cộng dồn; chỉ phần vượt ngưỡng chịu phí, làm tròn xuống đồng.
- Đơn ZaloPay ghi `fee_withheld=1`.
- `PAYOUT_SQL`/`FEE_SQL`: dòng có phí đã trừ không còn tính vào nợ phí. Dòng cũ giữ nguyên nghĩa.

**`PlatformFeeService`:**
- `offsetDue()`: từ ngày đến hạn, cấn trừ min(nợ đến hạn, payout). Có tham chiếu `CAN-TRU-YYYYMM`, ghi audit `ledger.fee_offset`, thông báo `FEE_OFFSET`, rồi gọi `releaseIfPaid`.
- `escalate()`:
  - Chạy trong transaction có `lockForUpdate` trên shop.
  - Số ngày quá hạn đếm từ khoản phí cũ nhất chưa đóng, trả nợ theo kiểu cũ trả trước.
  - Mỗi bậc chỉ áp một lần, có reason và audit (`shop.fee_listing_blocked`, `shop.fee_hidden`, `shop.fee_locked`).
  - Thông báo gửi sau commit: `FEE_OVERDUE`, `FEE_LISTING_BLOCKED`, `FEE_HIDDEN`, `FEE_LOCKED`.
- `releaseIfPaid()`: gỡ chặn và ẩn (`shop.fee_restrictions_lifted`). Mở lại gian hàng bị khóa vì phí; không đụng gian hàng do admin khóa.
- Lời nhắc trước hạn chỉ tính phí mới đến hạn, đã trừ phần tiền ZaloPay sẽ cấn trừ.
- `refreshTrust()`: N truy vấn gộp theo kỳ, chỉ cập nhật những dòng thay đổi.
- `assertCanList()`: trả 403 kèm `code: FEE_LISTING_BLOCKED` khi tạo tin, đăng tin, mở lại tin hoặc tạo đấu giá.

**Ẩn gian hàng (`fee_hidden_at`)** có hiệu lực ở:
- `ShopService::publicQuery`, kéo theo sản phẩm công khai và đấu giá.
- Đặt mua qua `OrderLocks::eligible`.
- Kiểm tra hiển thị của đấu giá.

**API:**
- `/seller/finance` trả thêm:
  - `overdue_days`.
  - `shop.listing_blocked`, `shop.hidden`, `shop.is_trusted`.
  - `policy`: ngưỡng, số tháng miễn phí, ngày hết miễn phí, các bậc.
- `ShopResource` và `ProductResource.shop` có thêm `is_trusted`.

**Frontend:**
- Trang Thu nhập:
  - Thông báo quá hạn ghi số ngày, bậc hiện tại và bậc kế tiếp.
  - Đoạn "Cách tính" mới: lũy tiến, miễn phí gian hàng mới, cấn trừ.
  - Dòng huy hiệu uy tín.
- `TrustedShopBadge` ở trang gian hàng và trên thẻ sản phẩm (thẻ sản phẩm chỉ hiện biểu tượng, tên vẫn đọc được bằng trình đọc màn hình).
- `domainError` có câu riêng cho `FEE_LISTING_BLOCKED`.

**Không đổi:** gian hàng nào đang bị khóa vì phí vẫn giữ nguyên trạng thái. Admin mở lại thì `fee_locked_at` được xóa như trước.

## Kiểm chứng
| Hạng mục | Kết quả |
|---|---|
| `PlatformFeePolicyTest` (mới) | 5/5 PASS |
| `PlatformFeeTest`, `CommissionTest` (viết lại theo quy tắc mới) | 7/7 PASS |
| 12 file liên quan (Admin, Auction, Checkout, Product, Recommendation, ShopAppeal, Shop, Order) | 134/134 PASS |
| Pint | PASS |
| Vitest toàn bộ | 683/683 PASS (74 file) |
| oxlint / eslint (không --fix) / build | 0 / 0 / PASS |
| Bộ test backend đầy đủ (khoảng 42 phút) | **chưa chạy** |

`PlatformFeePolicyTest` gồm 5 test:
- Lũy tiến: dưới ngưỡng, đúng ngưỡng, vượt ngưỡng; đơn vắt qua ngưỡng chỉ tính phần vượt; sang tháng mới tính lại từ 0; 00:30 ngày 1/12 giờ Việt Nam đã là tháng mới.
- Gian hàng mới: miễn phí cả đơn COD lẫn ZaloPay; đơn hoàn tất sau mốc 3 tháng thì tính phí.
- Cấn trừ: chưa cấn lúc 23:59 ngày 9; cấn đúng một lần vào ngày 10; chạy lại không cấn thêm; tiền ZaloPay về sau tiếp tục cấn phần nợ quá hạn; nợ được tiền ZaloPay trả đủ thì không bao giờ thành quá hạn.
- Nợ phí không mở được gian hàng mới (409), kể cả sau khi gian hàng cũ bị xóa mềm.
- Huy hiệu: trả lúc 23:59 ngày 10 là đúng hạn, lúc 00:00 ngày 11 là trễ; kỳ không có phí vẫn tính; gian hàng quá mới thì không có; nợ phí tháng sau thì mất huy hiệu.

`PlatformFeeTest` kiểm từng bậc 0/7/15/30 ở đúng phút chuyển (16:59 so với 17:00 UTC), mỗi bậc chạy hai lần để chắc chỉ áp một lần. Cũng kiểm 403 khi đăng tin, 404 trang gian hàng khi bị ẩn, đóng đủ thì gỡ hết, và lệnh `fees:enforce`.

**DB dev:**
- Sao lưu bằng mysqldump vào `.runtime/fee-policy-backup.sql`.
- `CHECKSUM TABLE` cho 49 bảng, trước và sau, lưu trong `.runtime/fee-policy-hash-*.txt`.
- Sau migrate chỉ `migrations`, `shops`, `seller_ledger_entries` đổi hash (do thêm cột).
- Đã thử rollback 1 bước: hash **trùng khớp hoàn toàn** với bản trước. Sau đó migrate lại.
- 28 dòng sổ có `fee_withheld=0`; 17 gian hàng có 3 cột mới là NULL.

## Hạn chế, câu hỏi mở
- Dòng sổ chỉ lưu phí và tỉ lệ cấu hình, không lưu phần doanh thu chịu phí. Đơn dưới ngưỡng hiện "3%, phí 0 ₫".
- Gian hàng đã mở trên 2 kỳ và chưa từng nợ sẽ có huy hiệu ngay ở lần chạy `fees:enforce` kế tiếp.
- Chưa có màn hình admin để xem bậc quá hạn của từng gian hàng; hiện chỉ xem được qua audit log và thông báo.
