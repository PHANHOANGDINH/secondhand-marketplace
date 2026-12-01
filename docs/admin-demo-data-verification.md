# Dữ liệu mẫu cho trang quản trị và hai tài khoản trình bày (2026-12-01): kiểm chứng

Yêu cầu: dữ liệu mẫu dày lên; trang quản trị trường hợp nào cũng có. Hai tài khoản **phanhoangdinh106** (Dinh Phan, user 52,
gian hàng #154) và **Nguyễn Minh Anh** (user 1, gian hàng #1 Góc Táo Cũ) cũng phải có nhiều dữ liệu.

Chỉ **thêm** vào DB dev, giữ cách làm của [more-demo-data-verification.md](more-demo-data-verification.md):
- Không dùng `db:seed`, `db:wipe` hay `migrate:fresh`; không đổi mã nguồn.
- Mọi bước nghiệp vụ đi qua service thật: giỏ hàng, checkout, chuyển trạng thái đơn, trả hàng, đánh giá, báo cáo,
  kiểm duyệt, kháng nghị, voucher, thỏa thuận giá, đấu giá, tin nhắn, phí sàn.
  Vì vậy tiền do server tính, có khóa, audit và thông báo như thao tác thật.
- Sự kiện cũ hơn được tạo bằng cách lùi đồng hồ ứng dụng.

## Trang quản trị có đủ trường hợp
| Màn hình | Trạng thái có dữ liệu |
| --- | --- |
| Người dùng | ACTIVE 26, **SUSPENDED** 1 (Võ Thị Lan: báo cáo sai, đánh giá xúc phạm) |
| Gian hàng | ACTIVE, **PENDING** (Nhi Vintage: bị từ chối, sửa rồi gửi lại), **REJECTED** (Quân Phụ Kiện), **SUSPENDED** ×3 |
| Kháng nghị | APPROVED (có sẵn), **PENDING** (Tủ Đồ Hạnh), **REJECTED** (Sơn Đồ Điện) |
| Tin đăng | ACTIVE, SOLD, **DRAFT**, **HIDDEN** (người bán ẩn), **REJECTED** (giày nhái), **PENDING** ×2 (3 báo cáo tự ẩn; người bán xin mở lại) |
| Báo cáo | **PENDING** 6, **IN_REVIEW**, **RESOLVED** ×2, **DISMISSED**; đủ 3 loại PRODUCT, SHOP, VIDEO_COMMENT |
| Đánh giá | PUBLISHED, **HIDDEN** (ngôn từ xúc phạm) |
| Đơn hàng | PENDING, CONFIRMED, PROCESSING, SHIPPING, COMPLETED, CANCELLED (người bán và người mua hủy) |
| | Đơn hai gian hàng: một phần hoàn tất, một phần hủy; đơn dùng voucher sàn, voucher shop và giá đã thỏa thuận |
| Thanh toán | COD và ZaloPay: PAID, PENDING, **FAILED** (cổng từ chối; hết hạn), **CANCELLED**, **REFUNDED** |
| Đối soát | Tiền đến sau khi hủy đơn: 1 **chưa xử lý**, 1 **đã xử lý** (hoàn ngoài hệ thống) |
| Trả hàng | Đủ 8: REQUESTED, APPROVED, REJECTED, **DISPUTED** (chờ admin), RETURN_SHIPPING, RECEIVED, REFUNDED, CANCELLED |
| Đấu giá | SCHEDULED, LIVE, ENDED (Dinh Phan thắng), CANCELLED (do gian hàng bị khóa) |
| Thỏa thuận giá | Đủ 7: PENDING, COUNTERED, ACCEPTED, DECLINED, CANCELLED, EXPIRED, ORDERED |
| Voucher | Của sàn: đang chạy (`CHAOBANMOI`, `PASSDI1212`), đã hết hạn (`BLACKFRIDAY`), **tạm dừng** (`THU7VUI`) |
| | Của shop: `TAOCU100K` (Góc Táo Cũ), `SINHVIEN10` (Dinh Phan) |
| | Nhiệm vụ: 2 đang chạy, 1 tạm dừng; 10 mã thưởng đã trao |
| Doanh thu | Báo chuyển khoản phí sàn: **PENDING** (Nguyễn Minh Anh), CONFIRMED (Bến Nghé), REJECTED có lý do (Nhà Cũ Hà Nội) |
| | Sàn chuyển tiền ZaloPay cho Góc Táo Cũ (TO_SHOP); Dinh Phan còn được nhận 260.000 ₫ |
| | **Đồ Cũ Gò Vấp bị khóa vì nợ phí tháng 10** (`fees:enforce`) |
| Thông báo admin | Đủ 6 loại: báo cáo, tin cần duyệt, kháng nghị, khiếu nại trả hàng, đối soát thanh toán, báo chuyển phí sàn |

## Hai tài khoản trình bày
**Nguyễn Minh Anh** (Góc Táo Cũ):
- Thêm 9 tin; 12 đơn bán đủ trạng thái (một đơn ZaloPay) và 7 đơn mua (COD, ZaloPay đã trả, ZaloPay lỗi, tự hủy).
- Trả hàng: một yêu cầu chờ chị trả lời; một yêu cầu bị chị từ chối và người mua khiếu nại lên sàn.
- 5 thỏa thuận giá trên tin cũ: chờ trả lời, đã trả giá lại, đã chấp nhận, đã từ chối.
- Đấu giá: một phiên đang chạy có 3 lượt giá, một phiên đã kết thúc.
- Voucher shop, nhiệm vụ shop, voucher đã lưu, tin nhắn, yêu thích. Có 42 thông báo.
- Phí sàn còn nợ 330.000 ₫, đã báo chuyển khoản và đang chờ admin xác nhận.

**Dinh Phan** (gian hàng #154):
- 8 tin, trong đó có một tin nháp; 10 đơn bán và 6 đơn mua.
- Trả hàng: đã chấp nhận, đang gửi trả, đã nhận lại, đã hoàn tiền, bị từ chối, người mua tự hủy.
- Thắng phiên đấu giá Galaxy S20 FE; có một phiên đấu giá đàn organ mở ngày mai.
- Giá đã thỏa thuận được đặt thành đơn; một đơn bị đối soát chưa xử lý; một đơn ZaloPay hết hạn.
- Có 39 thông báo.
- Tên gian hàng có sẵn ("tvu-student-project-portal", mô tả "huhu") **không đổi**, vì là dữ liệu bạn đã tạo.

Có thêm 5 người bán và 2 người mua hư cấu (`@demo.passdi.local`), dùng chung mật khẩu với các tài khoản hư cấu cũ.

## Ảnh
- Dùng 32 ảnh Wikimedia Commons đã tải từ trước nhưng chưa dùng. Trước khi chọn, mình xem 73 ảnh còn lại trên bảng ghép
  (`.runtime/admin-demo/sheet*.jpg`).
- Bỏ ảnh biểu đồ, bản vẽ, biển báo và ảnh có người. Ảnh được vẽ lại (≤ 1000 px, không siêu dữ liệu); mỗi tin ghi nguồn.
- Đã thêm 32 dòng vào [demo-data-credits.md](demo-data-credits.md).

## An toàn
| Bước | Kết quả |
| --- | --- |
| Diễn tập | Chép DB dev sang `secondhand_marketplace_test`, chạy chế độ `test` (file ghi vào thư mục tạm). Sửa đến khi chạy trọn, rồi chạy lại trên bản chép mới |
| Chạy lại | Script dừng với "already added; nothing to do" |
| Sao lưu dev | `.runtime/admin-demo/dev-before.sql` (mysqldump exit 0, "Dump completed") |
| Snapshot | `.runtime/admin-demo/dev-{before,after}.json`, so hash các dòng có từ trước theo id |
| Dòng cũ thay đổi | `carts`: thời điểm cập nhật giỏ của người mua khi thêm hàng (như lần trước). `payments` #256: do scheduler `zalopay:reconcile`. Mọi bảng khác: dòng cũ không đổi |
| Ảnh | 128/128 dòng ảnh có file |
| ZaloPay | Không gọi mạng thật: tạo đơn và tra cứu được giả lập (`Http::fake`); tiền về qua callback có chữ ký `key2` thật của service |
| Thư, broadcast | Tắt trong lúc nhập |

Script nằm ở `.runtime/admin-demo/add-admin-cases.php` (thư mục `.runtime/` không commit).

## Chưa có / lưu ý
- Thỏa thuận "đã chấp nhận" giữ hàng 24 giờ; phiên đấu giá Canon kết thúc sau 5 ngày; phiên đàn organ mở ngày mai.
- Nhắc nộp phí bắt đầu từ ngày 7/12. Những gian hàng còn nợ phí tháng 11 (gồm Góc Táo Cũ nếu admin chưa xác nhận khoản
  đang chờ) sẽ bị khóa từ ngày 11/12.

## Video (thêm theo yêu cầu, cùng ngày)
- 3 video giấy phép mở từ Wikimedia Commons (WebM, 5–13 MB, CC BY-SA 4.0). Mình xem khung hình trước khi chọn: chỉ thấy
  sản phẩm và tay người dùng, không lộ mặt. Mỗi video thành một tin mới, ảnh tin là khung hình của chính video đó.
  - Nguyễn Minh Anh: "Bàn phím cơ 68 phím đèn RGB".
  - Dinh Phan: "Máy đánh chữ Olivetti Lettera 22" và "Đàn organ điện tử vỏ gỗ đời cũ".
- Upload qua `ProductVideoService` (đúng kiểm tra định dạng WebM của hệ thống).
- 9 bình luận: hỏi đáp giữa người mua và người bán.
  - Một bình luận spam bị chủ shop báo cáo: **PENDING**, chờ admin.
  - Một bình luận xúc phạm bị báo cáo: admin xem xét, **ẩn** bình luận rồi đánh dấu **RESOLVED**.
- An toàn: sao lưu `.runtime/admin-demo/dev-before-videos.sql`, diễn tập trên bản chép, snapshot trước/sau.
  Chỉ thêm dòng, không dòng cũ nào đổi. Site đang chạy phát được video (200, `video/webm`).
- Script `.runtime/admin-demo/add-videos.php`. Nguồn video đã ghi vào [demo-data-credits.md](demo-data-credits.md).
