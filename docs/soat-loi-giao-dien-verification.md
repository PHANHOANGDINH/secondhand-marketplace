# Kiểm chứng: rà lỗi giao diện trên hệ thống đang chạy

Nhánh `feat/listing-services`, một commit sau `1d7d4bf`, không push. Tiếp theo `docs/dau-gia-passi-verification.md`.

## Cách rà

Hệ thống dev đang chạy (Vite :5173, API :8000, Reverb :8080). Chrome không giao diện (headless) điều khiển qua DevTools,
đăng nhập bằng form thật với tài khoản demo (mật khẩu đọc từ `backend/.env`, không in ra). Với mỗi trang ghi lại: lỗi
JavaScript, `console.error/warn`, request ≥ 400 hoặc hỏng mạng, ảnh không tải được, và tràn ngang so với bề rộng yêu cầu
(so `scrollWidth` với bề rộng đặt, không so với `innerWidth`, vì giả lập điện thoại nới khung theo nội dung tràn).

| Vai | Bề rộng | Trang |
|---|---|---|
| Khách | 1440, 360 | `/`, `/products`, chi tiết tin, `/auctions`, phòng đấu giá, gian hàng, 6 trang thông tin, `/login`, `/register`, 404 |
| Quản trị | 1440, 360 | 6 tab `/admin/content`, `/admin/assistant`, tổng quan, tài chính, đơn, người dùng, tin, gian hàng, đấu giá, báo cáo, trả hàng, danh mục, mã giảm giá, đánh giá, kháng nghị |
| Người bán | 1440, 360 | tổng quan, đơn bán, trả hàng, đề nghị giá, voucher, kho, đấu giá, dịch vụ, tạo tin, tài chính, gian hàng, `/my-ads`, giỏ, đơn mua, địa chỉ, thông báo, Passi, `/checkout`, `/reports` |

Thêm: trên mỗi tab `/admin/content` bấm mọi nút "Thêm…" (không lưu), chọn "Tình huống mới…" của Passi và bấm "Thêm nút"
đến giới hạn. Khi trang tràn, ẩn từng nhánh DOM để tìm phần tử gây tràn.

## Lỗi tìm thấy và cách sửa

| # | Lỗi | Nguyên nhân | Sửa |
|---|---|---|---|
| 1 | `/admin/assistant` (tỉ lệ bấm lời mời) luôn báo lỗi 422, bảng không hiện | Hàm `stats` nhận `DomainRequest` trơn, lớp này từ chối mọi trường không khai báo, kể cả `?days=30` (lỗi từ `c83c45c`) | `AssistantNudgeStatsRequest`: `days` số nguyên 1–365, không bắt buộc |
| 2 | Ảnh bằng chứng trả hàng không hiện ở `/admin/returns` (Chrome chặn ORB) | `evidence_urls` dùng `url()` ra địa chỉ tuyệt đối `127.0.0.1:8000`; trình duyệt ở `localhost:5173` không gửi cookie phiên sang đó, API trả JSON 401, Chrome chặn | Đường dẫn tương đối `/api/v1/returns/{id}/evidence/{i}`, giống ảnh bằng chứng báo cáo |
| 3 | Khách mở đường dẫn API không phải JSON (thẻ ảnh, link tệp) nhận **500** thay vì 401 | Laravel chuyển hướng khách tới route `login`, route này không có | `redirectGuestsTo`: đường `api/*` trả 401, chỗ khác về `/` |
| 4 | Trang chủ ở 360 px rộng 789 px (kéo ngang được) khi đăng nhập | Huy hiệu "Gian hàng uy tín" thu gọn giữ chữ cho trình đọc màn hình bằng `.visually-hidden` (định vị tuyệt đối); hàng gian hàng "Gợi ý cho bạn" cuộn ngang nhưng không định vị, nên chữ ẩn nằm ngoài vùng cuộn | `.for-you-shops { position: relative }` |
| 5 | `/admin/reports` rộng 618 px ở 360 px | Cùng cơ chế: nhãn ẩn "Xem" của nút biểu tượng trong `.table-responsive` | `.table-responsive { position: relative }` dùng chung (`styles/core.css`); không bảng nào có menu cần thoát vùng cuộn |
| 6 | Tổng quan người bán (556 px) và quản trị (494 px) tràn ở 360 px | Bảng "Đơn mới nhất" không có vùng cuộn; mã đơn 26 ký tự không ngắt | Bọc bảng trong `table-responsive` (mã đơn giữ một dòng, bảng cuộn trong thẻ) |
| 7 | `/admin/returns` rộng 525 px ở 360 px | Lưới danh sách tự co theo nội dung dài nhất (mã đơn) | Cột `minmax(0, 1fr)`; tiêu đề thẻ ngắt chữ; trạng thái xuống dòng khi hẹp |
| 8 | `/my-ads` rộng 369 px ở 360 px | 4 lối tắt (thêm "Dịch vụ" ở `0e22e35`) không xuống dòng | `flex-wrap: wrap` |
| 9 | `/seller/orders` thừa 1 px ở 360 px | Cột trạng thái + tổng tiền bị co còn 78 px, nhãn "Chờ xử lý" không ngắt nên lòi ra | Cột phải giữ bề rộng (`flex: none`), cột mã đơn nhường |
| 10 | Trang 404 rộng 364 px ở 360 px | Cột lưới duy nhất co theo bề rộng tự nhiên của ô tìm kiếm | `grid-template-columns: minmax(0, 1fr)` |
| 11 | Trình sửa nút của Passi: hàm `add()` không tự chặn ở 3 nút | Chỉ dựa vào `v-if` ẩn nút; người dùng thường không vượt được, máy chủ cũng chặn > 3 | Thêm điều kiện trong `add()` |

