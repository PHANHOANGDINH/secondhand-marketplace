# Đăng nhập bằng Google — kiểm chứng

## Phạm vi
Nút "Tiếp tục với Google" (logo Google) trên trang đăng nhập; trang đăng ký hiện "Đăng ký bằng Google".
Dùng Google Identity Services (GIS): trình duyệt nhận ID token từ Google, API kiểm tra rồi mở session Sanctum
như đăng nhập thường. Không cài package mới (không Socialite), không cần client secret.

## Quyết định nghiệp vụ (đã chốt với chủ dự án)
| Tình huống | Xử lý |
|---|---|
| Email Google trùng tài khoản có sẵn | Tự liên kết: lưu `google_id`, giữ mật khẩu cũ; chưa xác minh email thì đánh dấu đã xác minh |
| Email chưa có tài khoản | Tự tạo: role `USER`, status `ACTIVE`, email đã xác minh, mật khẩu ngẫu nhiên (đặt lại qua "Quên mật khẩu") |
| Đã liên kết `google_id` | Đăng nhập theo `google_id` dù Gmail đổi địa chỉ |
| Email gắn `google_id` khác / tài khoản đã xóa mềm | 409 `GOOGLE_ACCOUNT_CONFLICT` |
| Tài khoản `SUSPENDED` | 403 `ACCOUNT_INACTIVE`, không mở session |

## Backend
- `POST /api/v1/auth/google` `{credential, remember?}` — middleware `EnsureSpaSession`, `throttle:login`.
- `GoogleSignInService::verify`: gọi `oauth2.googleapis.com/tokeninfo`, bắt buộc `aud` = `GOOGLE_CLIENT_ID`,
  `iss` là accounts.google.com, `exp` còn hạn, `email_verified` = true. Sai → 422 `credential`.
- `resolve`: transaction + `lockForUpdate` (tìm theo `google_id`, rồi theo email, kể cả bản ghi xóa mềm);
  trùng unique do 2 request song song → thử lại một lần.
- Audit log: `user.registered_google`, `user.google_linked`.
- Chưa cấu hình `GOOGLE_CLIENT_ID` → 503 `GOOGLE_NOT_CONFIGURED`. Đã đăng nhập → 409.
- Tạo mới trả 201, đăng nhập tài khoản có sẵn trả 200.
- Migration `2026_11_23_000000_add_google_id_to_users`: cột `google_id` nullable, unique (additive).

## Frontend
- `components/auth/GoogleSignInButton.vue`: tải script GIS một lần (`utils/googleIdentity.js`), vẽ nút
  chính chủ của Google (`continue_with`/`signup_with`, `locale: vi`, theo theme sáng/tối), popup.
- Khi đang tải / không tải được: nút giữ chỗ cùng logo, bị vô hiệu, có ghi chú tiếng Việt.
- Không có `VITE_GOOGLE_CLIENT_ID`: bản build ẩn nút; khi `npm run dev` hiện nút mờ nhắc cấu hình.
- `AuthForm.vue`: `continueWithGoogle` dùng chung luồng chuyển hướng an toàn (`redirect`) với đăng nhập thường;
  lỗi hiển thị tiếng Việt (`googleAuthError`).

## Cấu hình cần làm
1. Google Cloud Console → Credentials → OAuth client ID loại **Web application**.
2. Authorized JavaScript origins: `http://localhost:5173` (và domain thật khi deploy).
3. Đặt cùng một client id vào `backend/.env` `GOOGLE_CLIENT_ID=` và `frontend/.env` `VITE_GOOGLE_CLIENT_ID=`,
   rồi `php artisan config:clear` và khởi động lại Vite.

## Migration DB dev
| Bước | Kết quả |
|---|---|
| Sao lưu | `.runtime/google-login-backup.sql` (mysqldump `--single-transaction --set-gtid-purged=OFF`, "Dump completed"; cảnh báo tablespaces do thiếu quyền PROCESS, không ảnh hưởng dữ liệu) |
| Snapshot | `.runtime/google-login-snapshot-{before,after}.json`: 38/38 bảng, số dòng + hash không đổi (bỏ qua `google_id`); `migrations` 39 → 40 |
| Rollback | Thử trên `secondhand_marketplace_test`: `down()` xóa cột `google_id` thành công |

## Kiểm chứng
| Lệnh | Kết quả |
|---|---|
| `php artisan test` (DB test) | 574/574 đạt, 7127 assertion (mới: `GoogleAuthTest` 9 test) |
| `pint --test` | đạt |
| `vitest run` | 610/610 đạt (mới: `GoogleSignIn.spec.js` 5 test) |
| `oxlint .` / `eslint .` (không --fix) | 0 lỗi |
| `vite build` | đạt |

## Giới hạn
- Chưa thử popup Google thật vì chưa có client id; test dùng `Http::fake` và mock `google.accounts.id`.
- `tokeninfo` là một request mạng tới Google mỗi lần đăng nhập; phù hợp quy mô hiện tại.
- Không lấy ảnh đại diện Google (`avatar_path` là file lưu cục bộ).
