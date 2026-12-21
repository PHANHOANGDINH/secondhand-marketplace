<!-- Huy hiệu "Gian hàng uy tín". -->
<script setup>
import AppIcon from './AppIcon.vue'

// Completed orders, reviews, the shop's age and no recent sanction (worked out by the server). `compact` shows
// only the icon, for tight places such as a product card; the name stays available to screen readers.
defineProps({ compact: { type: Boolean, default: false } })
</script>
<template>
  <span
    class="trusted-shop"
    :class="{ 'is-compact': compact }"
    title="Gian hàng uy tín: nhiều đơn hoàn tất, được đánh giá cao, không vi phạm"
    data-trusted-shop
    ><AppIcon name="shield" :size="14" /><span :class="{ 'visually-hidden': compact }"
      >Gian hàng uy tín</span
    ></span
  >
</template>
<style scoped>
.trusted-shop {
  display: inline-flex;
  flex: none;
  align-items: center;
  gap: var(--space-1);
  padding: 0.125rem var(--space-2);
  border-radius: var(--radius-pill);
  background: rgba(var(--primary-rgb), 0.1);
  color: var(--primary);
  font-size: var(--font-size-small);
  font-weight: 600;
  line-height: 1.4;
  white-space: nowrap;
}
.trusted-shop.is-compact {
  padding: 0.125rem;
}
</style>
