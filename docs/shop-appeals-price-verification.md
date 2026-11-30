# Khóa / mở lại gian hàng và gợi ý định giá — kiểm chứng

## Mục 4. Gian hàng bị khóa: sản phẩm "chưa bị khóa"
Hiện trạng đã kiểm: khi shop `SUSPENDED`, sản phẩm **đã** bị ẩn khỏi danh sách/giỏ/gợi ý/video (`ProductQuery::publicVisible`
yêu cầu shop công khai), checkout bị chặn (`OrderLocks::eligible`), phiên đấu giá bị hủy, người bán không sửa/đăng được
(`ProductPolicy::update`). Chỗ thiếu là **hiển thị**: `products.status` vẫn `ACTIVE` nên các trang quản lý vẫn ghi "Đang hoạt động".

Đã làm (không đổi trạng thái sản phẩm để mở lại thì mọi thứ trở về nguyên trạng):
- `ShopLockedBadge` "Bị khóa theo gian hàng" cạnh trạng thái tin ở Quản lý tin, Tồn kho người bán và Tin đăng (admin),
  dựa trên `shop_status` API đã trả sẵn.
- Banner trên Quản lý tin khi gian hàng bị khóa, dẫn tới trang gian hàng để xem lý do và gửi yêu cầu mở lại.

## Mục 5. Mở lại gian hàng (kháng nghị)
| Bước | Hành vi |
|---|---|
| Người bán | Trang Gian hàng hiện lý do khóa, các báo cáo vi phạm đã được xác nhận (shop + sản phẩm), lịch sử yêu cầu; form "Bạn đã khắc phục những gì?" (20–2000 ký tự) |
| Ràng buộc | Chỉ shop `SUSPENDED`; mỗi shop tối đa 1 yêu cầu `PENDING` (cột sinh `pending_shop_id` unique + khóa); bị từ chối thì chờ 24 giờ (`moderation.shop_appeal_cooldown_hours`) |
| Admin | `/admin/shop-appeals`: xem lý do khóa, lời giải trình; "Mở lại gian hàng" hoặc "Từ chối" kèm lý do bắt buộc |
| Mở lại | Gọi `ShopService::moderate` (`expected_status` SUSPENDED → ACTIVE): giữ nguyên kiểm tra chủ shop còn hoạt động, audit `shop.moderated`; shop đã đổi trạng thái → 409 và yêu cầu vẫn PENDING |
| Ghi nhận | Audit `shop.appeal_submitted`, `shop.appeal_approved/rejected`; thông báo `SHOP_APPEAL_RESULT` cho chủ shop sau commit |

Khóa: tài khoản → shop → yêu cầu (cùng thứ tự với `ShopService::moderate`). Migration `2026_11_29_100000_create_shop_appeals_table`.

## Mục 8. Gợi ý định giá (lớp thống kê, chưa dùng AI)
- `GET /seller/price-suggestion?category_id&condition&name&exclude_id` → khoảng giá p25–p75, trung vị, làm tròn 1.000 ₫.
- Dữ liệu: giá **đã bán thật** (phần đơn `COMPLETED` trong 12 tháng, bỏ món đã hoàn tiền) và giá đang rao (`ACTIVE`).
  Đủ ≥ 3 món đã bán thì chỉ dùng giá đã bán.
- Thu hẹp: cùng danh mục → từ khóa trong tên (bỏ từ thông dụng: bán, cũ, pass…) → cùng tình trạng; mỗi bước chỉ áp dụng khi
  còn ≥ 3 mẫu. Danh mục ít dữ liệu thì mở rộng sang danh mục cùng cha. Không đủ → trả `enough: false` và số mẫu.
- Form đăng tin: nút "Gợi ý giá từ sàn" dưới ô giá, hiện khoảng giá, cơ sở tính, ví dụ món tương tự; "Dùng giá …" điền trung vị.
- Lớp AI (đọc mô tả/ảnh, hỏi thêm, giải thích) để sau: cần API key và quyết định của chủ dự án; con số vẫn lấy từ lớp này.

## Migration DB dev
| Bước | Kết quả |
|---|---|
| Sao lưu | `.runtime/shop-appeals-backup.sql` ("Dump completed") |
| Snapshot | `.runtime/shop-appeals-snapshot-{before,after}.json`: 39/39 bảng cũ không đổi; `migrations` 41 → 42; thêm `shop_appeals` |
| Rollback | Trên `secondhand_marketplace_test`: `down()` xóa bảng, migrate lại thành công |

## Kiểm chứng
| Lệnh | Kết quả |
|---|---|
| `ShopAppealTest` + `PriceSuggestionTest` + `ReturnTest` + `CheckoutConcurrencyTest` | 27/27 đạt |
| `pint --test` | đạt (sau khi sắp lại import trong `routes/api.php`) |
| `vitest run` (PowerShell) | 623/623 (mới: `ShopAppeals.spec.js` 4, `PriceSuggestion.spec.js` 2) |
| `oxlint .` / `eslint .` (không --fix) | 0 lỗi |
| `vite build` | đạt |

## Giới hạn
- Chưa có khóa vĩnh viễn theo số lần vi phạm; chưa tự khóa shop khi đủ báo cáo (admin vẫn quyết định).
- Gợi ý giá phụ thuộc dữ liệu: DB dev ít đơn hoàn tất nên phần lớn danh mục sẽ báo "chưa đủ dữ liệu".
