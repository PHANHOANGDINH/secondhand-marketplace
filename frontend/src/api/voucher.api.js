// Gọi API voucher, kho voucher và nhiệm vụ.
import { read, mutate } from './domain.api'
// Price preview for the cart (or the selected cart lines) with voucher codes. Writes nothing.
export const previewCheckout = async (body) => (await mutate('post', 'checkout/preview', body)).data
const area = (admin) => (admin ? 'admin/vouchers' : 'seller/vouchers')
export const listVouchers = (admin, params) => read(area(admin), params)
export const createVoucher = async (admin, data) => (await mutate('post', area(admin), data)).data
export const updateVoucher = async (admin, id, data) =>
  (await mutate('patch', `${area(admin)}/${id}`, data)).data
export const deactivateVoucher = async (admin, id) =>
  (await mutate('delete', `${area(admin)}/${id}`)).data
// Wallet and picking vouchers instead of typing codes.
export const voucherOptions = async (body) => (await mutate('post', 'checkout/vouchers', body)).data
export const myVouchers = async () => (await read('me/vouchers')).data
export const saveVoucher = async (id) => (await mutate('post', `vouchers/${id}/save`)).data
export const shopVouchers = async (slug) => (await read(`shops/${encodeURIComponent(slug)}/vouchers`)).data
const missionArea = (admin) => (admin ? 'admin/voucher-missions' : 'seller/voucher-missions')
export const listMissions = async (admin) => (await read(missionArea(admin))).data
export const createMission = async (admin, data) => (await mutate('post', missionArea(admin), data)).data
export const setMissionStatus = async (admin, id, data) =>
  (await mutate('patch', `${missionArea(admin)}/${id}/status`, data)).data
