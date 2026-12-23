// Gọi API dịch vụ tin đăng: gói đang bán, mua qua ZaloPay, dịch vụ đang chạy, trang Gian hàng Mall.
import api from './axios'
import { getCsrfCookie } from './auth.api'
import { read, mutate } from './domain.api'

export const getServices = async () => (await read('seller/services')).data
export const listServicePackages = async () => (await read('seller/services/packages')).data
/** Mua một gói. `expected_price` là giá đang hiển thị: máy chủ trả 409 nếu giá vừa đổi. */
export const buyService = async (servicePackage, productId) =>
  (
    await mutate('post', 'seller/services/purchases', {
      service_package_id: servicePackage.id,
      product_id: productId || null,
      expected_price: servicePackage.price,
    })
  ).data
/** Hỏi lại ZaloPay về một lượt mua. */
export const checkPurchase = async (id) =>
  (await mutate('post', `seller/services/purchases/${id}/query`)).data
export const getListingReport = async (days) =>
  (await read('seller/services/report', { days })).data
export const saveIntroduction = async (introduction) =>
  (await mutate('patch', 'seller/services/introduction', { introduction })).data
/** Đổi ảnh bìa gian hàng. */
export async function uploadCover(picture) {
  const data = new FormData()
  data.append('avatar', picture, 'cover.jpg')
  return (await mutate('post', 'seller/services/cover', data)).data
}
export const removeCover = async () => (await mutate('delete', 'seller/services/cover')).data
/** Dùng một lượt đẩy tin miễn phí của Gian hàng Mall; trả về số lượt còn lại trong tháng. */
export const freeBump = async (productId) =>
  (await mutate('post', 'seller/services/free-bump', { product_id: Number(productId) })).data.free_bumps

/** Đếm một lượt nhấp vào thẻ sản phẩm (gửi kèm, không chờ và không báo lỗi). */
export async function countClick(productId) {
  try {
    if (!document.cookie.includes('XSRF-TOKEN=')) await getCsrfCookie()
    await api.post(`/api/v1/products/${productId}/click`)
  } catch {
    // A missed count changes nothing for the visitor.
  }
}

/** Câu lỗi của trang dịch vụ: máy chủ đã nói rõ lý do bằng tiếng Việt thì hiện đúng câu đó. */
export function serviceError(failure, fallback) {
  const { status, data } = failure.response || {}
  return [409, 422, 502].includes(status) && data?.message && !data.errors ? data.message : fallback(failure)
}
