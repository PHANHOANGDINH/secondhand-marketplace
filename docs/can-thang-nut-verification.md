# Căn thẳng nút và ô nhập

Ngày: 2026-12-21.

Yêu cầu: nút "Lọc / Tải lại" bị lệch so với ô bên cạnh; tìm các chỗ tương tự và sửa hết.

## Nguyên nhân

- Nhãn trong `.admin-toolbar` có lề dưới 8 px, nút thì không, nên nút tụt xuống 8 px.
- `IconButton` cao 40–42 px, trong khi ô nhập và nút thường cao 44 px (`--control-height`).

## Thay đổi

| Chỗ | Nội dung |
| --- | --- |
| `IconButton.vue` | Cao 44 px như ô nhập; cỡ `btn-sm` giữ 40 px. Nút không còn bị ô bên cạnh bóp hẹp. |
| Bộ lọc admin | Bỏ lề dưới của nhãn; các hàng cách nhau 16 px. |
| Bộ lọc người bán (tồn kho, đơn hàng) | Ô không có nhãn không còn bị đẩy xuống. |
| Đấu giá của người bán | Nút "Áp dụng" nằm cùng hàng với ô chọn, trước đây bị rớt xuống dòng. |
| Giỏ hàng | Nút xóa cùng cỡ và thẳng hàng với "Cập nhật". |
| Thỏa thuận giá | Nút tải lại cao bằng hai nút chọn. |
| Thanh đầu trang | Chuông, tin nhắn, đăng xuất, menu cao bằng nhau; trên điện thoại biểu tượng nằm giữa ô. |

## Kiểm thử

| Bước | Kết quả |
| --- | --- |
| Đo trên Chrome, 44 trang × 4 cỡ (1440, 768, 390, 360 px) | Không còn nút hay ô cạnh nhau bị lệch từ 1 px, trừ các chỗ chủ ý dưới đây. Không tràn ngang. |
| Vitest | 727/727 PASS (80 file) |
| oxlint, eslint (không --fix), build | PASS |
| Backend | Không đổi, không chạy test |

Chủ ý giữ: nút tăng/giảm nằm trong ô giá, nút đóng bong bóng Passi, nút chọn khu vực nằm trong ô tìm kiếm.

## Giới hạn

- Đo bằng API giả nên nhiều danh sách trống; các nút trong dòng dữ liệu và trong hộp thoại chưa được đo.
