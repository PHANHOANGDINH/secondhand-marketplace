# Bỏ trang quản lý banner trang chủ

Ngày: 2026-12-23. Yêu cầu: "bỏ đi cái quản lý banner đi".

Quyết định (đã hỏi): chỉ bỏ trang quản lý. Trang chủ vẫn hiện 3 slide đang có trong bảng `home_slides` (cùng quảng cáo sản phẩm), nhưng không sửa được nữa. Không xóa dữ liệu, không có migration.

## Thay đổi

| Phần | Nội dung |
| --- | --- |
| Backend | Bỏ 4 route `admin/content/slides` (GET, POST, PATCH, DELETE), các hàm `slides`, `storeSlide`, `updateSlide`, `destroySlide` và `slide()` trong `AdminContentController`, cùng `HomeSlideRequest`. Model `HomeSlide` và phần đọc slide trong `SiteContent::site()` (API `content/site`) được giữ. |
| Frontend | Bỏ tab "Banner trang chủ" trong `AdminContentView` và file `SlidesPanel.vue`. Link cũ `?tab=banners` mở tab đầu tiên. `ScheduleFields` vẫn được Thông báo và Passi dùng. |
| Test | `SiteContentTest`: bỏ slides khỏi danh sách API chỉ admin dùng; test slide giờ kiểm tra phần hiển thị công khai (3 câu mở đầu, ngày bắt đầu/kết thúc, thứ tự) và việc 4 route cũ trả 404. `SiteContent.spec`: thay test sửa slide bằng test "không còn tab banner". |

## Kiểm thử

| Bước | Kết quả |
| --- | --- |
| `SiteContentTest` | 16/16 PASS |
| pint | PASS |
| Vitest | 751/751 PASS (82 file) |
| oxlint, eslint (không --fix), build | PASS |
