# Phase D: trả hàng chỉ giữa hai bên, tố cáo gian hàng và chế tài do admin quyết định

Ngày: 2026-12-17.

## Quyết định (đã hỏi)

- Đơn DISPUTED cũ quay về người bán: người bán vẫn đồng ý hoặc từ chối được, người mua vẫn hủy được.
- Mọi chế tài trừ Cảnh cáo được kháng nghị một lần. Kháng nghị được chấp nhận thì chế tài được gỡ.
- Đơn ZaloPay: người bán tự chuyển khoản hoàn tiền.
  - Người mua nhập tài khoản nhận tiền (như đơn COD).
  - Người bán bấm "Đã hoàn tiền" và nhập mã giao dịch.
  - Khi chốt sổ, sàn trả lại người bán khoản đã hoàn (sàn vẫn giữ tiền người mua đã trả).
  - Phí sàn vẫn tính trên doanh thu sau khi trừ khoản hoàn.
  - Các lần hoàn cũ do admin thực hiện (`refund_paid_by` null) giữ cách tính cũ.

## Dữ liệu

Migration `2026_12_20_100000_add_shop_sanctions_and_report_context`. Chỉ thêm, không xóa gì:

- Bảng mới `shop_sanctions`:
  - Cột `type`: WARNING, DEMOTE, REMOVE_BADGE, HIDE hoặc LOCK (có CHECK).
  - Các cột: `reason`, `starts_at`, `ends_at` (CHECK `ends_at > starts_at`), `lifted_at`, `lift_reason`, `created_by`, `lifted_by`, `report_id`.
- `reports` thêm `shop_order_id`, `return_request_id`, `evidence`.
- `shops` thêm `sanction_hidden_at`.
- `shop_appeals` thêm `sanction_id` (unique, nên mỗi chế tài chỉ có một kháng nghị).
- `return_requests` thêm `refund_paid_by`.
- `down()` gỡ lại tất cả.

Chạy trên DB dev:

- Sao lưu: `.runtime/sanctions-backup.sql` ("Dump completed").
- Hash các bảng trước khi migrate (54 bảng): `.runtime/sanctions-hash-before.txt`.
- migrate → rollback: hash sau rollback **khớp** với hash trước.
- migrate lại: 55 bảng (`-final.txt`).

## D1. Trả hàng chỉ giữa người mua và người bán

Danh sách chỗ đã đổi (đã báo trước khi commit):

| Nơi | Thay đổi |
| --- | --- |
| `ReturnService::ACTIONS` | Bỏ `buyer.dispute` và toàn bộ vai trò `admin`. Người bán approve/reject được cả từ `DISPUTED`. Người bán hoàn tiền mọi phương thức thanh toán. |
| `ReturnService::act` | Bỏ nhánh dispute, nhánh quyết định của admin và `setFeePayer`. Khi hoàn tiền thì ghi `refund_paid_by = SELLER`. Gọi act với vai trò admin trả về 422. |
| `ReturnService::request`, `StoreReturnRequest` | Bắt buộc `refund_account` với mọi đơn, kể cả ZaloPay. |
| `ReturnService::actionsFor`, `disputable()` | Bỏ hàm `disputable()` và hai điều kiện lọc `dispute` / `refund` theo COD. |
| `ReturnActionRequest` | Bỏ action `dispute` và trường `fee_payer`. Chỉ `reject` bắt buộc lý do. |
| `routes/api.php`, `ReturnController` | Bỏ `POST /admin/returns/{id}/actions` (gọi vào trả 404). `GET /admin/returns` vẫn giữ để xem. |
| `AdminNotificationService::returnDisputed` | Đã xóa: không còn khiếu nại gửi admin. |
| `OrderNotificationService::returnChanged` | Bỏ các thông báo của admin và của khiếu nại. Khi bị từ chối, người mua được báo "có thể tố cáo gian hàng". Khi người bán hoàn tiền, thông báo kèm mã giao dịch. |
| `CommissionService` | `figures(..., $sellerRefunds)`: với ZaloPay, khoản người bán tự hoàn được cộng lại vào tiền trả cho người bán. |
| `ReturnRequestResource` | Thêm `refund_paid_by`. Các cột cũ (`dispute_reason`, `admin_note`, `admin_decided`) vẫn trả về. |
| `ReturnCard.vue` | Bỏ nút khiếu nại, form chọn bên chịu phí của admin và dòng "quản trị viên sẽ hoàn tiền". Người mua có nút "Tố cáo gian hàng", tự đính kèm đơn và yêu cầu trả. |
| `ReturnRequestForm.vue` | Ô tài khoản nhận hoàn tiền hiện với mọi đơn. |
| `ReturnsView.vue` (admin) | Chỉ xem, mặc định hiện mọi trạng thái. |
| `return.api.js` | Bỏ `adminReturnAction`. |
| `labels.js` | `DISPUTED` đổi thành "Chờ người bán xem lại". |

