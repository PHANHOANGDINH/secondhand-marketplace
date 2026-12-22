<!-- Nhãn "Cửa hàng Pro" (gian hàng mua gói Pro). -->
<script setup>
import AppIcon from './AppIcon.vue'

// A paid label, unlike the trusted badge (earned by orders and reviews). `compact`: only "Pro", for product cards.
defineProps({ compact: { type: Boolean, default: false } })
</script>
<template>
  <span class="pro-shop" title="Cửa hàng Pro: gian hàng dùng gói dịch vụ trả phí" data-pro-shop
    ><AppIcon name="store" :size="14" /><span
      ><span :class="{ 'visually-hidden': compact }">Cửa hàng </span>Pro</span
    ></span
  >
</template>
<style scoped>
.pro-shop {
  display: inline-flex;
  flex: none;
  align-items: center;
  gap: var(--space-1);
  padding: 0.125rem var(--space-2);
  border-radius: var(--radius-pill);
  background: var(--inverse);
  color: var(--on-inverse);
  font-size: var(--font-size-small);
  font-weight: 600;
  line-height: 1.4;
  white-space: nowrap;
}
</style>
