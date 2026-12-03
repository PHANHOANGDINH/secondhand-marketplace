// Tên và trạng thái gian hàng trên khung người bán.
import { inject, watch } from 'vue'
export const sellerIdentityKey = Symbol('seller-shop-presentation')
// Chuyển thông tin gian hàng của trang lên khung người bán.
// Display only metadata already loaded by the current page; no additional requests.
export function useSellerIdentity(source) {
  const identity = inject(sellerIdentityKey, null)
  watch(
    source,
    (shop) => {
      if (identity) identity.value = shop ? { name: shop.name, status: shop.status } : null
    },
    { immediate: true },
  )
}
