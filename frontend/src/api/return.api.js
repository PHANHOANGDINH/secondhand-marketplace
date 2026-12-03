// Gọi API trả hàng.
import { read, mutate } from './domain.api'

// Returns after delivery. Amounts come from the server; the screens only show them.
/** `form`: FormData with quantity, reason, description, images[] and (cash on delivery) refund_account. */
export const requestReturn = async (itemId, form) =>
  (await mutate('post', `order-items/${itemId}/returns`, form)).data
export const buyerReturnAction = async (id, data) =>
  (await mutate('post', `returns/${id}/actions`, data)).data
export const listSellerReturns = (params) => read('seller/returns', params)
export const sellerReturnAction = async (id, data) =>
  (await mutate('post', `seller/returns/${id}/actions`, data)).data
export const listAdminReturns = (params) => read('admin/returns', params)
export const adminReturnAction = async (id, data) =>
  (await mutate('post', `admin/returns/${id}/actions`, data)).data
export const returnActionFor = {
  buyer: buyerReturnAction,
  seller: sellerReturnAction,
  admin: adminReturnAction,
}
