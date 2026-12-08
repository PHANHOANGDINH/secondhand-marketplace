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

## Đợt 5 — tư vấn kỹ hơn khi hỏi giá một món
Trước: "Giá rất hợp lý vì đã có đơn y hệt… Bạn có thể yên tâm mua ngay" — không nói tình trạng, hứa chắc.
- Quy tắc mới: hỏi mua hoặc hỏi giá một món thì trả lời 4 phần: nhận định giá (rẻ/ngang/đắt, chênh bao
  nhiêu), tình trạng của tin và của đơn đem so (khác tình trạng thì giá nên chênh hướng nào; chỉ nói "y hệt"
  khi tên và tình trạng trùng), 2–3 điểm nên kiểm tra theo loại đồ + hỏi ảnh/video thật, lời khuyên (mua,
  trả giá ở mức nào, hay xem tin khác; thanh toán qua sàn). Cấm hứa "yên tâm mua ngay". Không tự giới thiệu lại.
- Tình trạng và mô tả vốn đã có trong dữ liệu gửi Gemini (AdvisorCatalog::stable, AdvisorIndexService).
- `AdvisorService::spaced()`: luôn một dòng trống trước "Bạn có thể quan tâm đến… đấu giá".
- Gọi Gemini thật trên DB dev (chỉ đọc) với tin Casio A158: câu trả lời có giá, tình trạng "như mới",
  kiểm tra dây/mặt kính/chạy giờ, lời khuyên và nhắc thanh toán qua sàn.
- AdvisorTest 11/11, pint pass.

## Đợt 6 — nhiều tin thì liệt kê từng dòng, kèm ảnh; hết lỗi "Không thể kết nối máy chủ"
Trước: nhiều máy ảnh bị gộp trong một đoạn; danh sách nguồn chỉ có chữ. Trên /passi câu hỏi lâu bị báo
"Không thể kết nối máy chủ" vì axios dừng chờ sau 10 giây, trong khi Gemini (nhúng + trả lời) có thể mất lâu hơn.
- Prompt: từ 2 tin trở lên thì mở đầu bằng câu tóm tắt khoảng giá + khoảng tình trạng, rồi mỗi tin một dòng
  "- " (tên, giá, tình trạng, điểm khác), không gộp; sau đó điểm nên kiểm tra và lời khuyên.
- `spaced()` viết lại: mỗi đoạn cách một dòng trống bất kể Gemini viết sao; các dòng "- " liền nhau, sát
  câu dẫn kết thúc bằng ":" (phần giới thiệu đấu giá giữ như cũ).
- Nguồn LISTING/AUCTION có thêm `condition` và `image`; SOLD có `image` nếu sản phẩm còn công khai.
  `AdvisorCatalog::photo()`: ảnh chính, không có thì ảnh đầu theo sort_order; ảnh mặc định → `asset()`.
- Giao diện: mỗi nguồn là một hàng có ảnh 52px (bấm vào mở tin), không ảnh thì khung có biểu tượng;
  dòng phụ thêm "· tình trạng …".
- Hỏi Passi chờ tới 95 giây (`ADVISOR_TIMEOUT_MS`, `mutate()` nhận thêm options); hết giờ thì báo
  "Passi trả lời lâu quá nên mình dừng chờ. Bạn gửi lại câu hỏi nhé." và giữ câu hỏi trong ô nhập.
- Gemini thật, DB dev, "Mình muốn mua máy ảnh film, có gì không?": câu tóm tắt 3,3–4 triệu, tình trạng khá–tốt,
  4 dòng Canon AE-1 mỗi dòng một tin, 4 nguồn đều có ảnh thật + tình trạng. Gemini viết liền các đoạn →
  lý do cho `spaced()` mới. Vẫn còn "Chào bạn" ở đầu dù đã dặn.
- Ảnh chụp /passi 1280px và 390px với câu trả lời mẫu: hàng nguồn gọn, tên dài xuống dòng trong khung.
- Test: AdvisorTest (ảnh chính/ảnh mặc định/không ảnh, tình trạng, `spaced()` gộp đoạn); Advisor.spec +1
  (ảnh + tình trạng, timeout 95000, câu báo hết giờ).

## Đợt 7 — bỏ câu chào, chỉ giới thiệu phiên đấu giá cùng loại
- `AdvisorService::ungreeted()`: câu hỏi không chào thì bỏ "Chào bạn, …" / "Xin chào!" ở đầu câu trả lời và viết
  hoa chữ đầu phần còn lại; chỉ cắt khi sau "chào" có người được chào hoặc dấu câu ("Chào giá…" giữ nguyên).
- Phiên "nên giới thiệu thêm" chỉ lấy trong danh mục của các tin gần nhất (điểm ≥ điểm cao nhất − 0,05,
  `SAME_KIND_MARGIN`). Đo trên DB dev: máy ảnh → toàn Máy ảnh; Casio → chỉ Đồng hồ; nồi cơm → chỉ Nhà bếp;
  các tin xa hơn đã lạc loại. Không có tin gần → không giới thiệu phiên nào.
  `AdvisorCatalog::categories()`, `promoted($limit, $categoryIds, $except)`. Sàn chưa có tài liệu nào → trả lời sẵn.
- Gemini thật: "máy ảnh film" không còn gợi ý xe Cub, không chào; "Casio A158" có dòng trống giữa các phần.
- AdvisorTest: phiên ống kính cùng danh mục máy ảnh được giới thiệu, xe Cub kết thúc sớm hơn thì không;
  4 trường hợp `ungreeted()`. AdvisorTest 11/11, pint pass.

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
| Đợt 6: `php artisan test` toàn bộ, chạy một mình | 633/638; đúng 5 lỗi bộ nhớ ảnh như trên, chạy riêng thì pass |
| Đợt 6: AdvisorTest sau khi sửa `spaced()` / pint | 11/11 / pass |
| Đợt 6: vitest / oxlint / eslint / build | 667/667 / 0 / 0 / OK |

Ảnh chụp `/passi` 1440px với câu trả lời mẫu: ghi chú nằm gọn trong bong bóng của Passi.

## Chưa kiểm
- Gemini thật có luôn ghi dấu đúng hay không (test dùng Gemini giả). Nếu Gemini quên dấu, câu trả lời vẫn
  hiện, chỉ thiếu ghi chú.
