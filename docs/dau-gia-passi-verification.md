# Kiểm chứng: dữ liệu mẫu, gói mở phiên đấu giá, Passi mời món khác, tin trả phí, câu chữ Passi

Nhánh `feat/listing-services`, một commit, không push. Tiếp theo `docs/dich-vu-bo-sung-verification.md`.

## Quyết định của chủ dự án (22/12/2026)

| Việc | Quyết định |
|---|---|
| Dữ liệu mẫu | Rà soát rồi báo trước; ẩn 6 tin chỉ có ảnh giữ chỗ, thêm tin mới từ ảnh thật có sẵn; thêm phiên đấu giá và dịch vụ trả phí mẫu |
| Bong bóng Passi | Không ai trả lời sau 15 giây thì tự tắt, mời món khác; vẫn tối đa 5 lời mời mỗi lượt truy cập |
| Chat | Trong các món hợp câu hỏi, tin trả phí đứng trước, có nhãn "Tin ưu tiên"; kèm phiên đấu giá cùng loại |
| Mở phiên đấu giá | Mỗi tháng 1 phiên miễn phí; muốn thêm thì mua lượt lẻ 20.000 ₫ qua ZaloPay |
| Câu chữ Passi | Thêm câu cho tình huống (chọn ngẫu nhiên), thêm/bớt nút, tạo tình huống mới (trang + giây chờ + ngày) |
| Banner trang chủ | Bỏ banner ảnh; tab Banner sửa các slide của dải chạy (3 slide cũ làm dữ liệu ban đầu) |

## 1. Dữ liệu mẫu (DB dev)

Rà soát chỉ đọc (`scratchpad/audit.php`, `audit2.php`): 6 tin đang bán (502–507) và 13 tin đã bán chỉ có ảnh giữ chỗ;
3 phiên LIVE kết thúc tối 22/12, không còn phiên sắp mở; chưa có lượt mua dịch vụ nào; gian hàng "sơ đồ erd" (307) tên
rác (chưa sửa). Không lỗi: chữ tiếng Việt, giá, danh mục, chủ gian hàng, 131 file ảnh thật, `public/storage`.

Script một lần `.runtime/p5-samples.php` (một giao dịch, chỉ thêm và sửa, không xóa dòng nào):
- 502–507: hủy 3 phiên còn mở (0 lượt trả giá) rồi ẩn tin, qua `AuctionService::cancel`/`ProductService::action`, có audit.
- 9 tin mới cho 4 gian hàng mẫu `@passdi.test`, chép ảnh thật và thông tin của một món đã bán.
- 6 phiên đấu giá (3 đang diễn ra, 3 sắp mở) qua `AuctionService::create`: 4 dùng lượt miễn phí, 2 dùng lượt mua thêm.
- Lượt mua mẫu (mã `MAU_…`, `gateway_app_id = 0`, chỉ hoàn thủ công được): Tin Ưu Tiên 7 ngày, Tin Nổi Bật 7 ngày,
  Đẩy tin 3 lần, Cửa hàng Pro 30 ngày, 2 lượt mở phiên. Các lượt này tính vào doanh thu dịch vụ ở `/admin/finance`.

Kiểm lại qua HTTP kernel (`scratchpad/p5check.php`): Tin Ưu Tiên đứng đầu `/products`, có 6 phiên mới, tin trả phí
được mời trước, không còn tin đang bán chỉ có ảnh giữ chỗ (3 lời mời thử đã xóa).

## 2. Gói mở phiên đấu giá

- Bảng `auction_credits`: lượt FREE một dòng mỗi gian hàng và tháng (giờ Việt Nam); lượt PAID một dòng mỗi lượt mua,
  dùng trong `duration_days` của gói; `auction_id` ghi phiên đã dùng, `revoked_at` ghi khi bị hoàn tiền.
- Gói mới `AUCTION_1` "Thêm 1 phiên đấu giá": 20.000 ₫, dùng trong 30 ngày. Admin sửa ở `/admin/content`
  (loại "Lượt mở phiên đấu giá", ô "Lượt dùng trong (ngày)").
- `AuctionService::create`:
  - dùng lượt miễn phí của tháng trước, rồi đến lượt mua có hạn gần nhất;
  - hết lượt → 409 "Bạn đã dùng lượt mở phiên miễn phí của tháng này. Hãy mua thêm lượt để mở phiên khác."
- Phiên bị hủy trước giờ mở (người bán, admin hoặc khi gian hàng bị khóa) được trả lại lượt. Phiên đã mở rồi mới hủy
  thì không trả lại. Lượt không cộng dồn sang tháng sau.
- Thứ tự khóa: user → shop → categories → product → auction → credits (shop khóa trước nên một lượt không bị dùng hai lần).
- Thanh toán xong: tạo lượt PAID, audit `auction_credit.granted`, báo người bán "Đã thêm 1 lượt mở phiên đấu giá,
  dùng đến …" (dẫn tới `/seller/auctions`).
