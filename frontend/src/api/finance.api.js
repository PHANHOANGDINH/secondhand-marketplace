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
