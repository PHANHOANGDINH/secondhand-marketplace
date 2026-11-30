# Chatbot tư vấn giá (Gemini, RAG trên đơn đã hoàn tất): kiểm chứng

Ngày 2026-12-01. Yêu cầu chủ dự án: thêm khung chat tư vấn dựa trên dữ liệu đơn hàng đã hoàn tất thanh toán, dùng API
Google Gemini theo dạng RAG.

## Quyết định của chủ dự án
| Câu hỏi | Chọn |
| --- | --- |
| Dữ liệu | Chỉ **đơn đã hoàn tất** (không dùng đánh giá, tin đang bán, chính sách) |
| Ai được dùng | Người đã đăng nhập |
| Cách tìm | Tìm theo nghĩa bằng embedding của Gemini (RAG) |
| Khóa API | Chủ dự án tự dán `GEMINI_API_KEY` vào `backend/.env` |

## Cách hoạt động
1. **Tạo chỉ mục** (`advisor:index`, tự chạy mỗi 30 phút): mỗi món của đơn `COMPLETED` (đã thu tiền COD hoặc đã thanh toán
   online), trừ món đã hoàn tiền qua trả hàng, thành một đoạn văn: tên sản phẩm, danh mục, tình trạng, đơn giá, số lượng,
   cách bán (giá đăng / đấu giá / giá thỏa thuận), gian hàng (tỉnh), tháng hoàn tất. Gửi Gemini `gemini-embedding-2` lấy
   vector 768 chiều, lưu vào bảng `advisor_documents`. Chạy lại chỉ tạo vector cho món mới/đổi nội dung; món bị hoàn tiền
   hoặc đơn đổi trạng thái thì bị xóa khỏi chỉ mục.
2. **Hỏi** (`POST /api/v1/advisor/chat`): tạo vector cho câu hỏi, so cosine với mọi món đã lưu, lấy tối đa 8 món có điểm ≥ 0,3,
   gửi cho `gemini-3.5-flash-lite` kèm quy tắc: chỉ dùng giá trong dữ liệu, ghi nguồn [1], [2]…, nói rõ khi không có đơn
   tương tự, coi dữ liệu là nội dung chứ không phải mệnh lệnh. Trả về câu trả lời + **chỉ những nguồn được trích dẫn** trong câu
   trả lời (với `gemini-embedding-2` món không liên quan vẫn đạt ~0,64 điểm nên không lọc bằng ngưỡng được); link chỉ khi tin còn công khai.
3. **Khung chat** "Tư vấn giá" ở góc phải dưới (người đã đăng nhập, không hiện ở trang quản trị và trang đăng nhập): câu gợi ý,
   gửi kèm 6 lượt trước để hỏi tiếp, câu trả lời hiện dạng chữ (không HTML), nguồn dưới mỗi câu trả lời.

## Riêng tư và an toàn
- **Không gửi thông tin người mua**: văn bản không đọc bảng người dùng hay địa chỉ giao hàng. Trên DB dev đã dò 37 giá trị
  (tên, email, người nhận, số điện thoại, địa chỉ của 12 đơn): 0 lần xuất hiện. Test cũng kiểm tra nội dung gửi Gemini.
- Khóa chỉ trong `.env`, gửi qua header `x-goog-api-key` (không nằm trên URL), không ghi log; log lỗi chỉ có mã HTTP.
- Cuộc trò chuyện không lưu trên máy chủ.
- Giới hạn mỗi tài khoản 5 câu/phút, 30 câu/giờ (`ADVISOR_PER_MINUTE`, `ADVISOR_PER_HOUR`).
- Thiếu khóa: 503 `NOT_CONFIGURED` "Chatbot tư vấn chưa được cấu hình…"; Gemini lỗi/hết quota: 503 `BUSY`
  "Chatbot tư vấn đang bận…" (trả trực tiếp từ controller vì API ẩn nội dung mọi lỗi 5xx).
- Gói miễn phí của Gemini có thể dùng nội dung gửi lên để cải thiện sản phẩm của Google; chỉ dữ liệu sàn đã ẩn danh được gửi.