- Hoàn tiền:
  - lượt chưa dùng và còn hạn thì hoàn được (ZaloPay hoặc thủ công như dịch vụ khác), lượt bị thu hồi;
  - đã dùng hoặc đã hết hạn → 409 "Lượt mở phiên đã được dùng hoặc đã hết hạn nên không hoàn tiền.";
  - danh sách của admin có thêm `credit_status` (UNUSED/USED/EXPIRED/REVOKED).
- Giao diện: "Đấu giá của tôi" hiện số lượt còn và "Mua thêm lượt", hết lượt thì khóa nút tạo; "Dịch vụ của tôi" có
  khung "Lượt mở phiên đấu giá" (`?package=AUCTION_1`).

## 3. Bong bóng Passi tự tắt sau 15 giây

- `useAssistantNudges`:
  - lời mời không ai bấm sau `IDLE_MS = 15 000` thì tắt; không tính là "đã đóng" nên không nghỉ 24 giờ;
  - sau đó xin `product_spotlight` trên cùng trang (vượt luật một lời mời mỗi trang, vẫn tối đa 5 lời mời mỗi lượt
    truy cập);
  - đang di chuột hoặc focus vào bong bóng thì giữ nguyên; × hoặc "Để sau" thì dừng hẳn.
- Server (`AssistantNudgeService::productSpotlight`):
  - mời một tin đang bán (không bị phiên đấu giá giữ) của gian hàng được mời chào;
  - bỏ tin đang xem và các tin đã mời trong cùng phiên trình duyệt (server tự tính, không tin danh sách từ trình duyệt);
  - thứ tự: tin trả phí trước (Tin Ưu Tiên/Nổi Bật đang chạy, hoặc thuộc Cửa hàng Pro), rồi cùng danh mục món đang
    xem (hoặc món người dùng xem gần đây), rồi tin làm mới gần nhất.
- Câu chữ `product_spotlight` và `.sponsored` ("Tin ưu tiên: …") sửa và tắt/bật được ở `/admin/content`.

## 4. Passi trong chat giới thiệu tin trả phí

- `AdvisorCatalog::fresh`: tin trả phí có dòng "Tin ưu tiên (người bán mua gói nâng cấp để được giới thiệu)" và
  `sponsored: true` trong nguồn.
- `AdvisorService`: tin trả phí đứng trước trong TIN ĐANG BÁN; mục mới TIN ƯU TIÊN NÊN GIỚI THIỆU THÊM (tối đa
  `ADVISOR_PROMOTE_LISTINGS`, mặc định 1, cùng danh mục với các món gần câu hỏi nhất); phiên đấu giá cùng loại như
  trước; lời dặn Gemini: nêu tin ưu tiên trước, không khen vì là tin ưu tiên, câu hỏi ngoài phạm vi thì không giới thiệu.
- Giao diện: thẻ nguồn ghi "Tin ưu tiên".

## 5. Câu chữ của Passi ở `/admin/content`

- Thêm câu: nút "Thêm câu mới" trên cùng và "Thêm câu" ở mỗi tình huống; mã `greet_new#2`. Mỗi câu có công tắc
  riêng; tình huống phải còn ít nhất một câu bật (422). Câu đầu không xóa được (409), câu thêm thì xóa được.
- Nhiều câu đang bật: mỗi lời mời chọn một câu theo `crc32(id)` (ngẫu nhiên giữa các lời mời, cố định với một lời mời).
- Nút: tối đa 3, mỗi nút một việc: mở trang trên sàn (đường dẫn bắt đầu "/", chỉ dùng `:slug`… mà câu gốc có), hỏi
  Passi, hoặc "Nhắc tôi" (chỉ tình huống vốn có nút này, luôn chỉ cho người đã đăng nhập). Có ô "Chỉ hiện cho người
  đã đăng nhập". Gửi nút chỉ có chữ thì giữ việc cũ (tương thích bản trước).
- Phần của câu khác (lời chào theo buổi, câu so giá, câu giới thiệu phiên) vẫn chỉ sửa chữ.
- Tình huống mới (`assistant_situations`): trang, giây chờ 3–120, ai thấy, thời gian hiển thị, công tắc; biến `{khách}`,
  `{lời chào}`. Trình duyệt đọc danh sách đang chạy từ `/content/site` (`passi`), chờ đủ giây rồi xin lời mời
  `custom`; server kiểm lại (đang chạy, đúng người, một lần mỗi lượt truy cập, tính vào giới hạn 5).

## 6. Slide trang chủ và sửa giao diện quản trị

- Bảng `home_slides` (dòng nhỏ, tiêu đề, mô tả, biểu tượng, màu, tối đa 3 ô nhỏ, chữ nút, đường dẫn, thứ tự, thời gian);
  3 thông điệp viết cứng trong `HomePromoBanner.vue` thành 3 dòng đầu. Dải chạy đọc `slides` từ `/content/site`,
  chờ dữ liệu rồi mới hiện; đường dẫn https mở tab mới; khách bấm "Đăng tin" vẫn đăng nhập trước.
