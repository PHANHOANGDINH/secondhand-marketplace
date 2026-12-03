// Nhãn và bước tiếp theo của đơn hàng.
export { orderStatusLabels as orderStatuses, paymentStatusLabels as paymentStatuses } from '../utils/labels'
export const nextOrderStatus = {
  PENDING: 'CONFIRMED',
  CONFIRMED: 'PROCESSING',
  PROCESSING: 'SHIPPING',
  SHIPPING: 'COMPLETED',
}
