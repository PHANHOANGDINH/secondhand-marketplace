# Admin không xem doanh thu gian hàng, bỏ mục Trang chủ, ghi tên người thiết kế: kiểm chứng

Ngày: 2026-12-17.

## Yêu cầu đã chốt với người dùng
1. Admin không được xem doanh thu của các gian hàng. Chặn ở cả API lẫn giao diện; admin chỉ còn thấy phần của sàn.
2. Bỏ hẳn mục "Trang chủ" trên thanh menu đầu trang chủ. Bấm logo vẫn về trang chủ.
3. Thêm "Designed by PHAN HOANG DINH" dưới chân trang.

## 1. Chặn doanh thu gian hàng với admin

### Backend (API chỉ đọc, không có migration)
| Endpoint | Trước | Sau |
|---|---|---|
| `GET /admin/dashboard` | `total_revenue`, `revenue_by_month` (tổng tiền hàng các đơn hoàn tất của mọi gian hàng) | `platform_fee`, `platform_fee_by_month`: tổng `commission` của các dòng sổ ORDER, chia theo tháng giờ Việt Nam (UTC+7). Mỗi dòng có `revenue` = phí, `completed_orders` = số đơn đã tính phí |
| `GET /admin/finance` | có `gross`, `refunds`, `shops[].balance` | bỏ cả ba trường; câu truy vấn không còn cộng `gross`/`refunds`. Giữ số đơn, phí, sàn bù mã, lợi nhuận, `fee_owed`, `payout_owed` |
| `GET /admin/finance/shops/{shop}` | `balance`, các dòng sổ đầy đủ (`gross`, `refunds`, `amount`) | bỏ `balance`. Dòng sổ dùng `AdminLedgerEntryResource`: dòng ORDER chỉ có mã đơn, cách thanh toán, phí, sàn bù mã; `amount` = null. Dòng PAYMENT giữ `amount`, mã chuyển khoản, ghi chú |
| `POST /admin/finance/shops/{shop}/payments` | trả `balance` | trả `fee_owed`, `payout_owed` |

- Bỏ hàm `position()` không còn ai dùng.
- API phía người bán (`/seller/finance`, `/seller/dashboard`) giữ nguyên: người bán vẫn xem đủ doanh thu của chính mình.

### Frontend
- Tổng quan admin:
  - Card "Doanh thu hàng hóa đã hoàn tất" đổi thành "Phí sàn thu được" (tổng toàn thời gian và biểu đồ 6 tháng).
  - Chú thích "Doanh thu hàng hóa thuộc về từng gian hàng nên không hiển thị cho quản trị viên".
  - Có liên kết "Xem Doanh thu sàn".
- Doanh thu sàn:
  - Bỏ ô "Doanh thu gian hàng".
  - Chi tiết gian hàng đổi thành "Lịch sử phí sàn và chuyển khoản". `LedgerTable` có chế độ `admin`: bỏ cột Doanh thu, cột cuối là Chuyển khoản.
  - Vẫn ghi nhận được chuyển khoản và duyệt được báo chuyển.
- `RevenueChart` có thêm nhãn tùy chỉnh (`amount-label`, `count-label`, `chart-label`). Mặc định giữ nguyên nhãn cũ cho người bán.

### Phần chưa chặn
Admin vẫn thấy tổng tiền của từng đơn ở trang Đơn hàng, để xử lý tranh chấp và hỗ trợ. Đây là dữ liệu đơn, không phải báo cáo doanh thu gian hàng, nên chưa đụng tới.

## 2. Bỏ mục Trang chủ
- Bỏ khỏi `directoryLinks` trong `DefaultLayout.vue`. Bỏ luôn class `is-current` và `aria-current`, vì sau khi bỏ mục này chúng không còn dùng.
- Thanh tab dưới cùng trên điện thoại và menu ngăn kéo vẫn giữ "Trang chủ". Người dùng chỉ chỉ ra thanh menu trên máy tính.

## 3. Designed by PHAN HOANG DINH
- Thêm `DesignCredit.vue` vào:
  - chân trang chung (`SiteFooter`), canh phải hàng ©;
  - cuối vùng nội dung của khu admin và khu người bán. Hai khu này không có chân trang chung, nên thêm dòng riêng ở giữa, có gạch trên.

## Kiểm chứng
| Hạng mục | Kết quả |
|---|---|
| PHP Herd 8.4.25, Composer 2.10.2 | chạy được |
| Backend: AdminPhase11Test, CommissionTest, PlatformFeeTest | 26/26 PASS, 353 assertion |
| pint --test | PASS |
| vitest toàn bộ | 678/678 PASS |
| oxlint · eslint (không --fix) | 0 lỗi |
| `npm run build` | PASS |

- Backend chỉ chạy các file test có gọi tới các endpoint đã sửa, không chạy toàn bộ bộ test (khoảng 42 phút).
- Test backend mới hoặc đã sửa:
  - dashboard không còn `total_revenue` hay `revenue_by_month`;
  - `platform_fee` cộng chính xác số lớn và bỏ qua dòng chuyển khoản;
  - chia tháng theo giờ Việt Nam, giữ cả tháng trống;
  - các API tài chính của admin không còn `gross`, `refunds`, `balance`; dòng ORDER có `amount` = null.
- Test frontend đã sửa: AdminPhase11.spec (phí sàn, không còn doanh thu hàng hóa, có liên kết), Finance.spec (không còn ô doanh thu gian hàng, bảng sổ ở chế độ admin), Layout.spec (menu không có Trang chủ, chân trang có dòng ghi tên), AdminUI.spec (khu admin có dòng ghi tên).
- Chưa chụp màn hình lần này: công cụ chụp nằm trong thư mục tạm và đã bị dọn khi máy khởi động lại.
