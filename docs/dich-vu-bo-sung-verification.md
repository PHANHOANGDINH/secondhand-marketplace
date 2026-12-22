# Kiểm chứng: trả lời 5 câu hỏi mở về dịch vụ tin đăng và nội dung

Nhánh `feat/listing-services`, một commit, không push. Tiếp theo `docs/dich-vu-tin-dang-verification.md` và
`docs/quan-tri-noi-dung-verification.md`.

## 1. Thứ tự hiển thị: theo thời điểm làm mới

- `ProductQuery::apply`: danh sách sắp "mới nhất"/"liên quan" xếp tin Ưu Tiên còn hạn trước, rồi
  `COALESCE(products.bumped_at, products.created_at) DESC`. Không đặt hạn theo ngày.
- Đẩy tin = đặt `bumped_at` bằng lúc đẩy; tin đăng sau lúc đó đứng trên, tin tự trôi xuống.
- Test `test_a_bump_renews_a_listing_and_newer_listings_pass_it_again`: tin cũ đẩy lên đầu, tin đăng mới hơn
  vượt lại, tin Ưu Tiên vẫn đứng trước tất cả.

## 2. Hoàn tiền dịch vụ chưa chạy

Bảng mới `service_refunds` (một dòng cho mỗi lượt mua, unique `service_purchase_id`), trạng thái lượt mua
`REFUNDED` (enum có sẵn).

- **Tự động**:
  - đã thanh toán nhưng không kích hoạt được (gian hàng đóng, tin bị xóa hoặc bị gỡ khi callback về); người bán
    nhận `SERVICE_REFUND_STARTED`;
  - quản trị viên gỡ tin (`REJECTED`): các dịch vụ ACTIVE/PAUSED của tin chưa bắt đầu được hoàn
    (`ServiceRefundService::forRemovedListing`, gọi trong cùng giao dịch kiểm duyệt).
- **Thủ công**: `/admin/finance` → mục "Lượt mua dịch vụ" (`POST /admin/service-purchases/{id}/refund`):
  - bắt buộc `reason` (5–500 ký tự) và `expected_status`; sai trạng thái → 409;
  - gọi lại lượt đã hoàn → trả về lần hoàn cũ, không gọi ZaloPay lần hai (idempotent);
  - có ZaloPay (`zp_trans_id`, đúng app_id, URL hoàn sandbox/production) → gọi `v2/refund`;
  - không có → chỉ ghi nhận "Đã hoàn thủ công" (admin đã chuyển tiền ngoài hệ thống); form tự khóa ô này.
- **Không hoàn khi dịch vụ đã chạy**:
  - Đẩy tin: đã dùng ít nhất 1 lượt;
  - Ưu Tiên/Nổi bật/Pro: đã tới `starts_at` (hoặc đã chạy trước khi tạm dừng).
  → 409 "Dịch vụ đã chạy nên không hoàn tiền."
- Khi hoàn: dịch vụ dừng ngay (EXPIRED); các lượt xếp hàng sau của cùng tin, cùng loại được dời lên sớm hơn.
- ZaloPay: `return_code` 1 → xong; 3 (đang xử lý) → coi như xong; 2 → FAILED, lần sau dùng `m_refund_id` mới
  (`…R{n}`); không trả lời → giữ PENDING, gửi lại cùng mã. Gọi HTTP luôn nằm ngoài transaction.
- `services:run` gửi lại các lần hoàn tự động thất bại (tối đa 5 lần, cách 10 phút) và các lần treo > 2 phút.
- Sau commit: audit `service.refund_requested`, `boost.cancelled`, `service.refunded`/`service.refund_failed`;
  thông báo `SERVICE_REFUNDED` cho người bán.
- Thứ tự khóa giữ như cũ: tài khoản → gian hàng → (tin) → thanh toán → lượt mua → dịch vụ → lần hoàn.
- Tiền hoàn = `amount` của lượt mua (DECIMAL, server lấy từ DB, không nhận từ client).

Test (ListingServicesTest):
- `test_an_administrator_refunds_a_service_not_started_once_through_zalopay`: thiếu lý do 422, sai
  expected_status 409, gọi hai lần chỉ một yêu cầu `v2/refund`, MAC đúng, thông báo sau commit.
- `test_a_bump_is_refunded_only_before_its_first_bump_and_without_zalopay_it_is_paid_back_by_hand`.
- `test_money_for_a_listing_taken_down_meanwhile_is_refunded_by_the_platform`: ZaloPay từ chối lần đầu, lệnh
  định kỳ gửi lại với mã mới.
