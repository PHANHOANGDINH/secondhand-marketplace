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
