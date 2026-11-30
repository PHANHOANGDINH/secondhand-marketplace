import { read, mutate } from './domain.api'

// Platform commission and the balance with each shop (amount > 0: the platform owes the shop).
export const sellerFinance = async () => (await read('seller/finance')).data
export const adminFinance = async (params) => (await read('admin/finance', params)).data
export const adminShopLedger = async (shopId) => (await read(`admin/finance/shops/${shopId}`)).data
export const recordLedgerPayment = async (shopId, data) =>
  await mutate('post', `admin/finance/shops/${shopId}/payments`, data)