- `test_taking_a_listing_down_refunds_only_its_services_not_started`.

## 3. Lượt đẩy tin miễn phí của Cửa hàng Pro

- Không thêm giới hạn số tin.
- Cột mới `service_packages.free_bumps_per_month`:
  - chỉ gói PRO_SHOP, 0–100 (CHECK trong DB và validate);
  - gói Pro hiện có được đặt 5;
  - admin sửa ở `/admin/content` → Gói dịch vụ.
- Snapshot gói lúc mua giữ con số; lượt Pro mua trước khi có cột này được 5.
- Bảng `pro_free_bumps` ghi từng lượt dùng theo tháng (giờ Việt Nam); sang tháng mới đếm lại, không cộng dồn.
- `POST /seller/services/free-bump`:
  - cần Pro đang chạy và tin của chính gian hàng đang hiển thị;
  - hết lượt → 409;
  - khóa: tài khoản → gian hàng → tin → dịch vụ Pro; có audit `boost.free_bump`.
- "Dịch vụ của tôi": dòng "Lượt đẩy tin miễn phí tháng này: còn X/Y (không cộng dồn sang tháng sau)", nút
  "Đẩy miễn phí" ở bảng số liệu từng tin; thẻ gói Pro ghi "Kèm N lượt đẩy tin miễn phí mỗi tháng".
- Test `test_a_pro_shop_gets_free_bumps_each_month_that_do_not_carry_over`, cùng các ca validate gói trong
  SiteContentTest.

## 4. Thông báo toàn trang: mức ưu tiên

- Vẫn một dòng.
- Cột mới `site_announcements.priority` (0–10, mặc định 0):
  - dòng hiện ra là dòng có mức cao nhất trong các dòng còn hạn, cùng mức thì lấy dòng mới nhất;
  - admin chỉnh ở `/admin/content` → Thông báo.
- Nút đóng ẩn trong phiên đã có từ trước (sessionStorage), giữ nguyên.
- Test `test_one_announcement_shows_the_highest_priority_then_the_newest`.

## 5. Hạn chế và hướng phát triển

- Trình soạn thảo trang thông tin chưa chèn được ảnh (chưa làm theo quyết định của chủ dự án).
- `return_code` 3 được coi là đã hoàn; hệ thống chưa hỏi lại trạng thái bằng API `v2/query_refund`.
- Hoàn tiền thủ công chỉ ghi nhận; việc chuyển tiền thật cho người bán làm ngoài hệ thống.
- Chưa hoàn một phần (theo số ngày hoặc số lượt còn lại): dịch vụ đã chạy thì không hoàn.
- Lượt đẩy miễn phí không cộng dồn; Pro hết hạn giữa tháng thì số lượt còn lại mất theo.

## Cơ sở dữ liệu

Migration `2026_12_28_100000_add_service_refunds_free_bumps_and_announcement_priority` chỉ thêm: 2 bảng, 2 cột,
2 CHECK.

- DB test: migrate → rollback → migrate đều DONE.
- DB dev:
  - backup `.runtime/p4-dev-backup.sql`;
  - hash sau rollback trùng hash trước khi migrate (`p4-before.txt` = `p4-rolledback.txt`, 142 dòng);
  - sau migrate lại (`p4-migrated.txt`, 146 dòng) chỉ khác `migrations`, `service_packages`, 2 bảng mới và 2 CHECK.
- Không xóa bảng hay cột nào.

## Kiểm chứng

| Bộ | Kết quả |
|---|---|
| PHPUnit (`secondhand_marketplace_test`) | 723/723 (357 + 307 + 59; phần 59 test `DatabaseMigrations` chạy xong ngay sau commit eeb963b) |
| Pint `--test` | passed |
| Vitest | 743 test, 82 file: chạy cả bộ 742 đạt; 1 test của `Finance.spec` sửa mock rồi chạy lại 9/9 đạt |
| oxlint / eslint (không `--fix`) | 0 lỗi / 0 lỗi |
| `npm run build` | đạt |

Test frontend mới:
- `ServiceRefunds.spec.js`: danh sách lượt mua, form hoàn bắt buộc lý do, gửi `expected_status`, hoàn thủ công khi
  không có ZaloPay, lọc lượt hoàn chưa xong, mức ưu tiên của thông báo;
- `ListingServices.spec.js`: lượt đẩy miễn phí, nhãn hoàn tiền.
