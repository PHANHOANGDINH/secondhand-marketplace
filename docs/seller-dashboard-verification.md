# Thiết kế lại trang Tổng quan người bán — kiểm chứng

Ngày: 2026-12-09 · Trang: `/seller/dashboard`

## Yêu cầu
Người dùng chưa ưng trang tổng quan vì bốn điểm:
- bố cục rời rạc, nhàm;
- khó dùng trên điện thoại;
- thiếu việc cần làm;
- thiếu biểu đồ và xu hướng.

Không thêm mục "Cách hoạt động" vào trang admin.

## Thay đổi

### Backend
`SellerInventoryService::summary()` có thêm hai số đếm cho khung "Cần xử lý":
- `returns_requiring_action` đếm yêu cầu trả hàng:
  - ở trạng thái REQUESTED hoặc RETURN_SHIPPING;
  - hoặc ở trạng thái RECEIVED với đơn COD, vì khi đó người bán tự hoàn tiền.
- `offers_requiring_action` đếm trả giá PENDING còn hạn.

Chỉ có truy vấn đọc, không có migration. Ngân sách truy vấn của action center (≤ 8) vẫn đạt.

### Frontend
- **SellerActionCenter.vue**:
  - 9 ô việc, việc cần làm xếp trước. Ô có số > 0 được tô nổi (`is-hot`), ô bằng 0 nhạt đi.
  - Thêm câu tóm tắt "N việc đang chờ bạn".
  - Có thêm hai liên kết mới: Trả hàng và Trả giá.
- **SellerDashboardView.vue**:
  - Đầu trang hiện tên gian hàng và trạng thái.
  - Chọn kỳ bằng nút: 7 ngày / 30 ngày / Tháng này / Tùy chọn.
  - Bốn thẻ KPI: doanh thu, đơn hoàn tất, đơn mới, tỉ lệ hủy. Mỗi thẻ so với kỳ liền trước bằng mũi tên ↑ hoặc ↓:
    - doanh thu và số đơn tính theo %;
    - tỉ lệ hủy tính theo điểm %, và khi tăng thì tô màu xấu.
  - Lưới gồm:
    - biểu đồ doanh thu;
    - thanh trạng thái đơn (chồng màu) kèm chú thích;
    - sản phẩm hiện tại;
    - đơn mới nhất.
  - Nếu tải kỳ trước lỗi, trang vẫn hiển thị và chỉ bỏ phần so sánh.
- **RevenueChart.vue**:
  - Nhãn trục ngày rút gọn thành `dd/mm`, nhãn trục tháng thành `mm/yyyy`.
  - Nhãn không nghiêng nên vừa màn hình điện thoại.
  - Áp dụng cho cả trang admin.
- **Mobile (< 576px)**:
  - Bốn nút chọn kỳ chia đều một hàng, không cuộn ngang.
  - Ô chọn "Theo ngày" xuống dưới tiêu đề biểu đồ.

## Kiểm chứng
| Hạng mục | Kết quả |
|---|---|
| vitest (toàn bộ) | 672/672 PASS |
| oxlint · eslint (không --fix) | 0 lỗi |
| `npm run build` | PASS |
| prettier (các file đã sửa) | PASS |
| pint --test | PASS |
| Backend lọc: SellerInventory, AdminActionCenter, SellerDashboard, ReturnRequest, PriceOffer | 55/55 PASS, 699 assertion |

Đã chạy một phần bộ test backend, không chạy toàn bộ (mất khoảng 42 phút). Thay đổi backend chỉ có ở `SellerInventoryService::summary()`.

### Test mới hoặc đã sửa
- `SellerInventoryTest::test_returns_and_price_offers_waiting_on_the_seller_are_counted` kiểm tra:
  - trả hàng = 3: REQUESTED, RETURN_SHIPPING, và RECEIVED với COD. RECEIVED trả qua ZaloPay, APPROVED, DISPUTED và REFUNDED không được tính; yêu cầu trả hàng của gian hàng khác cũng không được tính.
  - trả giá = 1: trả giá PENDING đã hết hạn và trả giá COUNTERED không được tính.
- `SellerDashboardPhase10.spec.js`:
  - dòng khoảng ngày có thêm "so với …";
  - các mũi tên ↑ 25%, ↓ 50%, "Không đổi" và ↑ 10 điểm %;
  - trang vẫn hiển thị khi tải kỳ trước lỗi.
- `SellerInventory.spec.js`: kiểm tra 9 liên kết, "12 việc đang chờ bạn" và các lớp is-hot / is-zero.

### Xem trực quan (Chrome headless, dữ liệu giả)
- Màn 1440px:
  - các ô việc, KPI, biểu đồ và thanh trạng thái hiển thị đủ;
  - chấm màu CONFIRMED/PROCESSING đã hiện, sau khi sửa `rgba(var(--primary-rgb), …)`.
- Màn 390px:
  - `scrollWidth` = 390, không tràn ngang;
  - nút chọn kỳ vừa một hàng;
  - trục biểu đồ đọc được.

## Còn mở
- Phần so sánh gọi API dashboard thêm một lần cho kỳ trước. Có thể gộp vào một API sau này, nếu cần.