Dữ liệu và cột cũ giữ nguyên, không xóa: `dispute_reason`, `disputed_at`, `admin_note`, `admin_decided_at`, và trạng thái `DISPUTED`.

## D2. Tố cáo gian hàng

`POST /reports` (đã có) nhận thêm:

- `shop_order_id` và `return_request_id`:
  - Chỉ dùng được khi tố cáo một gian hàng.
  - Phải là đơn hoặc yêu cầu trả hàng của chính người gửi, tại đúng gian hàng đó; sai thì trả 422.
  - Người mua có đơn kèm theo vẫn tố cáo được gian hàng đang bị ẩn hoặc khóa.
- `images[]`: tối đa 4 ảnh, lưu ở ổ riêng tư. Chỉ người gửi và admin xem được, qua `GET /reports/{id}/evidence/{i}`.
- Giới hạn, đặt trong `config/moderation.php`:
  - `reports_per_day` = 5, tính theo ngày giờ VN. Vượt thì trả 429, mã `REPORT_DAILY_LIMIT`.
  - Bị bác ≥ `false_reports_limit` = 3 lần trong `false_reports_days` = 30 ngày thì trả 429, mã `REPORTS_LIMITED`, cho đến khi lần bị bác cũ nhất quá 30 ngày.

## D3. Admin quyết định

- `GET /admin/reports/{id}/context` trả về:
  - Gian hàng (uy tín / đang ẩn / đang giảm đề xuất).
  - Đơn, kèm tên và giá món lúc đặt.
  - Yêu cầu trả hàng và nhật ký `audit_logs` của đơn và của yêu cầu trả.
  - 30 tin nhắn gần nhất giữa người tố cáo và chủ gian hàng.
  - Các tố cáo khác và các chế tài của gian hàng.
- `POST /admin/reports/{id}/decide` nhận `expected_status` (PENDING hoặc IN_REVIEW, sai thì 409), `decision`, `reason` (bắt buộc), và `days` (1–365, chỉ với DEMOTE, REMOVE_BADGE, HIDE).
- Admin là chủ gian hàng bị tố cáo thì không tự quyết được (403).
- Tố cáo gian hàng không kết thúc được bằng `PATCH /status` (409): phải qua decide.

| Quyết định | Tác động |
| --- | --- |
| Bác tố cáo | Tố cáo chuyển DISMISSED, được tính vào giới hạn tố cáo sai. |
| Cảnh cáo | Chỉ ghi lại. Không kháng nghị được. |
| Giảm đề xuất N ngày | `Shop::demoted` gồm cả chế tài này: gian hàng xếp sau trong "Gợi ý cho bạn" và Passi không mời đến. |
| Gỡ huy hiệu N ngày | `trusted_at = null`. `refreshTrust` không cấp lại huy hiệu khi chế tài còn hiệu lực. |
| Tạm ẩn N ngày | Đặt `sanction_hidden_at`. Gian hàng ra khỏi `publicQuery`, nên ẩn trang gian hàng và tin đăng. `OrderLocks::eligible` chặn đơn mới, `AuctionService` chặn đặt giá, Passi không mời. |
| Khóa gian hàng | `ShopService::moderate` ACTIVE → SUSPENDED (hủy đấu giá như trước). |

