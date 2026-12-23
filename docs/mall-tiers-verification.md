# Gian hàng Mall ba hạng — kiểm chứng

Yêu cầu: đổi các gói Pro thành gói Mall Đồng / Bạc / Vàng với ưu tiên khác nhau, và thêm bộ lọc gian hàng Mall,
gian hàng uy tín.

## Quyết định đã chốt (hỏi người dùng)

| Câu hỏi | Chọn |
| --- | --- |
| Quyền lợi | Tăng dần theo hạng. Đồng = Pro cũ (nhãn, ảnh bìa, giới thiệu, báo cáo, 5 lượt đẩy/tháng). Bạc: 15 lượt đẩy, tin xếp trên gian hàng thường và Đồng, +1 phiên đấu giá miễn phí/tháng. Vàng: 30 lượt đẩy, xếp trên Bạc, +3 phiên, Passi giới thiệu trước |
| Giá | 199k / 399k / 699k cho 30 ngày; 90 và 180 ngày rẻ hơn 8% và 16% mỗi tháng |
| Pro đang chạy | Thành Mall Đồng, giữ hạn; 3 gói Pro đổi tên Mall Đồng 30/90/180 |
| Bộ lọc | "Gian hàng Mall" (mọi hạng) và "Gian hàng uy tín"; chọn cả hai = thỏa cả hai |
| Nâng hạng | Hạng cao chạy ngay; gói hạng thấp lùi lại đúng số ngày của gói mới, không mất ngày đã trả. Mua cùng hạng hoặc thấp hơn thì nối sau |

## Thay đổi

Backend
- Migration `2026_12_30_100000_add_mall_tiers` (additive): `service_packages.mall_tier`, `listing_boosts.mall_tier`
  (enum BRONZE/SILVER/GOLD, nullable), index `listing_boosts_mall_index`; `auction_credits.slot` với unique
  (shop_id, month, slot) thay cho (shop_id, month). Đổi tên 3 gói Pro, thêm 6 gói MALL_SILVER_* / MALL_GOLD_*,
  gán BRONZE cho gói và dịch vụ PRO_SHOP cũ. Loại dịch vụ vẫn là `PRO_SHOP`.
- `MallTier` enum; `config/marketplace.php` `mall.extra_auctions`, `mall.listing_rank`.
- `ListingBoostService`: `activate` ghi hạng từ bản chụp gói; `nextStart` chỉ nối sau gói cùng hạng trở lên;
  `makeRoom` lùi gói hạng thấp (khóa `lockForUpdate`, audit `boost.mall_deferred`); `runningPro` lấy hạng cao nhất
  (lượt đẩy miễn phí theo gói đó).
- `AuctionCreditService::freePerMonth` = 1 + lượt thêm theo hạng; `take` dùng lại slot trả về, rồi slot mới,
  rồi lượt đã mua.
- `ProductQuery`: lọc `mall`, `trusted`; danh sách công khai (mới nhất / phù hợp) xếp tin ưu tiên → Vàng → Bạc →
  thời điểm làm mới. `PublicShopController::index` lọc `mall`, `trusted`.
- API: `shop.mall_tier` trong ProductResource / ShopResource / "Dịch vụ của tôi"; `mall_tier` trong gói và dịch vụ.
  Admin: `mall_tier` bắt buộc với PRO_SHOP, cấm với loại khác.
- Passi: tin của gian hàng Mall Vàng được giới thiệu trước (AssistantNudgeService, AdvisorCatalog).
- Câu báo lỗi "Cửa hàng Pro" → "gian hàng Mall".

Frontend
- `ProShopBadge` nhận `tier`: "Mall Đồng/Bạc/Vàng", màu riêng (chữ trắng ≥ 4.5:1); thẻ sản phẩm chỉ hiện "Mall",
  hạng đọc cho trình đọc màn hình.
- Trang "Gian hàng Mall" (tab cũ "Cửa hàng Pro"): gói nhóm theo hạng, nút "Gia hạn …" cho hạng đang chạy,
  "Nâng hạng" cho hạng cao hơn, ghi rõ quy tắc nâng hạng.
- Bộ lọc sản phẩm: "Gian hàng Mall", "Gian hàng uy tín" (+ chip đang bật). Trang gian hàng: 2 ô chọn và nhãn uy tín.
- Admin gói dịch vụ: chọn "Hạng Mall". Lượt mở phiên hiện đúng số lượt miễn phí còn lại.

## Kiểm chứng

| Bước | Kết quả |
| --- | --- |
| Pint `--dirty` | PASS |
| ListingServicesTest + SiteContentTest | 56/56 PASS (5 test Mall mới) |
| Test liên quan (đấu giá, Passi, sản phẩm, gian hàng) | 221/224 trước khi sửa 3 test cũ theo giá/tên mới; sau sửa PASS |
| Full backend | 728/739 lần chạy đầy đủ; 11 lỗi đều là giới hạn bộ nhớ ảnh (ProductImages ×6, ShopLogo ×4, StockOnlyUpdate ×1), chạy riêng 3 lớp này 31/31 PASS |
| Vitest | 756/756 (83 file, có `MallTiers.spec.js`) |
| oxlint / eslint / build | PASS / PASS / PASS |

Test backend mới (ListingServicesTest):
- 9 gói Mall với hạng, giá, lượt đẩy; Pro cũ thành "Mall Đồng".
- Nâng hạng: Vàng chạy ngay, Đồng đang chạy và Đồng đang chờ lùi 30 ngày, audit 2 dòng; mua Bạc khi Vàng chạy →
  nối sau Vàng; hạng hiển thị Vàng → Bạc → Đồng → hết, tổng ngày Đồng không mất.
- Xếp tin và bộ lọc: ưu tiên → Vàng → Bạc → mới nhất; `mall`, `trusted`, cả hai; danh sách gian hàng; `mall=x` → 422.
- Lượt đấu giá: Bạc 2, Vàng 4, trả lại slot khi hủy trước giờ mở, tháng sau theo hạng đang chạy.
- Passi giới thiệu tin Mall Vàng trước tin ưu tiên.

## DB dev

- Sao lưu: `.runtime/mall-tiers-backup.sql` ("Dump completed"; mysqldump báo thiếu quyền đọc masking policy,
  không ảnh hưởng dữ liệu).
- migrate → rollback → so CHECKSUM mọi bảng + cột/index liên quan: khớp, trừ `service_payments`, chỉ khác
  `updated_at` của 3 thanh toán FAILED (id 52–54) do scheduler dev đang chạy chạm vào mỗi phút (migration không
  đụng bảng này).
- migrate lại: 9 gói PRO_SHOP đúng tên/giá/thứ tự; 2 dịch vụ Pro cũ thành BRONZE.

## Giới hạn

- `down()` không chạy được nếu đã có gian hàng dùng quá 1 lượt đấu giá miễn phí trong cùng tháng (unique cũ
  shop_id + month); lượt thừa chưa dùng thì bị xóa.
- Gói Đồng bị lùi vẫn ở trạng thái "Đang chạy" khi gói Vàng chạy (hạng hiển thị là hạng cao nhất); ngày kết thúc
  của nó đã cộng thêm.
