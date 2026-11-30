# Đăng nhập bằng Google — kiểm chứng

## Phạm vi
Nút "Tiếp tục với Google" (logo Google) trên trang đăng nhập; trang đăng ký hiện "Đăng ký bằng Google".
Dùng Google Identity Services (GIS), OAuth token client: nút của Passdi luôn ghi "Tiếp tục với Google" (không dùng
nút cá nhân hóa "Tiếp tục bằng tên …" của Google); bấm vào mở bảng chọn tài khoản (`prompt: select_account`) nên
người dùng chọn/đổi tài khoản mỗi lần. API kiểm tra access token rồi mở session Sanctum như đăng nhập thường.
Không cài package mới (không Socialite), không cần client secret.

## Quyết định nghiệp vụ (đã chốt với chủ dự án)
| Tình huống | Xử lý |
|---|---|
| Email Google trùng tài khoản có sẵn | Tự liên kết: lưu `google_id`, giữ mật khẩu cũ; chưa xác minh email thì đánh dấu đã xác minh |
| Email chưa có tài khoản | Tự tạo: role `USER`, status `ACTIVE`, email đã xác minh, mật khẩu ngẫu nhiên (đặt lại qua "Quên mật khẩu") |
| Đã liên kết `google_id` | Đăng nhập theo `google_id` dù Gmail đổi địa chỉ |
| Email gắn `google_id` khác / tài khoản đã xóa mềm | 409 `GOOGLE_ACCOUNT_CONFLICT` |
| Tài khoản `SUSPENDED` | 403 `ACCOUNT_INACTIVE`, không mở session |

## Backend
- `POST /api/v1/auth/google` `{access_token, remember?}` — middleware `EnsureSpaSession`, `throttle:login`.
- `GoogleSignInService::verify`: `oauth2.googleapis.com/tokeninfo?access_token=` bắt buộc `aud` = `GOOGLE_CLIENT_ID`
  (token cấp cho app khác bị từ chối, không gọi tiếp) và `expires_in` > 0; rồi `openidconnect.googleapis.com/v1/userinfo`
  (Bearer) lấy `sub`, email, tên: `sub` phải khớp tokeninfo, `email_verified` = true. Sai → 422 `access_token`.
- `resolve`: transaction + `lockForUpdate` (tìm theo `google_id`, rồi theo email, kể cả bản ghi xóa mềm);
  trùng unique do 2 request song song → thử lại một lần.
- Audit log: `user.registered_google`, `user.google_linked`.
- Chưa cấu hình `GOOGLE_CLIENT_ID` → 503 `GOOGLE_NOT_CONFIGURED`. Đã đăng nhập → 409.
- Tạo mới trả 201, đăng nhập tài khoản có sẵn trả 200.
- Migration `2026_11_23_000000_add_google_id_to_users`: cột `google_id` nullable, unique (additive).

## Frontend
- `components/auth/GoogleSignInButton.vue`: tải script GIS một lần (`utils/googleIdentity.js`), `initTokenClient`
  (scope `openid email profile`); nút riêng logo G + "Tiếp tục với Google"/"Đăng ký bằng Google", cùng cỡ nút "Đăng nhập".
  Bấm → `requestAccessToken({prompt: 'select_account'})` ngay trong sự kiện click (trình duyệt cho mở popup).
- Đóng bảng chọn / từ chối quyền: im lặng. Popup bị chặn: báo tiếng Việt. Đang tải / không tải được: nút bị vô hiệu.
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
| `php artisan test` (DB test) | 574/574 đạt, 7127 assertion (lần đầu); sau khi đổi sang access token: `GoogleAuthTest` 17/17, `AuthTest` đạt |
| `pint --test` | đạt |
| `vitest run` | 612/612 đạt (`GoogleSignIn.spec.js` 7 test) |
| `oxlint .` / `eslint .` (không --fix) | 0 lỗi |
| `vite build` | đạt |

## Giới hạn
- Test dùng `Http::fake` và mock `google.accounts.oauth2`; trên Docker, token giả bị Google từ chối → 422 (đi tới Google thật).
- Mỗi lần đăng nhập gọi Google 2 request (tokeninfo + userinfo); phù hợp quy mô hiện tại.
- Không lấy ảnh đại diện Google (`avatar_path` là file lưu cục bộ).
