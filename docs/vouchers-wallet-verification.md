# Voucher: chọn khi thanh toán, kho voucher, nhiệm vụ — kiểm chứng

## Phạm vi (mục 7)
1. **Chọn voucher thay vì gõ mã**: trang thanh toán liệt kê voucher dùng được cho từng gian hàng và cho sàn, kèm số tiền
   tiết kiệm trên giỏ hiện tại hoặc lý do chưa dùng được; đánh dấu "Giảm nhiều nhất". Ô nhập mã vẫn giữ.
2. **Kho voucher** (`/my-vouchers`, menu tài khoản): voucher đã lưu và voucher thưởng; tab Dùng được / Sắp áp dụng / Đã dùng / Hết hạn.
   Trang gian hàng có dải voucher với nút **Lưu** (khách chưa đăng nhập được đưa tới đăng nhập).
3. **Nhiệm vụ**: "hoàn tất đơn từ X (ở gian hàng này) → nhận voucher cho lần sau". Người bán tạo cho gian hàng mình,
   admin tạo nhiệm vụ toàn sàn (mục "Nhiệm vụ tặng voucher" trên trang Mã giảm giá).

## Quy tắc
| Mục | Giá trị |
|---|---|
| Voucher thưởng | Voucher mới `PRIVATE`, 1 lượt, hạn `valid_days`; chỉ người nhận dùng được (`plan()` từ chối người khác: "Mã này chỉ dành cho tài khoản được tặng.") |
| Khi nào tặng | Phần đơn `COMPLETED` đã qua hạn trả hàng (`returns.window_days`), trong khoảng hiệu lực nhiệm vụ, tổng ≥ ngưỡng, không có yêu cầu trả hàng (trừ đã hủy/bị từ chối), không phải đơn ở gian hàng của chính mình; xét đơn trong 30 ngày gần nhất |
| Một lần | Unique `(mission_id, shop_order_id)` trên `user_vouchers`; lệnh chạy lại không tặng trùng |
| Giới hạn | `max_awards` khóa dòng nhiệm vụ khi tặng; nhiệm vụ tạm dừng thì không tặng |
| Lịch | `vouchers:award-missions --limit=200` mỗi 10 phút (scheduler) |
| Hiển thị | Voucher `PRIVATE` không hiện ở danh sách quản lý voucher và nhãn "Shop giảm" công khai |
| Lưu voucher | Chỉ voucher `PUBLIC` đang chạy, gian hàng hoạt động, không phải gian hàng của mình |

Thời gian so sánh giữ micro giây (`format('Y-m-d H:i:s.u')`) như phần còn lại của dự án; truyền Carbon trực tiếp làm
voucher vừa tạo trong cùng giây bị coi là "chưa bắt đầu" (đã gặp và sửa khi viết test).

## Backend
- Migration `2026_11_29_200000_add_voucher_wallet_and_missions`: bảng `voucher_missions`, `user_vouchers`; cột
  `vouchers.visibility` (mặc định `PUBLIC`, CHECK) và `vouchers.mission_id`. `down()` gỡ đủ (đã thử).
- `VoucherService::options` (dùng `plan()` cho từng ứng viên nên lý do khớp với lúc đặt hàng), tách `cart()` dùng chung với `preview`.
- `VoucherWalletService`, `VoucherMissionService` (+ audit `voucher_mission.created/status_changed`, thông báo `VOUCHER_AWARDED`).
- API: `POST /checkout/vouchers`, `GET /me/vouchers`, `POST /vouchers/{id}/save`, `GET /shops/{slug}/vouchers` (công khai),
  `GET|POST /seller/voucher-missions`, `PATCH …/{id}/status` (`expected_status`, 409), tương tự `/admin/voucher-missions`.

## Migration DB dev
| Bước | Kết quả |
|---|---|
| Sao lưu | `.runtime/vouchers-wallet-backup.sql` ("Dump completed") |
| Snapshot | `.runtime/vouchers-wallet-snapshot-{before,after}.json`: 40/40 bảng cũ không đổi (bỏ qua 2 cột mới của `vouchers`); `migrations` 42 → 43; thêm `voucher_missions`, `user_vouchers` |
| Rollback | Trên `secondhand_marketplace_test`: `down()` gỡ 2 bảng và 2 cột, migrate lại thành công |

## Kiểm chứng
| Lệnh | Kết quả |
|---|---|
| `VoucherWalletMissionTest` + `VoucherTest` + `CheckoutConcurrencyTest` | 25/25 đạt (gồm test số truy vấn cố định của preview) |
| `pint --test` | đạt |
| `vitest run` (PowerShell) | 628/628 (mới: `VoucherWallet.spec.js` 5) |
| `oxlint .` / `eslint .` (không --fix) | 0 lỗi |
| `vite build` | đạt |

## Giới hạn
- Nhiệm vụ mới có một loại điều kiện (hoàn tất đơn đạt giá trị); chưa có "đánh giá có video", "trả giá lần đầu".
- Danh sách chọn ước tính từng voucher riêng lẻ; số giảm của mã sàn khi đã chọn mã gian hàng do preview tính lại.
