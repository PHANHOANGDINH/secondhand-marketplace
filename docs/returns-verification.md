# Trả hàng sau khi giao — kiểm chứng

## Phạm vi
Người mua yêu cầu trả từng món của phần đơn đã **Hoàn thành** (đã giao), trong hạn; người bán phản hồi;
bị từ chối hoặc người bán im lặng quá hạn thì người mua khiếu nại lên quản trị viên; hàng gửi trả, người bán
nhận lại, rồi hoàn tiền. Ghi nhận hoàn tiền bằng mã giao dịch (chưa gọi API hoàn tiền ZaloPay).

## Quyết định nghiệp vụ (phương án B, đã chốt với chủ dự án)
| Mục | Giá trị |
|---|---|
| Ai chịu phí | Lỗi người bán (không đúng mô tả, hư hỏng, giao sai, thiếu phụ kiện): **miễn phí**. Đổi ý / lý do khác: người mua chịu phí |
| Phí | 10% số tiền đã trả cho món, tối thiểu 15.000 ₫, tối đa 50.000 ₫, không vượt quá số tiền món (`config/returns.php`, đổi qua env) |
| Thời hạn | 3 ngày sau `completed_at` của phần đơn; người bán phản hồi trong 48 giờ |
| Phạm vi | Từng dòng hàng (một yêu cầu mỗi dòng), chọn số lượng trả |
| Đổi ý | Được, có phí |
| Đơn đấu giá | Chỉ lý do lỗi người bán |
| Ai hoàn tiền | COD: người bán (đã thu tiền mặt) chuyển khoản vào tài khoản người mua khai. ZaloPay: quản trị viên (tiền ở tài khoản sàn) |
| Phí trả hàng | Trừ vào tiền hoàn, thuộc về người bán (bù vận chuyển/xử lý) |

## Luồng trạng thái (`return_requests.status`)
| Từ | Hành động (ai) | Sang |
|---|---|---|
| — | yêu cầu (người mua) | REQUESTED |
| REQUESTED | approve / reject (người bán) | APPROVED / REJECTED |
| REQUESTED quá 48h, REJECTED chưa có quyết định admin | dispute (người mua) | DISPUTED |
| DISPUTED | approve kèm `fee_payer` / reject (admin, quyết định cuối) | APPROVED / REJECTED |
| APPROVED | ship: hãng + mã vận đơn (người mua) | RETURN_SHIPPING |
| RETURN_SHIPPING | receive (người bán hoặc admin) | RECEIVED |
| RECEIVED | refund + mã giao dịch (người bán nếu COD; admin mọi đơn) | REFUNDED |
| REQUESTED, APPROVED, REJECTED, DISPUTED | cancel (người mua) | CANCELLED |

Mọi hành động: `expected_status` (409 khi lệch), lý do bắt buộc khi từ chối/khiếu nại/admin quyết định,
audit log `return.<action>`, thông báo `RETURN_UPDATED` cho bên kia sau commit (lọc "Đơn hàng").

## Tiền (DECIMAL + BCMath, server tính)
- Số tiền món = tiền dòng − phần giảm giá (mã gian hàng + mã sàn) chia theo giá trị, **làm tròn lên** từng dòng
  để tổng hoàn không vượt số đã trả; trả một phần số lượng thì chia tỉ lệ (làm tròn xuống).
- `refund_amount = item_amount − fee_amount` (ràng buộc CHECK trong DB). Admin chấp nhận khiếu nại thì tính lại
  phí theo `fee_payer` đã chọn.
- Nhận lại hàng: cộng lại tồn kho; sản phẩm đang SOLD chuyển HIDDEN để người bán kiểm tra rồi đăng lại.

## Backend
- Migration `2026_11_29_000000_create_return_requests_table` (bảng mới, `down()` xóa bảng; unique `order_item_id`).
- `ReturnService` (quote, request, act), khóa theo thứ tự sẵn có: tài khoản → đơn → phần đơn → gian hàng →
  yêu cầu trả → sản phẩm → thanh toán. ZaloPay phải PAID và không chờ đối soát.
- Ảnh bằng chứng (≤ 5, JPG/PNG/WebP ≤ 5 MB, bắt buộc với lý do lỗi người bán) lưu disk `local` (riêng tư),
  xem qua `GET /returns/{id}/evidence/{n}` chỉ cho người mua, chủ gian hàng, admin.
- Tài khoản nhận hoàn tiền chỉ trả về cho người bán và admin.
- API: `POST /order-items/{item}/returns`, `POST /returns/{id}/actions`, `GET|POST /seller/returns…`,
  `GET|POST /admin/returns…`. Đơn hàng trả thêm `returns` cho mỗi phần đơn và `return_quote` cho mỗi dòng (người mua).

## Frontend
- Trang đơn: khối "Trả hàng" dưới mỗi gian hàng — nút "Yêu cầu trả hàng" cho dòng còn hạn, form (lý do, mô tả,
  ảnh, tài khoản nhận hoàn tiền với COD) hiện trước phí và số tiền hoàn; thẻ yêu cầu với các bước được phép.
- `/seller/returns`, `/admin/returns` (admin mở sẵn lọc "Đang khiếu nại"); mục "Trả hàng" trên menu hai khu.

## Migration DB dev
| Bước | Kết quả |
|---|---|
| Sao lưu | `.runtime/returns-backup.sql` ("Dump completed") |
| Snapshot | `.runtime/returns-snapshot-{before,after}.json`: 38/38 bảng cũ không đổi; `migrations` 40 → 41; thêm `return_requests` |
| Rollback | Trên `secondhand_marketplace_test`: `down()` xóa bảng, migrate lại thành công |

## Kiểm chứng
| Lệnh | Kết quả |
|---|---|
| `php artisan test` (DB test) | 592/594 đạt, 7245 assertion. 2 lỗi: `CheckoutConcurrencyTest` (worker không tới barrier khi máy đang chạy vitest song song) và một assert thứ tự thông báo trong `ReturnTest` (trùng `created_at`, đã sửa test). Chạy lại riêng: 27/27 đạt |
| `ReturnTest` | 12/12 (phí, quote, đổi ý, ảnh riêng tư, luồng COD đủ bước, phân quyền, hạn/trùng/sai trạng thái, khiếu nại + admin, admin từ chối là cuối, quá hạn phản hồi, ZaloPay do admin hoàn, chia giảm giá + đấu giá) |
| `pint --test` | đạt |
| `vitest run` | 617/617 lúc xong đợt; 623/623 sau đợt kháng nghị (mới: `Returns.spec.js` 5 test) |
| `oxlint .` / `eslint .` (không --fix) | 0 lỗi |
| `vite build` | đạt |
| Docker | 7 route `returns`; `/api/v1/seller/returns` chưa đăng nhập → 401; `/seller/returns`, `/admin/returns` → 200 |

## Giới hạn / việc sau
- Hoàn tiền chỉ ghi nhận (mã giao dịch); chưa gọi API refund của ZaloPay.
- Chưa tự chuyển yêu cầu quá hạn cho admin (người mua bấm "Khiếu nại"); chưa có phí sàn — sẽ nối khi làm mục 1.
- Bằng chứng chỉ ảnh (chưa nhận video).
