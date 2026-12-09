# AdminLTE cho mọi trang quản trị và người bán: kiểm chứng

Ngày: 2026-12-09.

## Phạm vi đã chốt với người dùng
- Áp dụng cho mọi mục trong menu trái của khu quản trị và khu người bán.
- Đổi khung trang và thêm ô đếm, nhưng chỉ dùng số mà API sẵn có trả về.
- Không đổi chức năng, không thêm API, không đụng backend.

## Cách làm
Phần lớn được đổi ở một vài chỗ dùng chung, không sửa từng trang:

1. **Đầu trang.**
   - `AdminShell` và `SellerShell` cung cấp tên khu qua `workspaceKey` (`src/components/lte/workspace.js`).
   - `PageHeader` nhận được tên khu thì hiện đầu trang kiểu AdminLTE (`LteContentHeader`): tiêu đề, mô tả, đường dẫn "Quản trị / Tên trang" hoặc "Kênh người bán / Tên trang", nút đặt bên phải.
   - Ngoài hai khu này, `PageHeader` giữ nguyên đầu trang của người mua. Các view dùng chung với người mua (Đơn hàng, Trả hàng, Thỏa thuận giá) vì vậy không đổi phía người mua.
2. **Card.**
   - `src/styles/workspace-lte.css` chỉ áp dụng bên trong `.admin-shell` và `.seller-shell`.
   - Panel, bảng và khung chi tiết có viền màu trên đầu và bóng nhẹ, giống card-outline của AdminLTE.
   - Thanh lọc (`admin-toolbar`, `seller-toolbar`, `FilterSheet`) có viền trên trung tính.
   - Tiêu đề panel thành dải đầu card có gạch ngăn.
3. **Ô đếm.**
   - `WorkspaceCounts` hiện một hàng info-box.
   - Số lấy từ API sẵn có: tổng quan admin (`getAdminDashboard`) hoặc việc cần xử lý của người bán (`getActionCenter`).
   - Hàng ô đếm chỉ hiện và chỉ gọi API khi nằm trong đúng khu. Nếu API lỗi thì ẩn, trang vẫn chạy bình thường.

## Ô đếm theo trang
| Trang | Ô | Liên kết |
|---|---|---|
| Người dùng | Tổng, Đang hoạt động | Không có (trang không đọc bộ lọc từ địa chỉ) |
| Gian hàng | Tổng, Đang hoạt động, Chờ duyệt (cũ) | Không có |
| Tin đăng | Tổng, Đang hoạt động, Cần xem xét | Không có |
| Đơn hàng (admin) | Tổng, Hoàn tất toàn bộ, Đã hủy toàn bộ | Không có |
| Đơn hàng (người bán) | Đơn cần xử lý | `?action_required=1` |
| Trả hàng (người bán) | Trả hàng cần xử lý | Không có |
| Thỏa thuận giá | Trả giá chờ trả lời | Không có |
| Tồn kho | Hết hàng, Sắp hết, Bị từ chối, Chờ duyệt | `?filter=…` (trang có theo dõi địa chỉ) |
| Đấu giá (người bán) | Sắp kết thúc, Đang diễn ra | `?ending_soon=1`, `?live_now=1` |
| Doanh thu sàn | 5 ô KPI đổi thành small-box. Lợi nhuận xanh khi ≥ 0, đỏ khi âm | Không có |
| Thu nhập | Phí cần nộp và Sàn cần chuyển đổi thành small-box. Khung "Cách tính" giữ nguyên | Không có |
| Mã giảm giá | 4 ô thống kê đổi thành info-box | Không có |

Các trang không có số sẵn chỉ đổi khung: Kháng nghị, Danh mục, Trả hàng (admin), Phiên đấu giá (admin), Đối soát, Đánh giá, Báo cáo, Gian hàng của tôi.

## Kiểm chứng
| Hạng mục | Kết quả |
|---|---|
| vitest toàn bộ | 678 test. Một lần chạy đạt hết; các lần khác 1 test hết giờ (Layout.spec), lần nào cũng là test khác |
| Layout.spec + Vouchers.spec chạy riêng | 15/15 PASS |
| Cùng bộ test trên HEAD, chưa có thay đổi này | 4 test hết giờ (Layout, Vouchers): sẵn có, do máy đang tải nặng |
| oxlint · eslint (không --fix) | 0 lỗi |
| `npm run build` | PASS |
| prettier | PASS cho file mới và các file vốn sạch. Các file vốn chưa format từ trước chỉ sửa tay đúng chỗ thêm |

Test mới trong `LteBlocks.spec.js`:
- `PageHeader` trong khu hiện đường dẫn và bỏ dòng eyebrow; ngoài khu giữ đầu trang người mua.
- `WorkspaceCounts` không gọi API khi ở ngoài khu; trong khu thì hiện số.
- Khi API lỗi, hàng ô đếm bị ẩn.

Test cũ của các trang (`Finance`, `Vouchers`, `AdminPhase11`, `SellerInventory`…) vẫn đạt mà không phải sửa: các `data-*` đều được giữ.

### Xem trực quan (Chrome headless, API giả lập)
- Màn 1440px, đã xem: Gian hàng, Tin đăng, Doanh thu sàn (khung), Tồn kho, Thu nhập (khung).
- Màn 390px, đã xem: Tồn kho. Ô đếm xếp 2 cột, đầu trang xếp dọc, không cuộn ngang.

## Còn mở
- Ba bảng (Người dùng, Gian hàng, Tin đăng) chưa đọc bộ lọc từ địa chỉ, nên ô đếm ở các trang này chưa bấm để lọc được. Muốn bấm được thì phải sửa các bảng đó.
