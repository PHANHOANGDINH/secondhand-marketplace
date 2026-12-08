# Lấp các khoảng trống trên trang công khai — kiểm chứng

Chụp toàn trang (Chrome headless qua CDP, máy dev :5173) các trang công khai ở 1440 px: trang chủ, danh sách và chi tiết
sản phẩm, gian hàng, chi tiết gian hàng, đấu giá, chi tiết đấu giá, trợ giúp, đăng nhập, đăng ký, 404. Tìm chỗ trống,
tự thiết kế phần lấp vào, rồi chụp lại ở 1440 / 1024 (tối) / 390 px.

Không chụp được trang cần đăng nhập (người bán, quản trị, tài khoản): mật khẩu tài khoản demo được chép từ hash của
user 1, không có bản rõ để đăng nhập.

## Chỗ trống và cách lấp
| Trang | Trước | Sau |
|---|---|---|
| Trang chủ, hero | Nửa phải chỉ có con số "82" | Ba tin mới nhất có ảnh xếp xòe như ảnh trên bàn (tên + giá, bấm vào mở tin), con số nằm dưới. Ẩn trên điện thoại. Lỗi API thì không hiện gì như trước |
| Trang chủ, khối cuối | Bên phải trống, chỉ có dòng "Kết nối cửa hàng" | Ba bước mua bán trên sàn (Tìm hoặc đăng · Trả giá, đấu giá · Thanh toán qua giỏ); dòng trạng thái chuyển xuống dưới hai nút |
| Chi tiết sản phẩm, cột phải | Thẻ kéo dài theo cột trái, khoảng trắng lớn dưới "Báo cáo" | Mục **Cùng gian hàng**: tối đa 3 tin khác của người bán (ảnh, tên, giá) + "Xem tất cả" (`ShopMoreListings.vue`, `GET products?shop=`) |
| Chi tiết sản phẩm, ảnh chính | Dải trống trên/dưới ảnh không vuông | Nền là chính ảnh đó làm mờ; ảnh vẫn hiện đủ, không cắt |
| Chi tiết sản phẩm, video | Một video chỉ chiếm nửa trái | Một video: trải hết hàng, tiêu đề và ghi chú bên phải (vẫn `preload="none"`) |
| Chi tiết sản phẩm, tương tự | Một thẻ, 3/4 hàng trống | Phần còn lại của hàng là ô "Xem thêm <danh mục>" dẫn tới danh sách lọc theo danh mục; hàng đủ 4 thì không có |
| Đấu giá, thẻ | Dải trống trên/dưới ảnh | Ảnh lấp kín khung vuông (`ProductPhoto` đặt `contain` inline, khu đấu giá ép `cover`) |
| Trợ giúp, Giới thiệu | 5 thẻ, ô cuối hàng trống | Ô đó là bước tiếp theo (Trợ giúp → "Xem cách liên hệ", Giới thiệu → "Xem sản phẩm"); số thẻ chẵn thì không có |
| 404 | Một dòng chữ, footer lơ lửng giữa màn hình | "4 [hộp] 4", ô tìm sản phẩm, Trang chủ / Xem sản phẩm, lối tắt Sàn đấu giá · Gian hàng · Trợ giúp; khối cao ít nhất 70 % màn hình |

**Đợt 2, banner nhỏ dưới banner xoay** (`home/HomeMiniBanners.vue`): 4 ô lối tắt tới tính năng có thật: Kho voucher
(khách được đưa tới đăng nhập rồi quay lại `/my-vouchers`), Xem video sản phẩm, Trả giá với người bán, Gian hàng.
Bốn tông: vàng (`--warning-soft/ink`), burgundy (`--field`), hồng (`--primary-soft/ink`), kem (`--surface-2`), đều
là cặp đã qua `contrast.mjs`. Desktop 4 cột trải theo hàng danh mục, máy tính bảng 2×2, điện thoại một hàng vuốt
ngang. Test `HomeMiniBanners.spec.js` (2). Kiểm: vitest 652/652, oxlint, eslint, build sạch; chụp 1440 / 820 tối /
390 px, không tràn ngang.

**Đợt 3, banner giới thiệu**: banner xoay (`HomePromoBanner`) bỏ giới hạn 60rem, rộng bằng hàng bên dưới. Bốn ô nhỏ
thành banner giới thiệu: nhãn (Ưu đãi · Video thật · Thương lượng · Người bán), tiêu đề, một dòng mô tả, nút "→" ở
đáy, và một hình vẽ CSS riêng (`aria-hidden`): phiếu giảm giá có khía hai bên và đường xé; dải phim + nút play có
vòng sóng; thẻ giá treo dây, đung đưa khi rê chuột; mái hiên sọc vỏ sò + biển "Mở cửa". Hiệu ứng chỉ chạy khi không
bật giảm chuyển động. 4 cột từ 1200 px, 2×2 dưới đó, điện thoại vẫn vuốt ngang. Test thêm nhãn, nút, `aria-hidden`.
Kiểm: vitest 652/652, oxlint, eslint, build sạch; chụp 1440 sáng / 1024 tối / 390 px, không tràn ngang.

