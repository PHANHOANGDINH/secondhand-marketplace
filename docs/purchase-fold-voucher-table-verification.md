# Khung mua thu nhỏ khi cuộn, bảng mã không cuộn ngang — kiểm chứng

Ngày: 09/12/2026

## Yêu cầu
- Bảng mã giảm giá không phải cuộn ngang.
- Trang sản phẩm: khung mua (tên, giá, ghi chú voucher, tình trạng, danh mục, số lượng, nút mua, yêu thích,
  trả giá) càng cuộn càng nhỏ lại, đến cuối chỉ còn nút mua.

## Bảng mã (`VouchersView.vue`)
- Trước: 7 cột, CSS chung của bảng người bán/quản trị đặt cột đầu ≥ 210px và cột cuối ≥ 200px, hai cột
  "Mức giảm"/"Điều kiện" không xuống dòng → cuộn ngang ở 1280px.
- Nay 6 cột: Mã · Ưu đãi (mức giảm + "Đơn từ … · mỗi người n lượt") · Đã dùng (n / giới hạn + thanh nhỏ khi có
  giới hạn) · Thời gian (2 dòng "Từ …" / "Đến …") · Trạng thái · Thao tác. Bỏ chiều rộng tối thiểu chỉ cho bảng này.
- Đo `scrollWidth/clientWidth` của khung bảng: 968/968 ở 1280px, 725/725 ở 1024px. Điện thoại giữ dạng thẻ như cũ.

## Khung mua (`ProductView.vue`, `composables/usePurchaseFold.js`)
- Màn hình ≥ 992px: khung vẫn dính (sticky). Từ lúc khung bắt đầu dính, 240px cuộn tiếp theo đưa mức thu
  `--fold` từ 0 lên 1. Phần trên (tên, giá, ghi chú, tình trạng, danh mục) và phần dưới (yêu thích, trả giá)
  co chiều cao đều theo `--fold` (đo chiều cao thật bằng ResizeObserver) và mờ dần; nhãn "Số lượng" cũng co lại.
- Đang thu: hiện dần một dòng "tên · giá" ngay trên hàng nút; khi thu hết chỉ còn dòng đó và hàng
  số lượng / Thêm vào giỏ / Mua ngay. Phần đã thu hết bị ẩn khỏi Tab (visibility hidden).
- Bóng đổ dưới khung đậm dần theo mức thu, để tách khỏi nội dung cuộn bên dưới.
- Mức thu chỉ tính theo vị trí cột, không theo chiều cao khung, nên khung co lại không làm mức thu đổi theo.
- Dưới 992px giữ thanh mua cố định ở đáy như cũ, không thu.
- Ảnh chụp 1440px, sản phẩm thật "Cặp tạ tay 3kg bọc nhựa": cuộn 0 → khung đầy đủ (cao 538px);
  120 → 0,15; 400 → 1, khung còn 187px (gồm một thông báo do tài khoản giả của script chụp).

## Test
- `PurchaseFold.spec.js` (mới, 3): mức thu 0 khi chưa dính, 0,5 giữa đoạn, 1 khi qua hết, về 0 khi cuộn lên;
  đo chiều cao phần thu vào `--full`; màn hình hẹp luôn 0.
- `Vouchers.spec.js` giữ nguyên các kiểm tra số lượt dùng ("3 / 10", "3 / không giới hạn") và mức giảm.

## Kết quả
| Bước | Kết quả |
| --- | --- |
| vitest | 72 file, 671/671 pass |
| oxlint / eslint (không --fix) / build | 0 / 0 / OK |
| Backend | không đổi |

## Chưa kiểm
- Chưa thử trên Safari; `calc()` trong độ mờ màu bóng đổ cần trình duyệt mới (Chrome/Edge/Firefox/Safari 2023+).
