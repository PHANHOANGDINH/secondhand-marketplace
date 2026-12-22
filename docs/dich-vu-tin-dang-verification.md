# Phase 2 – Dịch vụ tin đăng: kiểm chứng

Đăng tin và bán hàng miễn phí. Sàn có doanh thu khi người bán tự chọn mua dịch vụ. Giá, số ngày, số lần đẩy và quyền lợi của
mọi gói nằm trong CSDL, không viết cứng trong mã (quản trị viên sửa ở Phase 3).

## CSDL (chỉ thêm)

| Migration | Nội dung |
|---|---|
| `2026_12_26_100000` | `service_packages` (xóa mềm, CHECK giá > 0 và số ngày, số lần đẩy hợp loại), `service_payments` (một lượt ZaloPay), `service_purchases` (`snapshot` JSON tên, giá, quyền lợi lúc mua), `listing_boosts` (một lượt mua cho đúng một dịch vụ: `service_purchase_id` duy nhất), `products.bumped_at` và chỉ mục, `shops.cover_path` và `introduction`, `product_daily_stats`, loại lời mời `service_bump` |
| `2026_12_26_100100` | 6 gói đầu theo giá đã chốt: BUMP_1 10.000, BUMP_3 25.000, PRIORITY_3 30.000, PRIORITY_7 60.000, HIGHLIGHT_7 50.000, PRO_30 199.000 ₫. `down()` xóa đúng các mã đó (trừ gói đã có người mua) |

Có bảng `service_payments` riêng vì bảng `payments` gắn với đơn hàng.

## Mua dịch vụ

Chọn tin, chọn gói, thanh toán ZaloPay sandbox. Máy chủ tính lại giá từ gói, gửi kèm `expected_price` (gói đổi giá thì trả 409).
Dịch vụ chỉ bật khi callback hợp lệ: đúng chữ ký, số tiền, tài khoản, trong giao dịch có khóa dòng. Callback lặp lại trả 2 và
không bật thêm. Nếu người bán đóng trang, việc hỏi lại sau khi quay về hoặc `zalopay:reconcile` cũng bật dịch vụ. Tiền về sau
khi lượt mua đã bị coi là thất bại thì dịch vụ vẫn được bật. Mỗi lần bật đều ghi nhật ký `service.paid` và báo cho người bán.

## Quyền lợi

| Loại | Thực hiện |
|---|---|
| BUMP | Đưa tin lên đầu danh mục ngay. Gói nhiều lần: `services:run` chạy mỗi phút, đẩy khi tới `next_bump_at`, mỗi lần một dòng nhật ký. Máy dừng nhiều ngày thì cũng chỉ đẩy một lần, không bù dồn. Tin chưa hiển thị thì giữ lượt đẩy tới khi hiển thị |
| PRIORITY | Vùng "Tin ưu tiên" ở đầu danh sách và kết quả tìm kiếm, vẫn theo đúng bộ lọc. Nhãn "Ưu tiên" |
| HIGHLIGHT | Thẻ có khung, ảnh lớn hơn, nhãn "Nổi bật" |
| PRO_SHOP | Nhãn "Cửa hàng Pro", trang gian hàng có ảnh bìa 3:1 và phần giới thiệu, báo cáo lượt xem và lượt nhấp theo tin (7/30/90 ngày) |

Thứ tự mặc định: tin ưu tiên còn hạn, rồi lần đẩy gần nhất (`bumped_at`), rồi ngày đăng. Khi người xem chọn cách sắp xếp khác
(giá, đánh giá…), chỉ vùng ưu tiên giữ vị trí đầu. Mua lại cùng loại dịch vụ thì dịch vụ mới chạy nối tiếp dịch vụ đang chạy.

## Chế tài

Gian hàng đang bị "Giảm đề xuất", "Ẩn", "Khóa" hoặc tạm đình chỉ không mua được (409, kèm lý do). Dịch vụ đang chạy chuyển sang
PAUSED, giữ thời gian còn lại, và chạy tiếp khi hết chế tài. Cảnh cáo và gỡ huy hiệu không làm dừng dịch vụ.

## Trang "Dịch vụ của tôi" (`/seller/services`)

Dịch vụ đang chạy, lịch đẩy, lịch sử mua (theo bản chụp lúc mua), hiệu quả: trung bình lượt xem, lượt nhấp mỗi ngày trong 7 ngày
trước và từ khi chạy. Mỗi khách được tính một lượt trong 30 phút, không tính chủ gian hàng, CSDL chỉ lưu tổng theo ngày.
"Quản lý tin" có nút "Đẩy tin" dẫn thẳng tới tin đó.

## Passi

`assistant:services` chạy 10:00 hằng ngày. Điều kiện: tin hiển thị từ 7 ngày, dưới 10 lượt xem trong 7 ngày (chỉ khi đã có đủ
7 ngày số liệu), không có dịch vụ đang chạy, gian hàng không bị giảm đề xuất. Mỗi người bán nhận tối đa một lời mời trong 7 ngày,
và lời mời vẫn qua các giới hạn chống làm phiền sẵn có (công tắc tài khoản, thời gian nghỉ, chống gửi trùng).

## DB dev

Sao lưu `.runtime/p2-dev-backup.sql`. Migration được chạy thử trên CSDL test trước (migrate, rollback, migrate).
Trên DB dev, migrate rồi rollback: 55 bảng và 72 CHECK khớp với trước. Migrate lại: chỉ thêm 5 bảng, 3 CHECK, đổi `migrations`,
`products`, `shops` (cột mới).

## Kiểm chứng

| Kiểm tra | Kết quả |
|---|---|
| Backend, trọn bộ, 3 tiến trình nối tiếp | 702/702 qua (348 + 295 + 59 lớp dựng lại CSDL mỗi test), 8527 assertion |
| `ListingServicesTest` | 21/21 |
| Pint | qua |
| Vitest | 729/729, 80 tệp (sửa 2 test cũ: lối tắt "Dịch vụ" ở Quản lý tin, tiêu đề trang `seller-services`) |
| oxlint, eslint (không --fix), build | qua |
| Ảnh chụp 1440 và điện thoại | trang Dịch vụ của tôi, danh sách có vùng Tin ưu tiên, trang cửa hàng Pro; không tràn ngang |

## Câu hỏi còn mở

1. Thứ tự "lần đẩy gần nhất rồi ngày đăng" theo đúng yêu cầu: tin đẩy 5 ngày trước vẫn đứng trên tin mới đăng hôm nay mà không mua
   dịch vụ. Có cần cho lần đẩy hết tác dụng sau một số ngày không?
2. Trạng thái REFUNDED có trong bảng nhưng chưa có luồng hoàn tiền dịch vụ. Hoàn tiền thì thu hồi dịch vụ ngay hay để chạy hết?
3. Sàn chưa giới hạn số tin đăng, nên Cửa hàng Pro chưa có quyền lợi "đăng nhiều tin hơn".
