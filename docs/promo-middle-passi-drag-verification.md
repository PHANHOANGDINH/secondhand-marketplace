# Lấp giữa banner xoay, kéo Passi đi khắp màn hình — kiểm chứng

## Banner xoay (`components/home/HomePromoBanner.vue`)
- Màn hình ≥ 1200 px: khoảng trống giữa chữ và nút được lấp.
  - Slide sản phẩm: dải **Cũng vừa lên sàn** gồm các tin kế tiếp trong banner (ảnh, tên, giá), bấm là mở tin.
  - Slide thông điệp: 3 ý chính có icon, viết lại từ đúng câu chữ đang có (không thêm cam kết mới).
- Chỉ hiện một hàng; thẻ không đủ chỗ thì ẩn (1440 px: 2 thẻ, rộng hơn: 3 thẻ). Dưới 1200 px không hiện.
- Phần giữa trượt cùng chữ khi đổi slide; giảm chuyển động thì đứng yên.

## Passi kéo được (`components/advisor/AdvisorChat.vue`)
- Kéo robot (chuột hoặc ngón tay) đi bất cứ đâu; kéo thanh tiêu đề khung chat thì cả khung đi theo, luôn nằm
  trong màn hình. Nhấp không kéo vẫn mở/đóng như cũ; thả sau khi kéo không mở khung.
- Khung chat và bong bóng lời chào mở về phía còn chỗ: robot ở nửa trên thì mở xuống, ở bên trái thì canh trái;
  đuôi bong bóng luôn chỉ vào robot.
- Vị trí lưu theo tỉ lệ màn hình (`localStorage` `passi-spot`): đổi cỡ cửa sổ hay lần sau vào vẫn đúng chỗ.
- Điện thoại: robot và khung chat không lấn xuống thanh tab.
- Nút ↻ trong tiêu đề khung chat (chỉ hiện khi đã kéo): đưa Passi về góc. Đây là cách dùng bàn phím thay cho kéo.

## Kết quả
| Lệnh | Kết quả |
|---|---|
| `npx vitest run` | 71 file, **657/657 pass** (thêm 1 test kéo trong `Advisor.spec.js`; test banner kiểm tra dải tin và 3 ý) |
| `npx oxlint .` / `npx eslint .` | sạch |
| `npm run build` | thành công |
| Chrome 1700 px sáng, 1440 px tối | banner: slide thông điệp có 2–3 ý, slide sản phẩm có 2–3 tin khác |
| Chrome 1440 px, kéo chuột | robot về (264, 224), thả không mở khung; bấm → khung mở xuống dưới, trọn trong màn hình |
| Chrome 390 px, kéo cảm ứng | robot về (44, 264); khung chat mở xuống, dừng trên thanh tab |

## Chưa kiểm
- Kéo thật trên Safari iOS / Firefox.
- Lần chụp gán user giả phía trình duyệt và đóng hướng dẫn lần đầu bằng Esc.
