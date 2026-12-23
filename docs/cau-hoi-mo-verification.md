# Kiểm chứng: trả lời 4 câu hỏi mở (dữ liệu mẫu, doanh thu, lượt đấu giá)

Nhánh `feat/listing-services`, một commit sau `3fd897f`, không push. Tiếp theo `docs/soat-loi-giao-dien-verification.md`.

## Quyết định của chủ dự án (23/12/2026)

| # | Việc | Quyết định |
|---|---|---|
| 1 | Sản phẩm 240 (tên phản cảm) | Ẩn bằng chức năng kiểm duyệt có sẵn, lý do "tên không phù hợp", có audit log; không xóa, không đổi tên |
| 2 | Gian hàng "sơ đồ erd" (307) | Ẩn bằng chức năng có sẵn, lý do "dữ liệu thử"; không xóa |
| 3 | Lượt mua dịch vụ `MAU_` | Loại khỏi mọi báo cáo doanh thu và thống kê; cờ dữ liệu mẫu bằng migration additive; giữ bản ghi |
| 4 | Lượt miễn phí khi hủy phiên ở tháng sau | Giữ hành vi hiện tại: trả về tháng của phiên, không cộng sang tháng mới |

## 1–2. Dữ liệu DB dev

Trước khi sửa: `mysqldump` vào `.runtime/p9-dev-backup.sql` (đủ, "Dump completed") và hash từng bảng + CHECK vào
`.runtime/p9-before.txt`.

- **Tin 240**: `ProductService::moderate` (hàm mà `PATCH /admin/products/{id}/status` gọi), người thực hiện là quản trị
  viên `admin@passlai.local`: SOLD → REJECTED, lý do "tên không phù hợp", audit `product.moderated`. Tên và bản ghi giữ
  nguyên. `GET /api/v1/products/{slug}` công khai trả 404.
- **Gian hàng 307**: hàm kiểm duyệt gian hàng (`ShopService::moderate`) từ chối vì gian hàng này thuộc chính tài khoản
  quản trị duy nhất (policy cấm tự kiểm duyệt). Chủ dự án chọn phương án được khuyên: dùng chức năng "Đóng gian hàng" có
  sẵn của chủ shop (`ShopClosureService::close`), lý do "dữ liệu thử": ACTIVE → CLOSED, audit `shop.closed`
  ("dữ liệu thử (ẩn 0 tin)"), chủ shop nhận 1 thông báo như mọi lần đóng shop. Không còn đơn, trả hàng hay phiên dở dang;
  không có tin đang bán. `GET /api/v1/shops/so-do-erd` công khai trả 404. Chủ shop mở lại được nếu cần.
- Hash sau (`p9-data.txt`) so với trước khi sửa dữ liệu: chỉ đổi `products`, `shops`, `audit_logs`, `notifications`.
  Trong 30 phút: sửa đúng tin 240 và gian hàng 307, 2 audit, 1 thông báo. CHECK constraint không đổi.

## 3. Dữ liệu mẫu không tính vào doanh thu

- Migration `2026_12_29_100300_add_is_sample_to_service_payments`: thêm `service_payments.is_sample` (boolean, mặc định
  false) và gắn cờ cho các dòng có mã `MAU_%`. `down()` bỏ cột. Không xóa hay sửa bản ghi nào khác.
- `ServiceRevenue::paid()`, nguồn duy nhất của `/admin/finance` (tổng, theo gói, theo ngày, 12 tháng, số gian hàng có
  mua, tỉ lệ) và của dashboard quản trị (`service_revenue_month`, `service_purchases_month`, chuỗi 12 tháng), lọc
  `is_sample = false`. Chỉ số "tin được đẩy" bỏ các lượt đẩy có thanh toán mẫu (lượt không có thanh toán vẫn tính như cũ).
- Danh sách lượt mua của quản trị (`/admin/service-purchases`) là sổ ghi từng lượt, vẫn hiện bản ghi mẫu (mã `MAU_`
  nhìn thấy được); dịch vụ đã kích hoạt của lượt mẫu vẫn chạy.
- Mã thật do `ServicePurchaseService` sinh ra có dạng `ymd_DV…`, không trùng `MAU_`. Script mẫu `.runtime/p5-samples.php`
  (không commit) nay ghi luôn `is_sample = true` nếu chạy lại.
- DB dev: migration với dump và hash trước/sau (`p9-before` → `p9-migrated`: chỉ đổi `migrations`, `service_payments`);
  6/6 thanh toán `MAU_` được gắn cờ. Doanh thu dịch vụ tháng 12/2026 trên dev giờ là 0 ₫ (trước đây cộng cả 6 lượt mẫu).
- DB test: migrate → rollback → migrate, đều DONE.

## 4. Quy tắc lượt miễn phí khi hủy phiên sang tháng sau

Mỗi lượt miễn phí gắn với tháng (giờ Việt Nam) lúc tạo phiên. Hủy phiên trước giờ mở thì lượt được trả về **đúng tháng
đó**, kể cả khi lúc hủy đã sang tháng mới; lượt của tháng cũ không dùng lại được ở tháng mới và không cộng thêm vào lượt
của tháng mới. Không đổi mã, chỉ thêm test để giữ quy tắc này.

## Kiểm thử thêm (`ListingServicesTest`)

- `test_a_free_auction_credit_given_back_in_the_next_month_stays_in_its_own_month`: 22:00 ngày 31/12 (giờ VN) tạo phiên
  mở lúc 01:00 ngày 1/1, dùng lượt 12/2026; 00:30 ngày 1/1 hủy: lượt về 12/2026 (`auction_id`, `used_at` rỗng, có audit
  `auction_credit.released`), tháng 1 vẫn chỉ 1 lượt; mở được 1 phiên, phiên thứ 2 bị 409.
- `test_sample_purchases_made_without_zalopay_are_kept_but_never_counted_in_revenue_or_statistics`: 1 lượt thật + 1 lượt
  mẫu (`MAU_`, `is_sample`): `/admin/finance` và `/admin/dashboard` chỉ tính lượt thật (doanh thu, số lượt, theo gói,
  theo ngày, 12 tháng, gian hàng mua, tin được đẩy); danh sách quản trị vẫn có cả 2 lượt.

## Mở lại trên trình duyệt thật (Chrome headless, 1440 và 360 px)

`/admin/assistant`, `/admin/returns`, `/admin/dashboard`, `/admin/reports`, `/admin/finance`, `/admin/shops`, trang chủ
(quản trị, người bán, khách), `/my-ads`, `/seller/orders`, `/seller/dashboard`, `/seller/returns`, `/orders`, trang 404:
không tràn ngang, không lỗi JS, không request ≥ 400 (trừ 401 `auth/me` khi là khách), ảnh tải đủ. Không lỗi lại.

## Kết quả kiểm chứng

| Bước | Kết quả |
|---|---|
| Backend đầy đủ (DB `secondhand_marketplace_test`) | PASS 733/733 (365 + 309 + 59) |
| Pint `--test` | PASS |
| Vitest | PASS 753/753 (259 + 217 + 277) |
| oxlint / eslint (không `--fix`) | 0 / 0 |
| Build | PASS (493 module) |

Không lệnh bị cấm, không xóa bảng/cột/bản ghi. `CLAUDE.md` không nằm trong commit.

## Ghi chú

- `FinalDemoSeeder` (không chạy trên dev) tạo lượt mua mẫu mã `DEMO_…`; quyết định lần này chỉ nói `MAU_` nên các lượt
  đó chưa gắn cờ. Nếu muốn loại cả `DEMO_`, chỉ cần seeder ghi `is_sample = true`.