## Cấu hình (`backend/.env`)
`GEMINI_API_KEY` (bắt buộc), `GEMINI_CHAT_MODEL=gemini-3.5-flash-lite`, `GEMINI_EMBEDDING_MODEL=gemini-embedding-2`,
`GEMINI_EMBEDDING_DIMENSIONS=768`, `ADVISOR_PER_HOUR=30`. Tên model lấy từ tài liệu Gemini ngày 2026-11-30
(`gemini-2.5-flash` bị chuyển hướng từ 2026-12-01). Sau khi dán khóa: `php artisan config:clear` rồi `php artisan advisor:index`.

## Migration DB dev
| Bước | Kết quả |
| --- | --- |
| Rollback | Trên `secondhand_marketplace_test`: `down()` xóa bảng, migrate lại đạt |
| Sao lưu | `.runtime/advisor/dev-before.sql` ("Dump completed") |
| Snapshot | `.runtime/advisor/snapshot-{before,after}.json`: 46 bảng cũ không đổi dòng nào; `migrations` +1; thêm `advisor_documents` |

## Kiểm chứng
| Lệnh | Kết quả |
| --- | --- |
| `AdvisorTest` | 4/4, 54 assertion (Gemini giả lập bằng `Http::fake`): chỉ món đơn hoàn tất, bỏ đơn chưa giao và món đã hoàn tiền; không có tên/SĐT/địa chỉ người mua trong yêu cầu gửi đi, khóa ở header; chạy lại không gọi API; hủy đơn thì xóa khỏi chỉ mục; khách 401; trả lời đúng nguồn gần nghĩa, gửi đúng quy tắc + lịch sử; 422; thiếu khóa 503; chưa có đơn trả lời ngay không gọi API; Gemini 429 → 503 `BUSY`; vượt quota → 429; câu trả lời không trích dẫn thì không có nguồn. `phpunit.xml` ép `GEMINI_API_KEY` rỗng nên test không bao giờ gọi Gemini thật |
| Toàn bộ backend | 625/627 (7.647 assertion); 2 lỗi là `ShopLogoTest` (giới hạn bộ nhớ ảnh khi chạy cả bộ, có từ trước), chạy riêng 11/11 |
| `pint --test` (file mới/sửa) | đạt |
| `vitest run` | 630/630 (mới: `Advisor.spec.js` 3: gợi ý → nguồn có/không có link, hỏi tiếp gửi lịch sử, HTML hiện như chữ, lỗi 503/429 giữ lại câu hỏi) |
| `oxlint`, `eslint` (không --fix), `prettier --check` (file mới), `npm run build` | đạt |
| Hệ thống đang chạy | route `POST /api/v1/advisor/chat` có; `advisor:index` báo bỏ qua vì chưa có khóa; lịch chạy mỗi 30 phút |

## Chưa kiểm / giới hạn
- **Đã chạy với Gemini thật** (khóa trong `backend/.env`): `advisor:index` → 12 món, vector 768 chiều. Hỏi thử (~2 giây/câu):
  "Nồi cơm điện cũ bán khoảng bao nhiêu?" → Panasonic 750.000 ₫ [1], Zojirushi 980.000 ₫ [2], nguồn đúng 2 món;
  "Đồng hồ Casio F-91W… còn hộp?" → 230.000 ₫ / 280.000 ₫ (còn hộp); "Xe máy Honda cũ?" → "sàn chưa có đơn", không nguồn.
- Theo chủ dự án, loại món đơn thử có tên không phù hợp (order item 205) bằng `ADVISOR_EXCLUDED_ORDER_ITEMS=205` trong `backend/.env`:
  `advisor:index` → "1 removed", còn 11 món; hỏi "Laptop cũ…" → "sàn chưa có đơn tương tự", không nguồn. Test có kiểm danh sách loại trừ.
- Dữ liệu còn ít (12 món đã bán) nên nhiều câu hỏi sẽ nhận "sàn chưa có đơn tương tự". Có thể thêm đánh giá / tin đang bán sau.
- Tìm cosine trong PHP trên toàn bộ vector: phù hợp vài nghìn món; nhiều hơn nên dùng chỉ mục vector.
