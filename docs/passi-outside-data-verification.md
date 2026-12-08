# Passi trả lời câu hỏi ngoài dữ liệu, kèm ghi chú — kiểm chứng

Ngày: 2026-12-08 · Không đổi DB, không migration.

## Yêu cầu
Người dùng hỏi sai hoặc hỏi ngoài phạm vi, Passi vẫn trả lời, nhưng kèm giải thích rằng câu hỏi này không
nằm trong dữ liệu của Passi.

## Trước đây
Câu hỏi ngoài phạm vi (thời tiết, học tập…), lời chào, hay hỏi "bạn làm được gì" chỉ nhận đúng một câu từ
chối cố định. Món không có trên sàn: chỉ nói "sàn chưa có món tương tự".

## Đã đổi
Backend (`app/Services/AdvisorService.php`, quy tắc `SYSTEM` gửi Gemini):
- Ngoài phạm vi hoặc hỏi chưa đúng ý: vẫn trả lời ngắn (tối đa 4 câu) bằng hiểu biết chung; không chắc thì
  nói không chắc; việc cần dữ liệu mới nhất (thời tiết hôm nay, tin tức, tỉ giá) thì nói không có dữ liệu đó;
  cuối cùng mời hỏi về đồ cũ; không giới thiệu đấu giá.
- Món không có dữ liệu trên sàn: nói rõ sàn chưa có, rồi vẫn giúp bằng hiểu biết chung (nên kiểm tra gì,
  khoảng giá thị trường nếu biết và ghi rõ là ước lượng chung, không phải giá trên sàn). Vẫn cấm bịa sản
  phẩm/tin/phiên của sàn, không ghi nguồn cho phần này.
- Lời chào / "bạn làm được gì": chào lại và giới thiệu ngắn việc Passi làm.
- Thêm: từ chối lịch sự yêu cầu nguy hiểm, trái pháp luật, xúc phạm.
- Gemini đánh dấu câu trả lời không dựa trên dữ liệu bằng dòng đầu `NGOAI_DU_LIEU`. Server bỏ dấu (kể cả
  khi bị bọc `**`), trả thêm `outside_data: true` và `note` là câu cố định `AdvisorService::OUTSIDE_NOTE`:
  "Câu hỏi này không nằm trong dữ liệu của Passi (đơn đã bán, tin đang bán và phiên đấu giá trên Passdi),
  nên câu trả lời trên dựa vào hiểu biết chung và chỉ để tham khảo."
- Mọi câu trả lời khác có `outside_data: false`, `note: null` (kể cả hai câu trả lời không gọi Gemini).

Frontend:
- `usePassi` giữ `note` của câu trả lời; `AdvisorConversation` hiện ghi chú dưới câu trả lời (khung nhỏ,
  viền trái màu thương hiệu, icon cờ), ở cả Passi nổi và trang `/passi`.

## Đợt 2 (cùng ngày)
- Món không có trên sàn: luôn đưa khoảng giá (một khoảng), mở đầu "Ước lượng:", nói rõ không phải giá trên sàn.
- Bỏ dòng chữ nhỏ dưới tiêu đề khung chat Passi nổi ("Hỏi bằng chữ hoặc gửi ảnh món đồ. Giá dựa trên…").
- Kiểm: AdvisorTest 10/10, pint pass; vitest 664/664, oxlint/eslint 0, build OK.

## Đợt 3 — tiêu đề khung chat rớt dòng
- "Passi · Tư vấn giá đồ cũ" rớt chữ "cũ" khi đủ 3 nút (về góc, mở trang, đóng). Tiêu đề giờ một dòng
  (nowrap, ellipsis dự phòng), nút gọn 34px; khung hẹp ≤370px (điện thoại) dùng "Passi · Tư vấn giá"
  (container query). Chụp 1440px và 390px: một dòng, không cắt chữ.
- vitest 664/664, oxlint/eslint 0, build OK.

## Đợt 4 — gợi ý ô nhập rớt dòng
- "Nhập câu hỏi hoặc gửi ảnh, Enter để gửi" → "Hỏi giá món đồ…"; cách gửi chuyển vào title của ô
  ("Enter để gửi, Shift + Enter để xuống dòng"); placeholder nowrap + ellipsis dự phòng.
- Chụp khung nổi 1440px, 390px: một dòng. vitest 664/664, oxlint/eslint 0, build OK.

## Test
- `AdvisorTest`: thay test câu từ chối cố định bằng test mới — dấu bị bỏ, `outside_data`/`note` đúng, câu
  trả lời từ dữ liệu không có ghi chú, quy tắc mới có trong `SYSTEM`.
- `Advisor.spec.js` +1: ghi chú hiện dưới câu trả lời ngoài dữ liệu, không hiện ở câu trả lời từ dữ liệu.

## Kết quả
| Bước | Kết quả |
| --- | --- |
| `php artisan test --filter=AdvisorTest` (DB secondhand_marketplace_test) | 10/10 pass |
| `php artisan test` toàn bộ | 632/637; 5 lỗi xử lý ảnh (ShopLogoTest ×4, StockOnlyUpdateTest ×1: "exceeds the pixel or processing memory limit") |
| Chạy riêng ShopLogoTest + StockOnlyUpdateTest | 23/23 pass → lỗi bộ nhớ khi chạy cả bộ dài, không liên quan thay đổi này |
| pint toàn bộ | pass |
| vitest | 71 file, 664/664 pass |
| oxlint / eslint (không --fix) / build | 0 / 0 / OK |

Ảnh chụp `/passi` 1440px với câu trả lời mẫu: ghi chú nằm gọn trong bong bóng của Passi.

## Chưa kiểm
- Gemini thật có luôn ghi dấu đúng hay không (test dùng Gemini giả). Nếu Gemini quên dấu, câu trả lời vẫn
  hiện, chỉ thiếu ghi chú.
