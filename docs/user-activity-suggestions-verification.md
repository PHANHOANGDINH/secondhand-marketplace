# Phase B – Lưu 10 thao tác gần nhất và "Gợi ý cho bạn": kiểm chứng

Ngày: 2026-12-17.

## Khảo sát cơ chế "30 phút" (Bước 0)
- Không có job hay bộ gom chạy 30 phút một lần. "30 phút" là `recommendations.view_dedupe_minutes = 30`: `RecommendationSignals::recordView` bỏ qua lượt xem lặp lại của cùng một món trong 30 phút, ghi vào `product_views`. Từ khóa tìm kiếm ghi vào `search_logs`.
- Cả hai bảng **đang được đọc**: `RecommendationService` dùng chúng cho tab "Dành cho bạn" và `/recommendations`. Vì vậy **không gỡ, không xóa gì**. Bảng mới chạy song song.

## Thay đổi
**Migration `2026_12_17_200000_create_user_activities_table`** (bảng mới, `down()` = drop):

| Cột | Kiểu |
|---|---|
| `user_id` | FK, cascade |
| `action` | enum `view_product`, `view_shop`, `search`, `add_to_cart` |
| `target_id` | nullable |
| `keyword` | varchar(100), nullable |
| `created_at`, `updated_at` | datetime(6) |

Index `(user_id, created_at)`.

**`UserActivityService::record`** ghi ngay, không gom:
- Chạy trong transaction và `lockForUpdate` dòng `users`.
- Thao tác trùng hệt thao tác liền trước (cùng action và target/keyword) thì chỉ `touch()` thời gian.
- Nếu không trùng: thêm dòng mới, rồi xóa mọi dòng nằm ngoài 10 dòng mới nhất của người đó. Nhờ vậy mỗi người luôn có tối đa 10 dòng.
- Từ khóa được chuẩn hóa: bỏ khoảng trắng thừa, cắt còn 100 ký tự. Khách chưa đăng nhập, từ khóa rỗng hoặc thiếu target thì bỏ qua.

**Các điểm ghi:**

| Thao tác | Chỗ ghi | Ghi chú |
|---|---|---|
| `view_product` | `GET /products/{slug}` | không tính món của gian hàng mình |
| `view_shop` | `GET /shops/{slug}` | không tính gian hàng mình |
| `search` | `GET /products?q=` | chỉ trang 1 |
| `add_to_cart` | `POST /cart/items` | ghi sau khi thêm vào giỏ thành công |

**`GET /api/v1/suggestions/for-you?limit=`** (công khai, đọc người dùng qua sanctum nếu có) trả `{products, shops, personalized}`, do `ActivitySuggestionService` tính:
- Sản phẩm:
  - Lấy món vừa xem hoặc vừa cho vào giỏ gần nhất. Cùng danh mục (hoặc danh mục cha), giá trong ±50% (`similar_price_tolerance`): +3 điểm; trùng đúng danh mục: +1.
  - Tối đa 3 từ khóa vừa tìm: +2 điểm.
  - Gian hàng uy tín: +0,5. Bằng điểm thì tin mới hơn xếp trước.
  - Loại các món đã xem hoặc đã cho vào giỏ, món của gian hàng mình, và tin không còn bán (`publicVisible`: đang ACTIVE, còn hàng).
  - Thiếu thì bù bằng món bán chạy 30 ngày, rồi tin mới nhất.
- Gian hàng:
  - Mỗi lần gian hàng xuất hiện trong 10 thao tác (xem gian hàng, xem hoặc cho vào giỏ món của gian hàng đó): +2.
  - Gian hàng có nhiều tin trong cùng danh mục: +1.
  - Gian hàng của các món đang được gợi ý: +0,1.
  - Gian hàng uy tín: +0,5. Bỏ gian hàng của chính mình; chỉ lấy gian hàng đang công khai.
- Khách chưa đăng nhập hoặc chưa có thao tác nào: `personalized=false`, nhận món bán chạy rồi đến tin mới.

**Frontend:**
- `ForYouSuggestions.vue` hiển thị khối "Gợi ý cho bạn": một dòng ghi chú (theo thói quen hay mặc định), các thẻ gian hàng có huy hiệu uy tín, và lưới `ProductCard`.
- Đặt ở trang chủ (dưới các tab) và trang chi tiết sản phẩm (dưới "Sản phẩm tương tự").
- Trên trang sản phẩm, khối loại món đang xem và tải lại khi đổi sang món khác. Lỗi mạng thì ẩn cả khối.

## Kiểm chứng
| Hạng mục | Kết quả |
|---|---|
| `UserActivityTest` (mới) | 5/5 PASS |
| `UserActivityConcurrencyTest` (mới, 2 tiến trình PHP thật trên MySQL test) | 1/1 PASS |
| Liên quan: Recommendation, ProductCatalog, ProductDiscovery, ShopManagement, ShopProvince, Cart, AuctionSettlement | tổng 80/80 PASS |
| Pint | PASS |
| Vitest toàn bộ | 686/686 PASS (75 file; mới: `ForYouSuggestions.spec.js` 3 test) |
| oxlint / eslint (không --fix) / build | 0 / 0 / PASS |
| Bộ test backend đầy đủ | **chưa chạy** |

Các test gồm:
- Thao tác thứ 11 đẩy bản cũ nhất ra; lịch sử của người khác không bị ảnh hưởng.
- Khử trùng lặp: chỉ cập nhật `updated_at`. Một thao tác khác xen vào thì tạo dòng mới. Từ khóa có khoảng trắng thừa vẫn tính là cùng một từ khóa.
- Ghi qua HTTP: khách không để lại vết; món của chính mình không được ghi; trang 2 của kết quả tìm kiếm không ghi lại.
- Gợi ý: gian hàng uy tín đứng trước khi bằng điểm; loại món đã xem, món hết hàng, món ngoài khoảng giá; gian hàng xem nhiều nhất đứng đầu.
- Người mới và khách nhận món bán chạy, rồi đến tin mới.
- Đồng thời: 2 tiến trình, mỗi tiến trình ghi 8 thao tác khác nhau xen kẽ, cuối cùng còn đúng 10 dòng.
- App.spec: stub thêm `ForYouSuggestions` để lệnh gọi kiểm tra kết nối vẫn là lệnh gọi API đầu tiên.

**DB dev:**
- mysqldump vào `.runtime/activity-backup.sql`.
- `CHECKSUM TABLE` trước và sau: chỉ thêm `user_activities` (0 dòng) và đổi `migrations`.
- Rollback 1 bước cho hash trùng khớp hoàn toàn với bản trước; sau đó migrate lại.

## Câu hỏi mở
- Trang chủ giờ có cả tab "Dành cho bạn" (dùng `product_views` và `search_logs`) lẫn khối "Gợi ý cho bạn" (dùng 10 thao tác). Có muốn gộp lại hoặc bỏ một trong hai không?