- Banner ảnh: gỡ khối trên trang chủ, API, form, model và test; bảng `home_banners` và ảnh đã tải lên để nguyên.
- Bỏ các dòng giải thích ở đầu tab và dưới ô (giữ gợi ý cách điền và "Chưa có…").
- Sửa kèm: ô "Giá (₫)" thiếu `form-control`; nút "Sửa" và nhãn trạng thái bị kéo cao khi mở xác nhận xóa (mọi tab và
  sổ địa chỉ); nhãn "sponsored" chưa có tiếng Việt; test đếm lượt xem chạy gần nửa đêm bị lệch ngày.

## Cơ sở dữ liệu

Hai migration, chỉ thêm; `down()` gỡ đúng phần đã thêm:
- `2026_12_29_100000_add_auction_credits_and_product_spotlight`: enum gói thêm `AUCTION` và gói `AUCTION_1`; bảng
  `auction_credits` và CHECK `auction_credits_check`; enum lời mời thêm `product_spotlight` và 2 mẫu câu.
- `2026_12_29_100100_add_passi_lines_and_situations`: bảng `assistant_situations`; cột `is_enabled`, `replies_custom`,
  `assistant_situation_id` của `assistant_templates`; enum lời mời thêm `custom`.
- `2026_12_29_100200_create_home_slides_table`: bảng `home_slides` và 3 slide đầu.

DB test: migrate → rollback → migrate đều DONE cho cả ba (DB test dở dang do dừng bộ test được `RefreshDatabase` dựng lại).

DB dev:
- migration 1: backup `.runtime/p5-dev-backup.sql`; sau rollback trùng bản trước; migrate lại chỉ khác
  `assistant_templates`, `migrations`, `service_packages`, `auction_credits`; sau script mẫu chỉ đổi các bảng dự kiến;
- migration 2: backup `.runtime/p6-dev-backup.sql`; băm trước/sau chỉ khác `assistant_situations` (mới),
  `assistant_templates` (cột mới), `migrations`;
- migration 3: backup `.runtime/p7-dev-backup.sql`; băm trước/sau (`p7-migrated2.txt`) chỉ khác `home_slides`, `migrations`.

## Kiểm chứng

| Bộ | Kết quả |
|---|---|
| PHPUnit (`secondhand_marketplace_test`) | 730/730 (362 + 309 + 59); sau các sửa theo review, 7 file liên quan chạy lại 90/90 |
| Pint `--test` | passed |
| Vitest | 753/753 (82 file, 3 phần) |
| oxlint / eslint (không `--fix`) | 0 lỗi / 0 lỗi |
| `npm run build` | passed (493 module) |

Review bằng 2 agent (chỉ đọc code): backend 7 điểm, frontend 7 điểm, không có lỗi nghiêm trọng. Đã sửa: đóng một
tình huống chỉ cho tình huống đó nghỉ (trước đây mọi tình huống tự tạo cùng nghỉ 24 giờ); thứ tự khóa khi thêm câu
và xóa tình huống; `set` không phải chuỗi → 422; cache kiểu cũ; `down()` trả nút về dạng cũ; tình huống vẫn được
nói khi danh sách đến sau trang đầu và kiểm lại người xem lúc nói; công tắc trả lại vị trí khi lưu lỗi; dải chạy giữ
slide đang xem; "Thêm câu mới" phải chọn tình huống; làm mới nội dung trang sau khi lưu tình huống.

Test mới:
- ListingServicesTest: 1 lượt miễn phí mỗi tháng và trả lại khi hủy trước giờ mở; mua thêm lượt và hạn dùng; hoàn
  tiền lượt chưa dùng; `product_spotlight` ưu tiên tin trả phí, không mời lại trong một lượt truy cập.
- AdvisorTest: tin trả phí đứng trước và giới thiệu thêm một tin cùng loại.
- SiteContentTest: thêm/tắt/xóa câu, chọn câu theo lời mời; tình huống mới; "tối đa 3 nút" thay "không bớt được nút";
  slide thay banner (3 slide đầu, thời gian, thứ tự, đường dẫn, biểu tượng, tối đa 3 ô).
- AuctionTest (phiên đã mở rồi mới hủy không trả lượt); FinalDemoSeeder (tạo lượt `DEMO_…` khi hết lượt).
- Vitest: AssistantNudges (tự tắt 15 giây; tình huống mới đúng trang/giây/người xem); Advisor; AuctionUI;
  ListingServices; SiteContent (câu, nút, tình huống, tab slide); HomePromoBanner (slide từ máy chủ, link ngoài).

## Hạn chế và câu hỏi còn mở

- Tin đã bán số 240 có tên mang tính xúc phạm một người; chưa sửa vì chưa được duyệt.
- Gian hàng "sơ đồ erd" (307) chưa xử lý.
- Lượt mua mẫu `MAU_…` được tính là doanh thu thật trên trang tài chính.
- Tin mới chưa có trong chỉ mục của Passi cho tới khi `advisor:index` chạy (lịch 10 phút, cần khóa Gemini).
- Lượt mua thêm đã hết hạn mà chưa dùng thì không hoàn tiền.
- Phiên tạo bằng lượt miễn phí tháng trước, hủy sang tháng sau: lượt trả về tháng cũ nên không dùng lại được.
