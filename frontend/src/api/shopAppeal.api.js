// Gọi API kháng nghị gian hàng.
import { read, mutate } from './domain.api'

// Reopening a suspended shop, or one sanction (once each): the owner appeals, an administrator decides.
export const getShopAppeal = async () => (await read('seller/shop/appeal')).data
export const submitShopAppeal = async (message, sanctionId = null) =>
  (
    await mutate(
      'post',
      'seller/shop/appeals',
      sanctionId ? { message, sanction_id: sanctionId } : { message },
    )
  ).data
export const listShopAppeals = (params) => read('admin/shop-appeals', params)
export const decideShopAppeal = async (id, data) =>
  (await mutate('post', `admin/shop-appeals/${id}/decide`, { expected_status: 'PENDING', ...data }))
    .data
