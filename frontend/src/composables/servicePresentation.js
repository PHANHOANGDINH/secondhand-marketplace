// Câu chữ của dịch vụ tin đăng.
import { formatPrice } from './productPresentation'

export const serviceTypeLabels = {
  BUMP: 'Đẩy tin',
  PRIORITY: 'Tin ưu tiên',
  HIGHLIGHT: 'Tin nổi bật',
  PRO_SHOP: 'Gian hàng Mall',
  AUCTION: 'Lượt mở phiên đấu giá',
}
export const serviceTypeIcons = {
  BUMP: 'chevronUp',
  PRIORITY: 'bolt',
  HIGHLIGHT: 'star',
  PRO_SHOP: 'store',
  AUCTION: 'gavel',
}
/** Hạng Mall: Đồng, Bạc, Vàng (thấp tới cao). */
export const mallTierLabels = { BRONZE: 'Mall Đồng', SILVER: 'Mall Bạc', GOLD: 'Mall Vàng' }
export const mallTierLabel = (tier) => mallTierLabels[tier] || mallTierLabels.BRONZE
/** Tên dịch vụ, gói Mall kèm hạng ("Mall Vàng"). */
export const serviceLabel = (item) =>
  item?.type === 'PRO_SHOP' ? mallTierLabel(item.mall_tier) : serviceTypeLabels[item?.type] || ''
export const purchaseStatusLabels = {
  PENDING: 'Chờ thanh toán',
  PAID: 'Đã thanh toán',
  FAILED: 'Không thanh toán',
  REFUNDED: 'Đã hoàn tiền',
}
/** Quyền lợi của gói, mỗi dòng một ý. */
export const benefitLines = (text) =>
  String(text || '')
    .split('\n')
    .map((line) => line.trim())
    .filter(Boolean)
/** "3 lần trong 3 ngày", "7 ngày", "1 lần". */
export function packageLength(item) {
  if (item.type === 'AUCTION') return `1 phiên, dùng trong ${item.duration_days} ngày`
  if (item.type !== 'BUMP') return `${item.duration_days} ngày`
  return item.bump_count > 1
    ? `${item.bump_count} lần trong ${item.duration_days} ngày`
    : `${item.bump_count} lần`
}
export const moment = (value) =>
  value ? new Date(value).toLocaleString('vi-VN', { dateStyle: 'short', timeStyle: 'short' }) : ''
/** Tình trạng của một dịch vụ, theo giờ hiện tại. */
export function boostState(boost, now = Date.now()) {
  if (boost.refund_status === 'DONE') return { label: 'Đã hoàn tiền', tone: 'neutral' }
  if (boost.refund_status) return { label: 'Đang hoàn tiền', tone: 'warning' }
  if (boost.status === 'PAUSED') return { label: 'Tạm dừng', tone: 'warning' }
  if (boost.status === 'EXPIRED') return { label: 'Đã xong', tone: 'neutral' }
  return Date.parse(boost.starts_at) > now
    ? { label: 'Chờ tới lượt', tone: 'primary' }
    : { label: 'Đang chạy', tone: 'success' }
}
/** Lịch của dịch vụ: hạn dùng, hoặc số lần đẩy còn lại và lần kế tiếp. */
export function boostSchedule(boost, now = Date.now()) {
  if (boost.refund_status) return 'Dịch vụ dừng trước khi chạy và được hoàn tiền.'
  if (boost.status === 'PAUSED')
    return 'Gian hàng đang bị chế tài. Dịch vụ chạy tiếp với thời gian còn lại khi hết chế tài.'
  if (boost.type === 'BUMP') {
    const done = `Đã đẩy ${boost.bump_count - boost.remaining_bumps}/${boost.bump_count} lần`
    if (!boost.remaining_bumps) return done
    return Date.parse(boost.next_bump_at) > now
      ? `${done}, lần kế tiếp ${moment(boost.next_bump_at)}`
      : `${done}, đẩy tiếp khi tin hiển thị trên sàn`
  }
  if (boost.status === 'EXPIRED') return `Kết thúc ${moment(boost.ends_at)}`
  return Date.parse(boost.starts_at) > now
    ? `Từ ${moment(boost.starts_at)} đến ${moment(boost.ends_at)}`
    : `Đến ${moment(boost.ends_at)}`
}
const count = (value) => new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 1 }).format(value)
/** "12,5 lượt xem, 3 lượt nhấp mỗi ngày"; rỗng khi chưa có số liệu. */
export const effectText = (part) =>
  part
    ? `${count(part.views)} lượt xem, ${count(part.clicks)} lượt nhấp mỗi ngày`
    : 'Chưa có số liệu'
export const payLabel = (item) => `Thanh toán ${formatPrice(item.price)}`