- Mỗi quyết định được ghi audit (`report.decided`, `shop.sanctioned`).
- Sau commit, người tố cáo nhận `REPORT_RESULT`. Chủ gian hàng nhận `SHOP_SANCTIONED` hoặc `SHOP_REPORT_DISMISSED`.
- Giao diện:
  - Trang Báo cáo của admin có `ShopReportDecision`: bối cảnh, ảnh, chọn quyết định và số ngày.
  - Người bán có `ShopSanctions` trong Gian hàng của tôi.

## D4. Gỡ chế tài, kháng nghị

- Lệnh `sanctions:lift`, chạy mỗi 5 phút:
  - Gỡ các chế tài đã hết hạn và bỏ `sanction_hidden_at` nếu không còn chế tài HIDE nào.
  - Ghi audit (actor null) và báo chủ gian hàng `SHOP_SANCTION_LIFTED`.
  - Huy hiệu uy tín quay lại ở lần `refreshTrust` kế tiếp.
- Kháng nghị gửi `sanction_id` qua luồng kháng nghị đã có:
  - Chỉ khi chế tài đang hiệu lực và không phải Cảnh cáo.
  - Mỗi chế tài một lần, chặn ở cả code và unique index.
  - Kháng nghị được chấp nhận thì `ShopSanctionService::lift`; nếu là Khóa thì mở lại gian hàng.
- Gian hàng bị Khóa theo chế tài phải kháng nghị qua chế tài đó, không gửi "mở lại" chung được.
- Admin mở lại gian hàng ở trang Gian hàng thì chế tài Khóa cũng được gỡ.

## Kiểm chứng

| Bước | Kết quả |
| --- | --- |
| Test backend liên quan (Report, Return, Shop, Assistant, Commission, Fee, Deposit, Auction, Order, Checkout, Seller, Admin, Notification…) | **412/412 PASS**, 4.842 assertion |
| Chạy lại sau các sửa cuối (ShopSanction, Report*, Assistant*) | 42/42 PASS |
| `ShopSanctionTest` (mới, 9 test) | Đính kèm đơn: chỉ người mua có đơn. Giới hạn ngày và chặn người hay tố cáo sai. expected_status 409, lý do, số ngày. Cảnh cáo. Giảm đề xuất (gợi ý, Passi). Gỡ huy hiệu qua `refreshTrust`. Tạm ẩn (trang, tin, đơn mới, Passi). Khóa, kháng nghị và mở lại. Kháng nghị bị từ chối thì không gửi lại được. Tự gỡ khi hết hạn. |
| `ReturnTest` (sửa) | Admin không hoàn tiền và không duyệt được (404). Không còn khiếu nại. Đơn DISPUTED cũ về người bán. Người bán hoàn đơn ZaloPay và chốt sổ trả lại 500.000 (doanh thu 50.000 + đã hoàn 450.000). Lần hoàn cũ do admin giữ cách tính cũ (50.000). |
| `UserActivityTest` (thêm 1 test) | Gian hàng bị chế tài "Giảm đề xuất" xếp sau trong "Gợi ý cho bạn"; khi chế tài hết hạn và được gỡ thì trở lại thứ tự cũ. 7/7 PASS |
| Pint `--test` | PASS |
| Vitest | **712/712 PASS** (78 file; mới: `ShopSanctions.spec`, thêm test trong Returns/Reports) |
| oxlint · eslint (không --fix) · build | 0 · 0 · PASS |

## Còn mở

- Chưa chạy toàn bộ bộ test backend (~42 phút), mới chạy các nhóm liên quan.
- Chế tài "Giảm đề xuất" mới tác động tới gợi ý và Passi, chưa tác động tới thứ tự trong danh mục và tìm kiếm.
