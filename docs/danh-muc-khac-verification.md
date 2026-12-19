# Ô danh mục gõ để tìm và mục "Khác"

Ngày: 2026-12-19.

Yêu cầu (ảnh ô chọn danh mục khi đăng sản phẩm): "chỗ này cho thêm nhập và thêm 1 mục khác nếu không nằm trong các danh mục hiện có".

## Quyết định (đã hỏi)

| Câu hỏi | Chốt |
| --- | --- |
| Chọn "Khác" thì sao | Người bán gõ tên danh mục mong muốn. Sản phẩm vẫn được đăng và hiển thị trong "Khác". Admin gom các tên giống nhau, tạo danh mục mới (hoặc chọn danh mục có sẵn) và chuyển sản phẩm sang. |
| Vị trí "Khác" | Một danh mục gốc duy nhất, luôn nằm cuối danh sách. |

## Thay đổi backend

| Phần | Nội dung |
| --- | --- |
| Migration `2026_12_24_100000_add_other_category_and_suggestions` | Thêm `products.category_suggestion` (VARCHAR 80, có thể null) và danh mục gốc "Khác" (slug `khac`, ACTIVE). `down()` xóa cột; danh mục chỉ bị xóa khi không còn sản phẩm hay danh mục con nào dùng nó. |
| `CategorySuggestionService::apply` | Món trong "Khác" phải có tên đề xuất (gọn khoảng trắng, tối đa 80 ký tự), không có thì trả 422 `category_suggestion`. Món ở danh mục khác thì tên luôn là null. Áp dụng ở `ProductService::create` và `ProductService::update`. |
| `GET admin/categories/suggestions` | Gom theo tên (không phân biệt hoa thường), nhóm nhiều sản phẩm nhất đứng đầu. Mỗi nhóm có tên dùng nhiều nhất và 5 sản phẩm mẫu. Kèm số món "Khác" chưa ghi tên. |
| `POST admin/categories/suggestions/place` | Nhận `key`, `reason`, cùng `category_id` hoặc (`name`, `parent_id`). Tạo danh mục qua `CategoryService::save` (có audit `category.created`) hoặc kiểm tra danh mục có sẵn; không cho chọn "Khác". Khóa user → danh mục → sản phẩm, chuyển cả nhóm, xóa tên đề xuất, ghi audit `product.category_placed` cho từng món. Nhóm đã được xếp thì trả 409. Sau commit, mỗi người bán nhận thông báo `PRODUCT_CATEGORY_PLACED`. |
| Khác | `ManagedProductResource` trả `category_suggestion`; thêm cấu hình `marketplace.other_category_slug`. |

## Thay đổi frontend

| Phần | Nội dung |
| --- | --- |
| `CategoryPicker.vue` | Ô combobox (role="combobox", listbox, aria-activedescendant). Gõ để lọc không phân biệt dấu ("dien thoai" ra "Điện tử › Điện thoại"); dùng ↑ ↓ Enter Esc được và Enter không gửi form. Không có danh mục khớp thì có dòng "Không có danh mục này? Chọn Khác và ghi “…”". Rời ô mà chưa chọn thì trả lại danh mục đang chọn. |
| Trình soạn sản phẩm | Thay ô chọn cũ bằng `CategoryPicker`. Chọn "Khác" thì hiện ô bắt buộc "Tên danh mục bạn muốn" kèm lời giải thích. `category_suggestion` chỉ được gửi khi chọn "Khác", nên payload các trường hợp khác giữ nguyên. Bước xem lại ghi thêm "(đề xuất: …)". |
| `categoryOptions` | "Khác" luôn nằm cuối, đánh dấu `other: true`. |
| Admin › Danh mục | Thêm phần "Danh mục người bán đề xuất" (`CategorySuggestions.vue`): tạo danh mục mới (tên lấy sẵn từ đề xuất, chọn danh mục cha) hoặc chuyển vào danh mục có sẵn, có lý do. Xếp xong thì bảng danh mục tự tải lại. |
| Khác | Nhãn thông báo "Xem sản phẩm"; nhãn lỗi "Tên danh mục đề xuất". |

## Kiểm thử

| Bước | Kết quả |
| --- | --- |
| `CategorySuggestionTest` (mới, 2 test, 48 assertion) | PASS |
| Backend đầy đủ | 676/685 trong lần chạy đầu. 3 test đếm danh mục (CategoryManagement ×2, DemoSeeder) bị lệch vì giờ có thêm "Khác" và đã được sửa; chạy lại nhóm liên quan đạt 48/48. 5 lỗi ảnh "memory limit" (ShopLogo ×4, StockOnlyUpdate ×1) là lỗi cũ, chỉ gặp khi chạy cả bộ; chạy riêng thì đạt. |
| pint `--test` | PASS |
| Vitest | 727/727 PASS (80 file). Có thêm `CategoryPicker.spec.js` 7 test; ProductPhase6 và QuickListing được sửa để chọn danh mục bằng ô mới. |
| oxlint, eslint (không --fix), build | PASS |
| DB dev | mysqldump vào `.runtime/category-other-backup.sql`. Sau migrate có "Khác" id 154; rollback thì CHECKSUM và cột của `products` khớp bản trước; đã migrate lại. |

## Còn mở

- Admin vẫn ngừng kích hoạt hoặc đổi tên được "Khác" ở bảng danh mục. Nếu ngừng kích hoạt, các món trong đó sẽ bị ẩn. Chưa chặn việc này.
- Chưa xem trực tiếp trên trình duyệt; mới kiểm bằng test và build.
