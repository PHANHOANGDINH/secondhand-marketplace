// Gọi API hoa hồng, phí sàn và công nợ.
import { read, mutate } from './domain.api'

// Platform commission and the balance with each shop (amount > 0: the platform owes the shop).
export const sellerFinance = async () => (await read('seller/finance')).data
export const adminFinance = async (params) => (await read('admin/finance', params)).data
export const adminShopLedger = async (shopId) => (await read(`admin/finance/shops/${shopId}`)).data
export const recordLedgerPayment = async (shopId, data) =>
  await mutate('post', `admin/finance/shops/${shopId}/payments`, data)
// The platform fee is paid by bank transfer to the platform's QR code; the seller reports it (FormData: amount,
// reference, note, receipt photo) and an administrator confirms or rejects it.
export const submitFeeClaim = async (form) =>
  (await mutate('post', 'seller/finance/fee-claims', form)).data
export const decideFeeClaim = async (id, data) =>
  (await mutate('post', `admin/finance/fee-claims/${id}/decide`, data)).data
// The official shop's deposit, paid through ZaloPay (the answer carries the ZaloPay page to open).
export const startDeposit = async (amount) =>
  (await mutate('post', 'seller/deposits', { amount })).data
export const syncDeposit = async (id) => await mutate('post', `seller/deposits/${id}/query`)
// Closing and reopening the shop (expected_status guards against a stale page).
export const closeShop = async (reason) =>
  (await mutate('post', 'seller/shop/close', { expected_status: 'ACTIVE', reason })).data
export const reopenShop = async () =>
  (await mutate('post', 'seller/shop/reopen', { expected_status: 'CLOSED' })).data
// Closed shops whose deposit is due back; the administrator records the refund paid by hand.
export const depositRefunds = async () => (await read('admin/deposits/refunds')).data
export const refundDeposit = async (shopId, data) =>
  (await mutate('post', `admin/deposits/${shopId}/refund`, data)).data
