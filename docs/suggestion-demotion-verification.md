# Phase B (phần bổ sung): hạ hạng gian hàng trong "Gợi ý cho bạn"

Ngày: 2026-12-17. Phần chính của Phase B (bảng `user_activities`, ghi ngay, tối đa 10 thao tác, gợi ý sản phẩm
và gian hàng, khối "Gợi ý cho bạn") đã có ở commit 2f67862. Phase này chỉ thêm phần hạ hạng theo Phase A/D.

## Thay đổi

- `Shop::scopeDemoted()`: một chỗ duy nhất định nghĩa "gian hàng bị hạ hạng".
  - Hiện tại: nợ phí tới bậc "giảm hiển thị" (`fee_demoted_at`, Phase A).
  - Phase D sẽ thêm chế tài "Giảm đề xuất N ngày" vào chính scope này.
- `ActivitySuggestionService`:
  - Sản phẩm: sau khi xếp theo điểm (và bù bằng bán chạy/tin mới), tin của gian hàng bị hạ hạng được đưa xuống
    cuối danh sách, thứ tự còn lại giữ nguyên (`demotedLast`). Áp dụng cho cả khách chưa đăng nhập.
  - Gian hàng: khóa sắp xếp có thêm bậc "không bị hạ hạng" đứng trước điểm và điểm cộng huy hiệu uy tín.
  - Gian hàng bị hạ hạng vẫn được gợi ý, chỉ đứng sau (không bị loại).
- Huy hiệu uy tín vẫn cộng nhẹ như cũ. Gian hàng bị hạ hạng vì nợ phí cũng mất huy hiệu (Phase A).

Không có migration, không đổi giao diện.

## Kiểm chứng

| Hạng mục | Kết quả |
| --- | --- |
| UserActivityTest (gồm test mới) | 7/7 PASS |
| AssistantNudge, ShopManagement, ProductDiscovery, PlatformFee* | 41/41 PASS (574 assertions) |
| Pint `--test` | PASS |
| Vitest | 701/701 (77 file) PASS |
| oxlint / eslint (không --fix) | 0 / 0 |
| `npm run build` | PASS |

Test mới `test_a_shop_demoted_for_an_overdue_fee_comes_after_the_others_but_stays_listed`:

- Tin của gian hàng bị hạ hạng gần giá nhất nhưng đứng sau tin của gian hàng thường.
- Gian hàng bị hạ hạng được xem nhiều nhất nhưng đứng cuối danh sách gian hàng gợi ý, vẫn có mặt.
- Với khách: tin mới nhất của gian hàng bị hạ hạng đứng sau tin cũ hơn của gian hàng khác.

Các test Phase B đã có vẫn đạt: thao tác thứ 11 đẩy bản cũ nhất, đồng thời vẫn ≤ 10 (UserActivityConcurrencyTest),
khử trùng lặp, loại món đã xem.

## Còn mở

- "Giảm hiển thị" hiện áp dụng cho gợi ý và lời mời của trợ lý. Trang tìm kiếm/danh mục công khai chưa đổi
  thứ tự theo bậc này.
