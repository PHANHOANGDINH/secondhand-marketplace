// Gọi API thanh toán ZaloPay.
import api from './axios'
import { getCsrfCookie } from './auth.api'
import { mutate } from './domain.api'
/** Hỏi lại trạng thái thanh toán. */
export const queryPayment = async (order) =>
  (await mutate('post', `orders/${order}/payments/zalopay/query`)).data
/** Thanh toán lại. */
export async function retryPayment(order, key) {
  await getCsrfCookie()
  return (
    await api.post(
      `/api/v1/orders/${order}/payments/zalopay`,
      {},
      { headers: { 'Idempotency-Key': key } },
    )
  ).data.data
}
/** Chỉ chấp nhận đường dẫn thuộc zalopay.vn. */
export function gatewayUrl(value) {
  try {
    const url = new URL(value)
    return url.protocol === 'https:' &&
      !url.username &&
      !url.password &&
      (!url.port || url.port === '443') &&
      /^(?:[a-z0-9-]+\.)*zalopay\.vn$/.test(url.hostname)
      ? url.href
      : null
  } catch {
    return null
  }
}
// The ZaloPay tab this page opened: once the payment has an outcome the result page closes it, so the buyer
// lands back here even when ZaloPay keeps its own page open after paying.
let gatewayTab = null
/**
 * Mở trang thanh toán ZaloPay.
 *
 * Opens the ZaloPay page in a new tab so this tab can wait on the result page: the sandbox does not always
 * send the buyer back. Returns 'tab' when the new tab opened, 'same' when the browser blocked it and this
 * tab went to ZaloPay instead (the old behaviour; ZaloPay's redirect then brings the buyer back).
 */
export function redirectToGateway(value) {
  const url = gatewayUrl(value)
  if (!url) throw new Error('Invalid payment URL')
  // Only the newest payment page is waited on.
  gatewayTab = null
  const opened = window.open(url, '_blank')
  if (opened) {
    // The gateway page must not be able to script or navigate this tab.
    opened.opener = null
    gatewayTab = opened
    return 'tab'
  }
  window.location.assign(url)
  return 'same'
}
/** Tab ZaloPay do trang này mở còn đang mở không. */
export const gatewayTabOpen = () => Boolean(gatewayTab && !gatewayTab.closed)
/**
 * Đóng tab ZaloPay do trang này mở.
 *
 * A tab opened by script may be closed by the page that opened it. Returns whether one was closed.
 */
export function closeGatewayTab() {
  const tab = gatewayTab
  gatewayTab = null
  if (!tab || tab.closed) return false
  try {
    tab.close()
  } catch {
    return false
  }
  return true
}
/** Đường dẫn trang kết quả thanh toán. */
export const paymentResultPath = (orderId) => `/payment/result?order=${encodeURIComponent(orderId)}`
