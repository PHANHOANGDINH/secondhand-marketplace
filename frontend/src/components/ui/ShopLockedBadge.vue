<!-- Nhãn gian hàng đang bị khóa. -->
<script setup>
// A listing that is still ACTIVE but whose shop is suspended: hidden from the marketplace and not buyable
// until the shop is reopened (its own status is kept so it comes back unchanged).
defineProps({ product: { type: Object, required: true } })
</script>
<template>
  <span
    v-if="product.shop_status === 'SUSPENDED' && !['SOLD', 'REJECTED'].includes(product.status)"
    class="buyer-status buyer-status-danger"
    title="Gian hàng đang bị khóa: tin bị ẩn khỏi sàn và không thể mua cho đến khi gian hàng được mở lại."
    data-shop-locked
    >Bị khóa theo gian hàng</span
  >
</template>