**Đợt 4, thanh giữa header trang chủ** (`DefaultLayout.vue`): 3 chữ rời nằm giữa hai khoảng trống thành một khay bo
tròn có icon, thêm Sản phẩm và Gian hàng (trang có thật), mục hiện tại tô burgundy với `aria-current="page"`.
Container dưới 1400 px chỉ 1140 px nên ở 992–1399 px bỏ icon và hai mục thêm; người đã đăng nhập (nhiều icon tài
khoản) không có hai mục thêm trên desktop; dưới 992 px khay xuống hàng riêng, hiện đủ, cuộn ngang được.
Kiểm: vitest 652/652, oxlint, eslint, build sạch; chụp 1440 / 1200 / 1024 tối / 820 px (chỉ khách, không đăng nhập được).

**Đợt 5, banner xoay quảng cáo sản phẩm** (theo lựa chọn của người dùng: tin mới nhất có ảnh, xen kẽ thông điệp):
`HomeHero` đọc 12 tin mới nhất (một lần gọi API), 3 tin có ảnh đầu xòe ở hero, 4 tin có ảnh kế tiếp truyền xuống
`HomePromoBanner` (prop `products`), nên không trùng. Thứ tự: Đăng tin → 2 tin → Sàn đấu giá → 2 tin → Mua bán an
toàn; thông điệp đầu giữ chỗ nên banner không nhảy khi tin tải xong; không có tin thì như cũ (3 thông điệp). Slide
tin: ảnh thật nghiêng như thẻ ghim, nhãn "Vừa lên sàn" + tình trạng, tên (1 dòng), giá, giá gốc gạch và nhãn -% khi
tin có giảm giá, gian hàng · tỉnh, nút "Xem ngay" tới tin. Test mới trong `HomePromoBanner.spec.js`.
Kiểm: vitest 653/653 (một lần chạy đầu, 1 test Layout quá thời gian khi máy tải nặng; chạy riêng và chạy lại đều
pass), oxlint, eslint, build sạch; chụp slide tin ở 1440 sáng và 1024 tối.

Không thêm dữ liệu giả: mọi tin hiển thị đều đọc từ API công khai sẵn có.

## Phạm vi code
- Mới: `components/ShopMoreListings.vue`, `__tests__/FillGaps.spec.js` (7 test).
- Sửa: `home/HomeHero.vue`, `views/HomeView.vue`, `ProductView.vue`, `ProductGallery.vue`, `ProductVideos.vue`,
  `ProductSuggestions.vue` (prop `fillTo`, `fillLabel`), `StaticPageView.vue`, `NotFoundView.vue`, `styles/auction.css`.
- `HomeHero`, `ProductView`, `StaticPageView` vốn chưa theo Prettier: chỉ thêm phần mới, không định dạng lại code cũ.
- Backend không đổi.

## Kết quả
| Lệnh | Kết quả |
|---|---|
| `npx vitest run` | 70 file, **650/650 pass** |
| `npx oxlint .` / `npx eslint .` | sạch |
| `npm run build` | thành công |
| `node scripts/contrast.mjs` | 78/78 ok (không đổi token) |
| Tràn ngang (`scrollWidth - innerWidth`) | 0 ở 390 px: trang chủ, sản phẩm, trợ giúp, giới thiệu, 404; không tràn ở 1024 và 1440 |

## Chưa kiểm
- Các trang cần đăng nhập (người bán, quản trị, giỏ, đơn hàng, tài khoản).
- Hero với đúng 2 tin có ảnh (đã có CSS riêng, chưa thấy trên dữ liệu thật).

## Đợt 6: header khi đã đăng nhập, xem bằng mắt
- Chrome 1440 / 1200 / 1024 px, trang chủ và `/products`, user giả phía trình duyệt: không tràn ngang; trang chủ
  hiện Trang chủ · Đấu giá · Video.
- Sửa: 992–1199 px, ô tìm kiếm trên `/products` chỉ còn ~90 px ("Bạn đang"). Nút khu vực giờ chỉ giữ icon ghim
  ở khoảng này (tên vẫn trong `aria-label`), ô tìm kiếm rộng ~190 px. ≥ 1200 px không đổi.
- Huy hiệu giỏ "—" trong ảnh chụp là do user giả không tải được giỏ (`CartLink`: `cart.count ?? '—'`), không phải lỗi.
- vitest 657/657, oxlint/eslint sạch, build OK.
