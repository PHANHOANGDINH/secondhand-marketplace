# Phí sàn và đối soát với gian hàng — kiểm chứng

## Phạm vi (mục 1: admin có lợi nhuận từ sàn)
Sàn thu **phí trên doanh thu thực** của mỗi phần đơn, theo dõi số dư với từng gian hàng, ghi nhận các lần chuyển tiền.

## Mặc định (đổi qua env `PLATFORM_COMMISSION_RATE`, tối đa 0.5; trang Giới thiệu ghi 3% từ `platformCommissionPercent`)
| Mục | Giá trị |
|---|---|
| Phí sàn | **3%** của doanh thu thực, làm tròn xuống đồng (theo yêu cầu chủ dự án; ban đầu 5%) |
| Doanh thu thực | tiền hàng − mã của gian hàng − số đã hoàn cho các yêu cầu trả hàng `REFUNDED` |
| Mã của sàn | Sàn chịu: bù lại cho gian hàng (`platform_subsidy`); lợi nhuận sàn = phí − phần bù |
| Thời điểm | Mỗi phần đơn được quyết toán **một lần**, sau `returns.window_days` kể từ khi giao, khi không còn yêu cầu trả hàng đang mở; ZaloPay phải đã `PAID` |
| Ai giữ tiền | ZaloPay: sàn giữ → sàn nợ gian hàng `doanh thu thực − phí`. COD: gian hàng giữ → sàn nợ `phần bù mã sàn − phí` (thường âm = gian hàng nợ phí) |
| Tỉ lệ lưu lại | Tỉ lệ tại thời điểm quyết toán ghi trên từng dòng sổ (`commission_rate`) |

Đơn giản hóa đã chấp nhận: với món bị hoàn tiền, sàn vẫn bù đủ phần mã sàn của đơn.

## Sổ cái `seller_ledger_entries`
- `amount` có dấu: dương = sàn nợ gian hàng, âm = gian hàng nợ sàn. Số dư = tổng `amount`.
- `ORDER`: một dòng mỗi phần đơn (unique `shop_order_id`) — lệnh `ledger:settle` (mỗi 10 phút) chạy lại không trùng.
- `PAYMENT`: admin ghi nhận "sàn đã chuyển cho gian hàng" (`TO_SHOP`, số âm) hoặc "gian hàng đã trả phí" (`FROM_SHOP`, số dương),
  bắt buộc mã giao dịch; không được vượt số đang nợ theo chiều đó (409). Khóa dòng shop để các lần ghi nối tiếp nhau.
  Audit `ledger.payment_to_shop/from_shop`, thông báo `LEDGER_PAYMENT` cho chủ shop.
- CHECK: ORDER phải có `shop_order_id`; PAYMENT không có và phải có `reference`; các số không âm, tỉ lệ 0–0.5.

## Giao diện
- Người bán `/seller/finance` (menu "Thu nhập"): số dư (sàn sẽ chuyển / cần thanh toán phí), cách tính, bảng sổ.
- Admin `/admin/finance` (menu "Doanh thu sàn"): theo tháng — số đơn, doanh thu gian hàng, phí sàn, phần bù mã, lợi nhuận sàn;
  danh sách số dư từng gian hàng, chi tiết sổ và form ghi nhận thanh toán.

## Migration DB dev
| Bước | Kết quả |
|---|---|
| Sao lưu | `.runtime/commission-backup.sql` ("Dump completed") |
| Snapshot | `.runtime/commission-snapshot-{before,after}.json`: 42/42 bảng cũ không đổi; `migrations` 43 → 44; thêm `seller_ledger_entries` |
| Rollback | Trên `secondhand_marketplace_test`: `down()` xóa bảng, migrate lại thành công |

## Kiểm chứng
| Lệnh | Kết quả |
|---|---|
| `CommissionTest` | 3/3 (công thức theo ai giữ tiền, hoàn tiền, chờ hạn trả hàng/yêu cầu mở/ZaloPay chưa trả, chạy lại không trùng, số dư, ghi nhận thanh toán vượt/sai chiều → 409) |
| `pint --test` | đạt |
| `vitest` (Finance + AdminUI + UiCore) | 16/16 |

