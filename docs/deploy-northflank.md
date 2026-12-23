# Triển khai lên Northflank (gói Sandbox miễn phí)

Một container chạy cả hệ thống: nginx (cổng public 8080) trả giao diện Vue đã build và chuyển `/api`, `/sanctum`, `/up`
sang PHP-FPM; `/app`, `/apps` sang Reverb (127.0.0.1:6001); `schedule:work` chạy cùng. Supervisord giữ 4 tiến trình,
mọi log ra stdout/stderr để xem trong tab Logs. DB là addon MySQL của Northflank.

Chỉ dùng tài nguyên miễn phí: gói tài nguyên nhỏ nhất, không bật tính năng trả phí, không mua tên miền (dùng tên miền
con `*.code.run` Northflank cấp). Bước nào đòi nhập thẻ hoặc nâng gói thì dừng lại.

## File trong repo

| File | Vai trò |
| --- | --- |
| `Dockerfile` | Bước 1 build frontend (node 24) với `VITE_*`; bước 2 PHP 8.4-FPM + nginx + supervisor, `composer install --no-dev` |
| `deploy/nginx.conf` | Định tuyến SPA, API, `/storage`, `/placeholders`, WebSocket Reverb; giới hạn upload 60 MB |
| `deploy/supervisord.conf` | php-fpm, nginx, `reverb:start --port=6001`, `schedule:work` |
| `deploy/php.ini`, `deploy/php-fpm.conf` | Giới hạn upload như máy dev, memory 256M, opcache; pool nhỏ (4 worker) |
| `deploy/start.sh` | Dừng nếu thiếu `APP_KEY`, tạo thư mục storage, `php artisan optimize`, chạy supervisord |
| `.dockerignore` | Không đưa `.env`, `.runtime/`, `vendor`, `node_modules`, ảnh đã tải lên, log, test vào image |

Dev Docker Compose dùng `docker/php/Dockerfile.dockerignore` riêng nên không bị ảnh hưởng. Migration không tự chạy khi
container khởi động; chạy bằng job `migrate` (tự bấm).

## Build arguments (đưa vào JavaScript công khai, không phải bí mật)

| Tên | Giá trị |
| --- | --- |
| `VITE_API_BASE_URL` | `/` |
| `VITE_REVERB_APP_KEY` | Bằng `REVERB_APP_KEY` runtime (khóa công khai) |
| `VITE_REVERB_HOST` | `<tên miền>` (không có `https://`) |
| `VITE_REVERB_PORT` | `443` |
| `VITE_REVERB_SCHEME` | `https` |
| `VITE_GOOGLE_CLIENT_ID` | Tùy chọn; để trống thì ẩn nút Google. Nếu dùng: thêm `https://<tên miền>` vào Authorized JavaScript origins |

Đổi tên miền hoặc khóa Reverb thì phải build lại.

## Biến môi trường runtime

Giá trị bí mật chỉ nhập trên Northflank (secret group) hoặc trong `.runtime/northflank.env` (đã ignore), không commit.

| Nhóm | Biến |
| --- | --- |
| App | `APP_NAME`, `APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY` (bí mật), `APP_URL=https://<tên miền>`, `APP_LOCALE` |
| Log | `LOG_CHANNEL=stderr`, `LOG_LEVEL=warning` |
| DB (liên kết addon) | `DB_CONNECTION=mysql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` |
| Session / Sanctum | `SESSION_DRIVER=file`, `SESSION_DOMAIN=<tên miền>`, `SESSION_SECURE_COOKIE=true`, `SESSION_SAME_SITE=lax`, `SANCTUM_STATEFUL_DOMAINS=<tên miền>`, `FRONTEND_URLS=https://<tên miền>` |
| Proxy | `TRUSTED_PROXIES=10.0.0.0/8,172.16.0.0/12,192.168.0.0/16` (ingress nội bộ, để nhận đúng HTTPS và IP) |
| Cache / queue | `CACHE_STORE=file`, `QUEUE_CONNECTION=sync`, `FILESYSTEM_DISK=local` |
| Reverb (server) | `BROADCAST_CONNECTION=reverb`, `REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET` (bí mật), `REVERB_SERVER_HOST=127.0.0.1`, `REVERB_SERVER_PORT=6001`, `REVERB_HOST=127.0.0.1`, `REVERB_PORT=6001`, `REVERB_SCHEME=http`, `REVERB_ALLOWED_ORIGINS=<tên miền>` |
| Đường dẫn giao diện | `PASSWORD_RESET_URL`, `EMAIL_VERIFICATION_URL`, `FRONTEND_LOGIN_URL` = `https://<tên miền>/reset-password`, `/verify-email`, `/login` |
| Mail | `MAIL_MAILER` (`log` nếu chưa có SMTP), `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD` (bí mật), `MAIL_FROM_ADDRESS` |
| ZaloPay sandbox | `ZALOPAY_APP_ID`, `ZALOPAY_KEY1`, `ZALOPAY_KEY2` (bí mật), `ZALOPAY_CALLBACK_URL=https://<tên miền>/api/v1/payments/zalopay/callback`; hai URL quay về tự suy từ `FRONTEND_URLS` (`/payment/result`, `/seller/services`) |
| Gemini (Passi) | `GEMINI_API_KEY` (bí mật), `GEMINI_CHAT_MODEL`, `GEMINI_EMBEDDING_MODEL` |
| Google | `GOOGLE_CLIENT_ID` (tùy chọn, bằng `VITE_GOOGLE_CLIENT_ID`) |

`REVERB_HOST/PORT/SCHEME` là nơi Laravel đẩy sự kiện (Reverb trong cùng container); trình duyệt dùng các `VITE_REVERB_*`.
Các biến nghiệp vụ khác (`TRUSTED_SHOP_*`, `ADVISOR_*`, `AUCTION_*`…) giữ mặc định trong `config/` nếu không đặt.

## Các bước trên Northflank

1. Project `passdi`, vùng gần Việt Nam nhất mà gói miễn phí cho chọn.
2. Addon MySQL (8.x, tương thích máy dev), gói nhỏ nhất. Connection details giữ trong Northflank, không chép ra.
3. Secret group: các biến runtime ở trên; liên kết addon và đặt alias cho các khóa kết nối thành `DB_HOST`, `DB_PORT`,
   `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`.
4. Combined service `passdi-web`: repo `PHANHOANGDINH/secondhand-marketplace`, nhánh đã chọn, Dockerfile `/Dockerfile`,
   build context `/`; build arguments như bảng trên; cổng 8080 HTTP public; health check HTTP `/up`; gói nhỏ nhất.
5. Job `migrate` (manual), dùng image của `passdi-web`, lệnh `php artisan migrate --force`, cùng secret group.
6. Dữ liệu demo: nhập bản mysqldump qua `northflank forward addon` (không seed).

## Giới hạn đã biết

- Container không có ổ đĩa lâu dài: ảnh/video tải lên, session, cache nằm trong container và mất khi deploy lại hoặc
  khởi động lại (người dùng phải đăng nhập lại). Nếu gói có volume, gắn vào `/var/www/backend/storage/app/public`.
- Gói nhỏ nhất có ít RAM: 4 worker PHP-FPM, mỗi tiến trình tối đa 256M khi xử lý ảnh.
- Image chưa được build thử trên máy dev (Docker Desktop cần cập nhật WSL); kiểm chứng lần đầu là bản build trên Northflank.
