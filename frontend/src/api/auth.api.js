// Gọi API đăng ký, đăng nhập, xác minh email, mật khẩu.
import api from './axios'
/** Lấy cookie CSRF trước khi ghi dữ liệu. */
export const getCsrfCookie = () => api.get('/sanctum/csrf-cookie')
/** Đăng nhập. */
export async function login(credentials) {
  await getCsrfCookie()
  return (await api.post('/api/v1/auth/login', credentials)).data.data
}
/**
 * Đăng nhập bằng Google.
 *
 * "Continue with Google": the access token from Google's account chooser; links or creates the account.
 */
export async function googleLogin(details) {
  await getCsrfCookie()
  return (await api.post('/api/v1/auth/google', details)).data.data
}
/** Đăng ký. */
export async function register(details) {
  await getCsrfCookie()
  return (await api.post('/api/v1/auth/register', details)).data.data
}
/**
 * Xác minh email bằng đường dẫn.
 *
 * Posts the signed link from the mail; the API checks its signature and expiry.
 */
export async function verifyEmail({ id, hash, expires, signature }) {
  await getCsrfCookie()
  const path = `/api/v1/auth/email/verify/${encodeURIComponent(id)}/${encodeURIComponent(hash)}`
  return (await api.post(path, null, { params: { expires, signature } })).data
}
/**
 * Xác minh email bằng mã 6 số.
 *
 * Confirms the address with the six-digit code from the same mail.
 */
export async function verifyEmailCode(details) {
  await getCsrfCookie()
  return (await api.post('/api/v1/auth/email/verify-code', details)).data
}
/** Gửi lại email xác minh. */
export async function resendVerification(details) {
  await getCsrfCookie()
  return (await api.post('/api/v1/auth/email/resend', details)).data
}
/** Đăng xuất. */
export async function logout() {
  await getCsrfCookie()
  await api.post('/api/v1/auth/logout')
}
/** Lấy thông tin người đang đăng nhập. */
export async function me() {
  return (await api.get('/api/v1/auth/me')).data.data
}
/**
 * Câu báo lỗi khi đăng nhập Google.
 *
 * Messages for "Continue with Google"; anything else reads like a normal sign-in failure.
 */
export function googleAuthError(error) {
  const code = error.response?.data?.code
  if (code === 'GOOGLE_ACCOUNT_CONFLICT')
    return 'Email này đã gắn với một tài khoản Google khác hoặc tài khoản đã bị xóa.'
  if (code === 'GOOGLE_NOT_CONFIGURED') return 'Đăng nhập bằng Google hiện chưa được bật.'
  if (error.response?.status === 422)
    return 'Không xác minh được tài khoản Google. Vui lòng thử lại.'
  return authError(error)
}
/** Câu báo lỗi khi đăng nhập. */
export function authError(error) {
  const status = error.response?.status
  if (status === 419) return 'Phiên bảo mật đã hết hạn. Vui lòng thử lại.'
  if (status === 429) return 'Bạn đã thử quá nhiều lần. Vui lòng chờ rồi thử lại.'
  if (status === 403) return 'Tài khoản hiện không hoạt động. Vui lòng liên hệ quản trị viên.'
  if (status === 422) return 'Vui lòng kiểm tra thông tin đã nhập.'
  if (status === 409) return 'Bạn đã đăng nhập. Hãy tải lại trang để cập nhật phiên.'
  return 'Không thể kết nối máy chủ. Vui lòng thử lại.'
}

/** Xin mật khẩu tạm. */
export async function forgotPassword(details) {
  await getCsrfCookie()
  return (await api.post('/api/v1/auth/forgot-password', details)).data
}
/**
 * Đổi mật khẩu.
 *
 * A signed-in user's new password; returns the user (must_change_password cleared).
 */
export async function changePassword(details) {
  await getCsrfCookie()
  return (await api.patch('/api/v1/auth/password', details)).data.data
}
/** Đặt lại mật khẩu bằng đường dẫn. */
export async function resetPassword(details) {
  await getCsrfCookie()
  return (await api.post('/api/v1/auth/reset-password', details)).data
}
