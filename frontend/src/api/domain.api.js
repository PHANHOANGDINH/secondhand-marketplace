// Các hàm gọi API dùng chung.
import api from './axios'
import { getCsrfCookie } from './auth.api'
/** Gọi GET. */
export async function read(path, params) {
  return (await api.get(`/api/v1/${path}`, { params })).data
}
/** Gọi POST, PATCH, DELETE (lấy CSRF trước). */
export async function mutate(method, path, data = {}, options = {}) {
  await getCsrfCookie()
  return (await api.request({ ...options, method, url: `/api/v1/${path}`, data })).data
}
/** Đổi lỗi từ API sang câu tiếng Việt. */
export function domainError(error) {
  const status = error.response?.status
  const code = error.response?.data?.code
  if (code === 'COD_UNAVAILABLE')
    return 'Một gian hàng trong đơn tạm thời chỉ nhận thanh toán ZaloPay. Vui lòng chọn ZaloPay.'
  if (code === 'SHOP_HAS_OPEN_WORK')
    return 'Gian hàng còn đơn, yêu cầu trả hàng hoặc phiên đấu giá chưa xong. Hoàn tất trước khi đóng.'
  if (code === 'SHOP_NOT_TAKING_ORDERS')
    return 'Một gian hàng trong đơn đang tạm ngưng nhận đơn mới. Vui lòng bỏ sản phẩm của gian hàng đó khỏi đơn hoặc quay lại sau.'
  if (code === 'DEPOSIT_REQUIRED')
    return 'Bạn cần nộp đủ ký quỹ trước khi mở lại gian hàng.'
  if (code === 'REPORT_DAILY_LIMIT')
    return 'Bạn đã gửi đủ số tố cáo cho hôm nay. Vui lòng quay lại vào ngày mai.'
  if (code === 'REPORTS_LIMITED')
    return 'Nhiều tố cáo của bạn gần đây không đúng nên tạm thời bạn chưa gửi thêm được.'
  if (status === 401) return 'Phiên đăng nhập đã hết hạn. Vui lòng đăng nhập lại.'
  if (status === 403)
    return 'Bạn không có quyền thực hiện thao tác này hoặc tài khoản/gian hàng đang bị khóa.'
  if (status === 404) return 'Không tìm thấy dữ liệu hoặc dữ liệu không còn được công khai.'
  if (status === 409)
    return 'Dữ liệu đã thay đổi hoặc đang được sử dụng. Vui lòng tải lại.'
  if (status === 422) return 'Vui lòng kiểm tra các trường bên dưới.'
  if (status === 419) return 'Phiên bảo mật đã hết hạn. Vui lòng thử lại.'
  if (status === 429) return 'Bạn thao tác quá nhanh. Vui lòng chờ rồi thử lại.'
  return 'Không thể kết nối máy chủ. Vui lòng thử lại.'
}
