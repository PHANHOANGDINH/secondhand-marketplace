// Gọi API tiền sàn chuyển cho gian hàng, đóng và mở lại gian hàng.
import { read, mutate } from './domain.api'

// What the platform holds for each shop and transfers to it (amount > 0: the platform owes the shop).
export const sellerFinance = async () => (await read('seller/finance')).data
export const adminFinance = async (params) => (await read('admin/finance', params)).data
export const adminShopLedger = async (shopId) => (await read(`admin/finance/shops/${shopId}`)).data
export const recordLedgerPayment = async (shopId, data) =>
  await mutate('post', `admin/finance/shops/${shopId}/payments`, data)
// Closing and reopening the shop (expected_status guards against a stale page).
export const closeShop = async (reason) =>
  (await mutate('post', 'seller/shop/close', { expected_status: 'ACTIVE', reason })).data
export const reopenShop = async () =>
  (await mutate('post', 'seller/shop/reopen', { expected_status: 'CLOSED' })).data
