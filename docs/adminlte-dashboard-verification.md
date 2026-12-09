# Bố cục AdminLTE 4 cho trang tổng quan: kiểm chứng

Ngày: 2026-12-09. Trang: `/seller/dashboard`, `/admin/dashboard`.

## Phạm vi đã chốt với người dùng
- Áp dụng cho cả trang Tổng quan quản trị và trang Tổng quan người bán.
- Chỉ đổi phần nội dung. Thanh trên cùng và menu bên trái giữ nguyên.
- Giữ màu Passdi (đỏ rượu, kem), chạy được ở cả chế độ sáng và tối.
- Tự viết lại các khối, **không** cài gói `admin-lte`. Không có thư viện mới.

## Khối dùng chung (`src/components/lte/`, `src/styles/lte.css`)
| Khối | AdminLTE 4 | Ghi chú |
|---|---|---|
| `LteContentHeader` | content-header | Tiêu đề và thông tin phụ bên trái; đường dẫn (breadcrumb) và nút bên phải. Đường dẫn là chữ thường, không có liên kết. |
| `LteSmallBox` | small-box | Số lớn, nhãn, biểu tượng mờ, chân có liên kết. `valueAttrs` gắn `data-*` vào ô số. Trên điện thoại ẩn biểu tượng, như AdminLTE. |
| `LteInfoBox` | info-box | Ô biểu tượng màu bên trái, nhãn và số bên phải. Có `to` thì là liên kết. |
| `LteCard` | card card-outline | Viền màu trên đầu, tiêu đề và mô tả, chỗ đặt công cụ, nút thu gọn (`aria-expanded`, `aria-controls`), chân card. |
| `lte.css` | progress-group, table, tones | Chỉ có class `lte-*`, nên không đụng trang khác. Các tông màu: primary, success, warning, danger, dark, muted. |

## Trang người bán
1. Đầu trang: tên gian hàng, trạng thái, đường dẫn "Kênh người bán / Tổng quan".
2. Chọn kỳ bằng một nhóm nút liền nhau, kèm dòng khoảng ngày "so với" kỳ trước.
3. Bốn small-box:
   - Doanh thu (đỏ rượu), Đơn hoàn tất (xanh), Đơn mới (vàng), Tỉ lệ hủy (đỏ).
   - Mỗi ô có chip ↑/↓ so với kỳ trước.
   - Chân ô dẫn tới danh sách đơn, lọc sẵn theo `status` nếu cần.
4. Card "Cần xử lý" gồm 9 info-box. Ô có việc dùng màu theo mức độ, ô bằng 0 nhạt đi. Nút "Làm mới" và nút thu gọn nằm trên đầu card.
5. Lưới 2/3 + 1/3:
   - Bên trái: card biểu đồ doanh thu (ô chọn ngày/tháng đặt trong phần công cụ) và card "Đơn mới nhất" dạng bảng.
   - Bên phải: card trạng thái đơn dạng thanh tiến độ (số/tổng) và card sản phẩm gồm 4 info-box.

## Trang admin
1. Đầu trang: mô tả "toàn thời gian", đường dẫn và nút "Tải lại".
2. Bốn small-box: người dùng, gian hàng, sản phẩm, đơn mua. Mỗi ô dẫn tới danh sách tương ứng.
3. Bên trái: card doanh thu (tổng tiền lớn, biểu đồ 6 tháng, chú thích ở chân card) và card 5 đơn mới nhất dạng bảng.
4. Bên phải:
   - 2 info-box cần xem xét: tin chờ duyệt (`/admin/products?status=PENDING`) và gian hàng chờ duyệt (`?status=PENDING`).
   - Card "Tình trạng hoạt động": thanh tiến độ phần hoạt động trên tổng, cho người dùng, gian hàng, sản phẩm, đơn hoàn tất và đơn hủy.
   - Card 5 người dùng mới nhất, có avatar chữ cái đầu.

## Thay đổi khác
- `RevenueChart` (đã sửa trong commit trước, 54b0e09, không đổi ở đây):
  - Nhãn ngày thành `dd/mm`, nhãn tháng thành `mm/yyyy`, không nghiêng.
  - Nhãn đọc từ chính biểu đồ nên đúng sau khi đổi kỳ.
  - Trang admin vẫn dùng nhãn `T9/2026` có sẵn.
- `seller.css` và `admin.css` có một quy tắc chung tô màu `[data-total-revenue]`. Quy tắc này làm số doanh thu trong small-box biến mất, nên `LteSmallBox` dùng selector mạnh hơn để đè lại.

## Kiểm chứng
| Hạng mục | Kết quả |
|---|---|
| vitest toàn bộ | 675/675 PASS (672 cũ + 3 mới trong `LteBlocks.spec.js`) |
| oxlint · eslint (không --fix) | 0 lỗi |
| `npm run build` | PASS |
| prettier (các file đã sửa và file mới) | PASS |
| Backend | Không thay đổi |

- Test cũ của hai trang (`AdminPhase11`, `SellerDashboardPhase10`, `SellerInventory`) vẫn đạt mà không phải sửa: các `data-*`, chữ và liên kết đều giữ nguyên.
- `LteBlocks.spec.js` kiểm tra:
  - card thu gọn và mở lại (`aria-expanded`, nhãn nút, nội dung bị ẩn);
  - card không có nút thu gọn khi tắt;
  - small-box gắn tông màu và thuộc tính lên ô số.

### Xem trực quan (Chrome headless, dữ liệu giả)
- 1440px, người bán và admin: small-box, card, thanh tiến độ và bảng hiển thị đủ, không cuộn ngang (`scrollWidth` = 1425).
- 390px, người bán và admin:
  - `scrollWidth` = 390;
  - 4 nút chọn kỳ nằm một hàng;
  - small-box xếp 2 cột, số doanh thu nằm gọn một dòng;
  - bảng đơn 3 cột (ẩn cột người mua), mã đơn không bị ngắt dòng;
  - nút thu gọn nằm cạnh tiêu đề card.

- Chế độ tối, 1440px, trang người bán: small-box giữ màu đặc, card và info-box theo nền tối.
  - Số doanh thu dài nằm đè lên biểu tượng mờ. Đây cũng là cách AdminLTE hiển thị: biểu tượng chỉ để trang trí và nằm dưới chữ.

## Còn mở
- Không có.
