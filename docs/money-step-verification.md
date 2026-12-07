# Ô nhập tiền và menu mua — kiểm chứng

## Thay đổi
1. **Ô nhập tiền nhảy 1.000 ₫** (`components/ui/MoneyInput.vue`): thêm hai mũi tên lên/xuống trong ô và phím ↑/↓,
   mỗi lần cộng/trừ `step` (mặc định 1.000 ₫), không xuống dưới 0, giữ phần lẻ người dùng đã gõ. Tính bằng BigInt
   nên số lớn không sai. Ô bị khóa thì mũi tên không làm gì. Thuộc tính (`id`, `class`, `disabled`, `data-*`)
   vẫn nằm trên `<input>` (`inheritAttrs: false`), nên label, test và CSS cũ không đổi. Mũi tên không nằm trong
   thứ tự Tab (bàn phím đã có ↑/↓).
2. **Ô giá khi trả giá** (`offers/OfferPanel.vue`, `offers/OfferCard.vue`) đổi từ `type="number"` sang `MoneyInput`:
   hiện "1.500.000" khi gõ. Giá gửi API vẫn là `String(Math.round(Number(price)))` như cũ.
3. **Voucher**: ô "Phần trăm giảm" dùng chung `MoneyInput`, nên bước là 1 khi loại voucher là phần trăm.
4. **Menu tài khoản** (`layouts/DefaultLayout.vue`): bỏ "Gian hàng của tôi" khỏi danh sách của người mua. Gian hàng
   vào qua phía "Bán" của bộ chuyển chế độ ngay trên danh sách, đúng chú thích sẵn có ("each page is offered once").
5. `AppIcon`: thêm `chevronUp`.

Các ô tiền khác (đấu giá, tạo phiên đấu giá, voucher, `DomainField type="money"`) dùng sẵn `MoneyInput` nên cũng có
mũi tên 1.000 ₫. Backend không đổi.

## Kết quả
| Lệnh | Kết quả |
|---|---|
| `npx vitest run` | 71 file, **656/656 pass** (thêm 1 test bước tiền; `FinalPolish.spec.js` đổi theo menu mới) |
| `npx oxlint .` / `npx eslint .` | sạch |
| `npm run build` | thành công |
| Chrome headless, trang sản phẩm | gõ 1500000 → "1.500.000", bấm ▲ → "1.501.000"; mũi tên nằm gọn trong ô |

**Đợt 2, tách mua và bán** (theo yêu cầu: "Gian hàng của tôi" giữ ở phía bán): danh sách "Bán" của bộ chuyển chế
độ có "Gian hàng của tôi" (`/seller/shop`) đứng đầu; thanh bên trang người bán vẫn có "Gian hàng". Phía mua bỏ mục này
ở thanh điều hướng trang Tài khoản (`AccountNav`) và nút trên `AccountView`. Test `Layout.spec.js` cập nhật.
Kiểm: vitest 656/656, oxlint, eslint, build sạch.

## Chưa kiểm
- Ô số lượng (`type="number"`) giữ mũi tên gốc của trình duyệt, bước 1.
