# Trả giá / thỏa thuận giá — kiểm chứng

## Phạm vi (yêu cầu chủ dự án)
Người mua quan tâm một sản phẩm bấm **"Trả giá"** để thỏa thuận giá với người bán. Người bán thấy ai đang thỏa thuận
(và người đó có đang theo dõi — yêu thích — sản phẩm không). Trong lúc hai bên thỏa thuận, sản phẩm được **giữ riêng**
cho người mua đó để không bị người khác mua mất. Không giới hạn mức giá tối thiểu; giá đã chốt **vẫn dùng được mã giảm giá**.

## Luồng
| Bước | Ai | Trạng thái | Giữ hàng | Hạn |
|---|---|---|---|---|
| Gửi đề nghị (giá < giá niêm yết, số lượng ≤ tồn kho, lời nhắn) | Người mua | `PENDING` | Chưa | Người bán trả lời trong `offers.reply_hours` (48 giờ) |
| Đồng ý | Người bán | `ACCEPTED` (giá chốt = giá người mua) | Có | `offers.hold_hours` (24 giờ) để đặt hàng |
| Đề nghị giá khác (> giá người mua, ≤ giá niêm yết) | Người bán | `COUNTERED` | Có | 24 giờ, tính lại sau mỗi lượt |
| Đồng ý giá người bán / trả giá lại (< giá người bán) | Người mua | `ACCEPTED` / `PENDING` | Vẫn giữ | 24 giờ |
| Từ chối (khi đang chờ mình) | Người bán | `DECLINED` | Bỏ giữ | — |
| Hủy (bất kỳ lúc nào còn mở) | Người mua | `CANCELLED` | Bỏ giữ | — |
| Đặt hàng với giá đã chốt | Người mua | `ORDERED` (ghi `order_id`) | Hết | — |
| Quá hạn | Hệ thống | `EXPIRED` | Bỏ giữ | `offers:expire` mỗi phút; mọi kiểm tra đều so `expires_at` nên không phụ thuộc lịch chạy |

Hàng chỉ được giữ **từ khi người bán trả lời** (đồng ý hoặc đề nghị giá khác), để người mua không thể khóa sản phẩm chỉ
bằng một đề nghị. Mỗi người mua có tối đa một thỏa thuận đang mở cho mỗi sản phẩm (cột sinh `open_buyer_id` + unique).

## Giữ hàng và giá đã chốt
- Số còn bán cho người khác = tồn kho − tổng số lượng đang được giữ cho người mua khác (`PriceOfferService::heldForOthers`).
- Thêm vào giỏ (`CartService::write`) và đặt hàng (`CheckoutService`) trả 409 nếu vượt số còn lại; giỏ hiện lý do
  `OFFER_RESERVED`. Người bán đồng ý / trả giá cũng trả 409 nếu không còn đủ hàng để giữ.
- Giá đã chốt áp dụng cho tối đa số lượng đã thỏa thuận và không bao giờ cao hơn giá niêm yết hiện tại
  (`unitPrice` = min). Dùng ở giỏ hàng (`unit_price`, `agreed_offer`), xem trước mã giảm giá (`VoucherService::cart`)
  và khi đặt hàng (`order_items.product_price`). Phí sàn 3% tính trên doanh thu thực như mọi đơn.
- Thứ tự khóa: tài khoản → gian hàng → sản phẩm → các thỏa thuận của sản phẩm (đặt hàng: … → sản phẩm → thỏa thuận → ảnh → voucher).

## Backend
- Migration `2026_11_30_000000_create_price_offers_table` (CHECK trạng thái, số lượng 1–99, giá > 0, `ACCEPTED/ORDERED` phải có giá chốt, `ORDERED` ⇔ có `order_id`).
- `PriceOfferStatus`, `PriceOffer` (scope `live`, `holding`), `PriceOfferService`, `PriceOfferController`, `config/offers.php`, lệnh `offers:expire`.
- API: `GET /products/{id}/offer` (công khai; thỏa thuận của người xem + số đang giữ), `POST /products/{id}/offers`,
  `GET /offers`, `POST /offers/{id}/actions`, `GET /seller/offers`, `POST /seller/offers/{id}/actions` (`?open=1` lọc đang mở).
- Mỗi hành động: `expected_status` (409 khi lệch), `reason` tùy chọn, audit `price_offer.*`, thông báo `OFFER_UPDATED` (gửi sau commit).

## Giao diện
- Trang sản phẩm: nút **"Trả giá"** (form giá, số lượng, lời nhắn), thẻ thỏa thuận của mình, thông báo "đang được giữ" cho người khác.
- `/my-offers` (menu tài khoản "Trả giá của tôi"): nút **"Mua với giá đã chốt"** → thêm đúng số lượng vào giỏ → thanh toán.
- `/seller/offers` (menu người bán "Thỏa thuận giá"): người mua, nhãn "Đang theo dõi sản phẩm", đồng ý / đề nghị giá khác / từ chối.
- Giỏ hàng: dòng "Giá đã thỏa thuận (giá niêm yết …)" và lý do `OFFER_RESERVED`.

## Migration DB dev
| Bước | Kết quả |
|---|---|
| Sao lưu | `.runtime/price-offers-backup.sql` ("Dump completed") |
| Snapshot | `.runtime/price-offers-snapshot-{before,after}.json`: 44/44 bảng cũ không đổi; `migrations` 46 → 47; thêm `price_offers` |
| Rollback | Trên `secondhand_marketplace_test`: `down()` xóa bảng, migrate lại thành công |

## Kiểm chứng
| Lệnh | Kết quả |
|---|---|
| `PriceOfferTest` | 3/3, 73 assertion (luồng trả giá/đề nghị lại, giữ hàng chặn giỏ + đặt hàng của người khác, 409/422/403/404, giá chốt khi đặt hàng → `ORDERED`, hết hạn bỏ giữ ngay, lệnh `offers:expire` chạy lại không trùng) |
| Cart + Checkout + Voucher + AuctionCheckout | 51/51 |
| Toàn bộ backend | 618/619 (7562 assertion); lỗi duy nhất `ShopLogoTest` (giới hạn bộ nhớ ảnh khi chạy cả bộ, có từ trước) — chạy riêng 11/11 |
| `pint --test` (file mới/sửa) | đạt |
| `vitest run --testTimeout=30000` | 641/641 (mới: `Offers.spec.js` 5) |
| `oxlint`, `eslint` (không --fix), `npm run build` | đạt |

## Giới hạn
- Không giới hạn số lượt trả giá; mỗi lượt của người bán gia hạn giữ hàng thêm 24 giờ.
- Thỏa thuận diễn ra trên thẻ thỏa thuận, chưa gắn vào khung chat.
- Khi sản phẩm bán hết theo cách khác, các thỏa thuận còn mở sẽ báo 409 khi trả lời và tự hết hạn.
