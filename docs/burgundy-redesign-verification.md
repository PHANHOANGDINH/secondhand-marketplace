# Giao diện "Rượu vang & kem" và chuyển trang mượt — kiểm chứng

## Phạm vi
1. **Tông màu mới**: đỏ burgundy làm màu chủ đạo, nền kem ấm, thay cho xanh rừng "Đời thứ hai". Chỉ đổi giá trị token
   (`frontend/src/styles/tokens.css`), tên token giữ nguyên, nên mọi trang và Bootstrap đổi theo. Có cả theme sáng và tối.
2. **Logo và favicon** đổi từ xanh lá sang burgundy (dịch màu ảnh, giữ nét vẽ): `assets/brand/passdi-mark.webp`,
   `public/favicon.png|ico`, `public/apple-touch-icon.png`. `<meta theme-color>` theo nền mới.
3. **Chuyển trang mượt** bằng View Transitions API (`router/viewTransition.js`): trang cũ mờ đi trong 140 ms, trang mới
   trượt lên 8 px và hiện ra trong 260 ms. Header, thanh tab trên điện thoại và sidebar người bán/quản trị đứng yên.
4. **Hiệu ứng khi mở component** (`styles/motion.css`): dialog phóng nhẹ, bottom sheet trượt lên trên điện thoại,
   drawer menu trượt từ trái, `DetailSheet` và khung chat trượt từ phải, bảng thông báo và chọn chế độ hạ xuống 4 px.
5. **Cuộn khi đổi trang**: sang trang khác thì lên đầu trang, "Quay lại" về đúng chỗ cũ, chỉ đổi bộ lọc/phân trang
   (query) thì giữ nguyên vị trí (`scrollBehavior` trong router).

6. **Khu đấu giá** (`.theme-auction`, đợt 2): từ navy + neon sang cùng họ burgundy, vẫn luôn tối. Nền rượu vang
   #1A070C / #2A0F16 / #3A1820, chữ kem #FFF6EC, **vàng champagne #F2C66D** cho giá, đồng hồ, nút đặt giá, viền focus
   (token vẫn tên `--neon`, thêm `--neon-hover`, `--on-neon`), **đỏ hồng #FF6B7D** cho live/gấp (`--live`).
   `--auction-accent*` được ghim trong khu này. Mã màu cứng trong `auction.css` đã thay bằng token.

7. **Logo mới** (đợt 3): xe đẩy hàng vẽ thành chữ P, từ ảnh người dùng tạo bằng Gemini. Tách thành mặt nạ alpha
   `assets/brand/passdi-mark.png` (512 px), tô `--brand-text` nên đổi màu theo theme (burgundy / hồng nhạt);
   bỏ `passdi-mark.webp`. Favicon và apple-touch-icon: dấu kem trên ô burgundy. Test `Theme.spec.js` cập nhật theo.
   Kiểm: vitest 650/650, oxlint, eslint, build sạch; chụp header sáng và tối.

## Bảng màu chính
| Token | Sáng | Tối |
|---|---|---|
| `--bg` / `--surface` / `--surface-2` | #FAF4EA / #FFFCF7 / #F3E8D8 | #170B0E / #221318 / #2D1A20 |
| `--text` / `--muted` | #2E1218 / #6B4C50 | #F6E9DE / #C9AEA7 |
| `--primary` / `--on-primary` | #7A1F2B / #FFF8F0 | #E8939E / #1A0B0E |
| `--primary-soft` | #F5E1DD | #3B1B22 |
| `--field` (hero, màn đăng nhập) | #5A1520 | #4A1520 |
| `--brand` / `--brand-text` | #8C2232 / #8C2232 | #8C2232 / #E78F9B |

Màu lỗi/thành công/đánh giá giữ nguyên. Đỏ báo lỗi khá gần burgundy, nên trạng thái vẫn luôn kèm chữ (`StatusBadge`),
đúng quy tắc sẵn có.

## Chuyển động
- Token mới: `--ease-out`, `--ease-in`, `--duration-enter` (0.26 s), `--duration-exit` (0.14 s). Lối ra luôn ngắn hơn lối vào.
- Chỉ animate `opacity` và `transform`. Không dùng transform cho trang qua `<Transition>` của Vue, vì transform trên
  wrapper làm lệch các thanh `position: fixed` (thanh mua hàng dính đáy) trong lúc chuyển. View Transitions chụp
  ảnh trang nên không gặp lỗi này.
- Không animate: lần tải đầu, đổi query/hash, `prefers-reduced-motion: reduce`, trình duyệt không có
  `document.startViewTransition` (lúc đó đổi trang ngay như trước).
- Tour hướng dẫn (`first-time-tour`) đã tự animate bằng GSAP nên bị loại khỏi hiệu ứng dialog chung.
  Dropdown Bootstrap không được animate (Popper dùng transform để đặt vị trí; hiện app cũng không dùng dropdown).
- Mọi `animation` trong `motion.css` nằm trong `@media (prefers-reduced-motion: no-preference)` (có test).

## Tệp thay đổi
- `frontend/src/styles/tokens.css`: giá trị màu sáng/tối, token chuyển động, chú thích.
- `frontend/src/styles/motion.css` (mới), import trong `main.js`.
- `frontend/src/router/viewTransition.js` (mới), `router/index.js` (`scrollBehavior`, cài view transition).
- `frontend/scripts/contrast.mjs`: giá trị mới và nhóm cặp khu đấu giá; `frontend/e2e/theme.mjs`: primary `#7a1f2b`, nền đấu giá `rgb(26, 7, 12)`.
- `frontend/src/styles/auction.css`: thay mã màu navy/neon bằng token.
- `frontend/index.html` (`theme-color`), logo và favicon, `DESIGN.md` (mục màu và chuyển động).
- Test mới `frontend/src/__tests__/ViewTransition.spec.js` (5 test).

## Kết quả kiểm chứng
| Lệnh | Kết quả |
|---|---|
| `node scripts/contrast.mjs` | 78/78 ok: 58 cặp sáng/tối và 20 cặp khu đấu giá mới thêm (thấp nhất 6.49 ≥ 4.5) |
| `npx vitest run` | 69 file, **643/643 pass** (lần chạy đầu có 1 test lỗi chập chờn, chạy lại 2 lần đều pass hết) |
| `npx oxlint .` | 0 cảnh báo, 0 lỗi |
| `npx eslint .` (không `--fix`) | sạch |
| `npm run build` | thành công |
| Chụp màn hình Chrome headless | trang chủ 1440 px sáng và tối; `/auctions` 1440 px: nền rượu vang, giá/đồng hồ vàng, nhãn live đỏ hồng |
| Đợt 2 (khu đấu giá) | vitest 643/643, oxlint, eslint, build đều sạch |

Backend không đổi nên không chạy test backend và pint.

## Chưa kiểm
- Chưa xem bằng mắt trang phòng đấu giá đang chạy (`/auctions/:id`, cần đăng nhập) và toast bị vượt giá.
- Nhãn đấu giá ngoài khu tối (thẻ sản phẩm, banner trang chủ) vẫn dùng cam `--auction-accent` của site.
- Chưa xem bằng mắt từng trang người bán/quản trị và chưa chạy bộ e2e (`e2e/run.mjs`), vì cần stack e2e riêng ở cổng 5174.
- Hiệu ứng View Transitions chỉ kiểm bằng unit test với trình duyệt giả lập; cần thử tay trên Chrome/Edge/Safari.
