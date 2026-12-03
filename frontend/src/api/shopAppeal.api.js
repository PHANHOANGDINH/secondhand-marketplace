// Gọi API kháng nghị gian hàng.
import { read, mutate } from './domain.api'

// Reopening a suspended shop: the owner appeals, an administrator decides.
export const getShopAppeal = async () => (await read('seller/shop/appeal')).data
export const submitShopAppeal = async (message) =>
  (await mutate('post', 'seller/shop/appeals', { message })).data
export const listShopAppeals = (params) => read('admin/shop-appeals', params)
export const decideShopAppeal = async (id, data) =>
  (await mutate('post', `admin/shop-appeals/${id}/decide`, { expected_status: 'PENDING', ...data }))
    .data
