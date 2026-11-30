# Thêm dữ liệu demo (2026-11-30): kiểm chứng

Yêu cầu chủ dự án: "xây dựng dữ liệu mẫu nhiều lên". Chỉ **thêm** vào DB dev, không sửa hay xóa dòng có sẵn,
giữ đúng cách làm của lần nhập 2026-11-03 ([real-demo-data-verification.md](real-demo-data-verification.md)).
Không dùng `db:seed`, `db:wipe`, `migrate:fresh`. Không đổi mã nguồn.

## Đã thêm
| Loại | Thêm | Tổng sau khi thêm |
| --- | ---: | ---: |
| Người bán mới, mỗi người một gian hàng (`@demo.passdi.local`) | 4 | 11 gian hàng (10 đang hoạt động) |
| Người mua mới, có địa chỉ minh họa | 5 | 8 người mua hư cấu, 20 tài khoản |
| Tin đăng, ảnh giấy phép mở chưa dùng ở lần trước | 55 | 96 tin, **71 đang hiển thị** (trước: 28) |
| Đơn hàng qua giỏ + thanh toán COD thật | 14 | 23 đơn: 12 hoàn tất, 3 đang giao, 2 đang xử lý, 1 đã xác nhận, 4 chờ xác nhận, 1 người mua hủy |
| Đánh giá sản phẩm / đánh giá gian hàng (đơn hoàn tất) | 7 / 5 | 8 / 6 |
| Đấu giá (1 đang chạy có 3 lượt trả giá, 1 mở ngày mai) | 2 | 7 phiên, 9 lượt |
| Thỏa thuận giá: chờ trả lời, người bán đề nghị lại, đã chốt, bị từ chối, lượt 3 | 5 | 5 |
| Cuộc chat / tin nhắn | 6 / 14 | 7 / 14 |
| Yêu thích, lượt xem, lịch sử tìm kiếm | 18, 80, 9 | |
| Voucher gian hàng `THUDUC50K`, `SACHHUE15` (qua `VoucherManagementService`) | 2 | 3 |

Gian hàng mới: Công Nghệ Cũ Thủ Đức (79), Góc Sách Cũ Huế (46), Bếp Cũ Nha Trang (56), Xe & Thể Thao Biên Hòa (75).
Tài khoản mới dùng cùng mật khẩu với các tài khoản hư cấu cũ. Đơn, đánh giá, đấu giá, thỏa thuận và chat đều đi qua
service thật (`CartService`, `CheckoutService`, `ShopOrderService`, `ReviewService`, `ShopReviewService`, `AuctionService`,
`PriceOfferService`, `MessagingService`), nên tiền do server tính, có khóa, audit và thông báo như thao tác thật.
Đơn cũ hơn được tạo bằng cách lùi đồng hồ ứng dụng (như lần trước); tin được đăng vài ngày trước ngày có đơn.

## Ảnh
- 55 ảnh Wikimedia Commons đã tải ở lần trước nhưng chưa dùng. Đã xem từng ảnh và chỉ chọn ảnh chụp rõ sản phẩm
  (bỏ biểu đồ, biển báo, ảnh người, bản vẽ).
- Ảnh được vẽ lại (≤ 1000 px, không còn siêu dữ liệu). Mỗi tin ghi "Tin minh họa cho đồ án…" và nguồn ảnh.
  Đã thêm 55 dòng vào [demo-data-credits.md](demo-data-credits.md).

## An toàn
| Bước | Kết quả |
| --- | --- |
| Diễn tập | Chép DB dev sang `secondhand_marketplace_test`, chạy script ở chế độ `test` (file ghi vào thư mục tạm): đạt, 2 lần |
| Chạy lại | Script dừng với "already added; nothing to do" |
| Sao lưu dev | `.runtime/real-demo-more/dev-before.sql` (mysqldump exit 0) |
| Snapshot | `.runtime/real-demo-more/dev-{before,after}.json`: so hash các dòng có từ trước, theo id |
| Dòng cũ thay đổi | Chỉ `carts.updated_at` của 3 người mua cũ (thêm vào giỏ khi đặt đơn). Mọi bảng khác: dòng cũ không đổi |
| Ảnh | 96/96 dòng ảnh có file |
| Thư và broadcast | Tắt trong lúc nhập (`MAIL_MAILER=array`, `BROADCAST_CONNECTION=null`) |

Script: `.runtime/real-demo-more/add-more.php` (thư mục `.runtime/` không commit), `snapshot.php` (chỉ đọc).

## Lưu ý
- Lần 2026-11-03 không tạo đánh giá. Lần này **có** 7 đánh giá sản phẩm và 5 đánh giá gian hàng của người mua hư cấu,
  gắn với đơn hoàn tất thật trong DB, để trang sản phẩm và gian hàng có nội dung. Muốn bỏ thì quản trị ẩn trong trang kiểm duyệt.
- Thỏa thuận giá theo giờ thật: "đã chốt" hết hạn sau 24 giờ, "chờ trả lời" sau 48 giờ (`offers:expire`).
- Đấu giá xe Cub kết thúc sau 9 ngày; phiên máy ảnh Canon mở sau 1 ngày.
- Docker backend chạy chậm (4–19 giây mỗi request, do thư mục mount từ Windows); dữ liệu kiểm bằng PHP Herd trên cùng DB.