## Giới hạn
- Chưa chuyển tiền tự động; admin chuyển khoản ngoài hệ thống rồi ghi nhận.
- Chưa có phí đẩy tin / phiên nổi bật (nguồn thu khác) — để sau.

## Tính lại 5 dòng đã chốt ở 5% (2026-11-30)
Theo quyết định chủ dự án, 5 dòng `ORDER` trên DB dev (id 1–5, gian hàng 104/106/1, đều COD) được tính lại với 3%.
Chỉ đổi `commission_rate`, `commission`, `amount`; `gross`, `refunds`, `platform_subsidy` giữ nguyên (đã đối chiếu với đơn).
| Dòng | Doanh thu | Phí 5% → 3% |
| --- | ---: | ---: |
| 1 | 980.000 | 49.000 → 29.400 |
| 2 | 380.000 | 19.000 → 11.400 |
| 3 | 230.000 | 11.500 → 6.900 |
| 4 | 290.000 | 14.500 → 8.700 |
| 5 | 2.000.000 | 100.000 → 60.000 |
| **Tổng** | | **194.000 → 116.400** |

- Transaction, khóa gian hàng rồi dòng sổ (cùng thứ tự với `recordPayment`); mỗi dòng có audit `ledger.commission_recalculated` (người thực hiện: admin #21, ghi lý do và số cũ → mới).
- Chưa có dòng `PAYMENT` nên không giao dịch chuyển tiền nào bị ảnh hưởng. Không gửi thông báo cho người bán.
- Diễn tập trên DB test (bản sao dev): đạt; chạy lần 2 không đổi gì. Sao lưu dev: `.runtime/commission-3pct/dev-before.sql`.
- Snapshot trước/sau: chỉ `seller_ledger_entries` (5 dòng) đổi và `audit_logs` +5; mọi bảng khác không đổi.

## Sửa lỗi chọn tháng ở /admin/finance (2026-11-30)
- Lỗi: chọn tháng báo "Vui lòng kiểm tra các trường bên dưới" (422) vì `DomainRequest` từ chối tham số `month` chưa khai báo.
  Test cũ chỉ gọi API không có `?month` nên không bắt được.
- Sửa: `FinanceMonthRequest` khai báo `month` (YYYY-MM, để trống = tháng này). Tháng mặc định ở giao diện lấy theo giờ máy
  (trước dùng `toISOString` theo UTC nên từ 0h–7h ngày 1 hiện tháng trước); ô tháng để trống thì không gửi `month`.
- Kiểm chứng: `CommissionTest` 3/3 (thêm: tháng này, tháng trước = 0 đơn, `month=` rỗng, `month=2026-13` → 422), pint đạt;
  vitest 642/642 (thêm 1 test chọn tháng), oxlint, eslint, build đạt.

## Sửa hiển thị số dư và form ghi nhận thanh toán (2026-11-30)
- Lỗi: cột "Số dư thay đổi" hiện "—" cho mọi số âm (khoản gian hàng nợ sàn) vì `formatPrice` chỉ nhận số không âm;
  "Lợi nhuận sàn" âm cũng hiện "—". Sửa bằng `formatSignedPrice` (−29.400 ₫ / +50.000 ₫), dùng cho cả trang người bán.
  Doanh thu (gross − hoàn) tính theo xu bằng `subtractPrice`, không còn trừ số thực.
- Form ghi nhận: nêu rõ "Gian hàng đang nợ sàn …", giải thích số tiền điền sẵn = toàn bộ khoản nợ (sửa nếu trả một phần),
  hiện "Sẽ ghi nhận: …", chặn "38.100" (sẽ thành 38,1 ₫), tách khung form và tiêu đề "Lịch sử số dư" có chú thích dấu +/−.
- Kiểm chứng: vitest 643/643 (Finance 5/5), oxlint, eslint, prettier (file đã sạch trước đó), build đạt.
