# Thu gọn danh mục trong menu trượt — kiểm chứng

## Hành vi (`components/layout/NavDrawer.vue`)
- Mỗi danh mục cha có nút mũi tên bên phải: bấm để mở/thu gọn danh mục con. Mặc định thu gọn, nên danh sách
  chỉ còn một dòng mỗi nhóm.
- Bấm tên danh mục vẫn mở trang tin đăng của danh mục đó; bấm mũi tên không đóng menu.
- Dòng "Tất cả danh mục" có nút **Mở hết / Thu gọn hết**.
- Đang xem một danh mục (`?category=`) thì nhóm chứa nó mở sẵn khi mở menu.
- Danh mục con nằm trong khung có vạch trái; cấp sâu hơn thụt thêm một bậc.
- Trợ năng: nút có `aria-expanded`, `aria-controls`, nhãn "Mở Điện tử" / "Thu gọn Điện tử"; hiệu ứng mở chỉ chạy
  khi không bật giảm chuyển động.
- Backend không đổi.

## Kết quả
| Lệnh | Kết quả |
|---|---|
| `npx vitest run` | 71 file, **656/656 pass** (test menu trượt trong `Layout.spec.js` thêm kiểm tra thu gọn/mở) |
| `npx oxlint .` / `npx eslint .` | sạch |
| `npm run build` | thành công |
| Chrome headless 1440 px sáng/tối | menu thu gọn: 1 dòng mỗi nhóm; bấm mũi tên Điện tử → 7 danh mục con hiện, menu vẫn mở |

## Chưa kiểm
- Điện thoại thật (hành vi giống, nút 44×44 px).
