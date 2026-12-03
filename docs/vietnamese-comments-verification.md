# Chú thích tiếng Việt: báo cáo kiểm chứng

## Phạm vi

- Giữ nguyên mọi tên file, class, hàm, bảng DB, đường dẫn API và enum.
- Thêm chú thích tiếng Việt vào 574 file của `backend/app` và `frontend/src`, gồm 731 hàm.
- Chú thích tiếng Anh cũ được giữ lại; câu tiếng Việt đặt phía trên.
- Bảng tra cứu Anh - Việt: [bang-tra-cuu-ten.md](bang-tra-cuu-ten.md).

| Phần | Mức chú thích |
| --- | --- |
| Service, Controller, Enum | Class và mọi hàm (trừ hàm khởi tạo) |
| Model | Class và các hàm tự viết chính, không gồm quan hệ và `casts` |
| Policy, Event, Command, Middleware, Request, Resource | Class |
| `api`, `composables`, `stores`, `utils` | File và các hàm chính |
| View, component (`.vue`) | Một dòng đầu file, không chú thích từng hàm bên trong |

Không chú thích: test, migration, seeder, factory, config, route backend.

## Kết quả

| Kiểm tra | Kết quả |
| --- | --- |
| So token PHP với bản trước (bỏ chú thích, khoảng trắng) | 359 file, 0 khác biệt |
| So bản build frontend trước và sau | 159 file, chỉ khác mã băm tên file và mã định danh CSS scoped do Vue sinh từ nội dung file |
| Backend, `memory_limit=512M` | 637/637 đạt, 7.834 assertion |
| Backend, `memory_limit=128M` (mặc định) | 632/637; 5 lỗi đều ở `ShopLogoTest`, chạy riêng đạt 11/11 |
| Pint | Đạt |
| Vitest | 638/638 đạt |
| oxlint, eslint (không `--fix`), build | Đạt |

Lỗi `ShopLogoTest` ở 128M là giới hạn bộ nhớ ảnh khi chạy cả bộ trong một tiến trình. Lỗi này đã được ghi trong
`advisor-verification.md` (khi đó 2 test lỗi). Lần này 5 test lỗi; chưa chạy lại bản cũ ở 128M để so số lượng.

Test backend chỉ chạy trên `secondhand_marketplace_test`. Không migrate, không seed, không đụng DB dev.

## Lưu ý

Bảng tra cứu được tạo một lần từ cùng nội dung với chú thích. Khi thêm hoặc đổi tên hàm, cần sửa bảng bằng tay.