Không thấy lỗi JavaScript, cảnh báo Vue hay request hỏng nào khác trên các trang trên. 401 của `auth/me` khi là khách
là kiểm tra phiên bình thường.

## Kiểm thử thêm

- `AssistantNudgeTest::test_an_administrator_reads_the_click_rate_of_the_chosen_days`: khách 401, người dùng 403, quản
  trị 200 với `days=30` và khi bỏ trống; `days=0` và trường lạ bị 422. Chạy trước khi sửa: 422 ở `days=30`.
- `ReturnTest::test_seller_fault_needs_photos_is_free_and_photos_stay_private`: `evidence_urls` là đường tương đối; khách
  gọi ảnh với `Accept: image/*` nhận 401. Chạy trước khi sửa: 500 `Route [login] not defined`.
- Giao diện (mục 4–10) là CSS, jsdom không dàn trang nên không kiểm bằng vitest được; đã đo lại trên Chrome thật: mọi
  trang ở bảng trên không còn tràn ở 360 px, và vẫn đúng ở 1440 px.

## Kết quả kiểm chứng

| Bước | Kết quả |
|---|---|
| Backend đầy đủ (DB `secondhand_marketplace_test`) | PASS 731/731 (363 + 309 + 59) |
| Pint `--test` | PASS |
| Vitest | PASS 753/753 (259 + 217 + 277) |
| oxlint / eslint (không `--fix`) | 0 / 0 |
| Build | PASS (493 module) |
| Trình duyệt sau khi sửa | 0 tràn, 0 lỗi JS, 0 request hỏng trên các trang đã rà |

Không đổi CSDL, không migration, không chạy lệnh bị cấm. `CLAUDE.md` không nằm trong commit.

## Câu hỏi còn mở (từ đợt trước)

1. Sản phẩm 240 có tên phản cảm: ẩn hay đổi tên?
2. Gian hàng "sơ đồ erd" (307): đổi tên, ẩn hay để nguyên?
3. Các lượt mua dịch vụ mẫu `MAU_` đang tính vào doanh thu dịch vụ: có loại khỏi báo cáo không?
4. Lượt miễn phí bị trả lại khi hủy phiên ở tháng sau thì trả vào tháng cũ (đã qua): giữ vậy hay cộng vào tháng hiện tại?
