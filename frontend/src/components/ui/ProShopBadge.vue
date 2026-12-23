<!-- Nhãn "Mall Đồng / Mall Bạc / Mall Vàng" (gian hàng mua gói Mall). -->
<script setup>
import { computed } from 'vue'
import AppIcon from './AppIcon.vue'
import { mallTierLabel } from '../../composables/servicePresentation'

// A paid label, unlike the trusted badge (earned by orders and reviews). `tier`: the API's mall_tier (BRONZE, SILVER,
// GOLD; missing means Mall Đồng, as for a Pro shop bought before the tiers). `compact`: only "Mall" for product cards,
// the tier shown by the colour and read out to screen readers.
const props = defineProps({
  compact: { type: Boolean, default: false },
  tier: { type: String, default: 'BRONZE' },
})
const tier = computed(() =>
  ['BRONZE', 'SILVER', 'GOLD'].includes(props.tier) ? props.tier : 'BRONZE',
)
const words = computed(() => mallTierLabel(tier.value).replace(/^Mall /, ''))
</script>
<template>
  <span
    class="pro-shop"
    :class="`tier-${tier.toLowerCase()}`"
    :title="`${mallTierLabel(tier)}: gian hàng dùng gói Mall trả phí`"
    data-pro-shop
    :data-mall-tier="tier"
    ><AppIcon name="store" :size="14" /><span
      >Mall<span :class="{ 'visually-hidden': compact }">{{ ` ${words}` }}</span></span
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
/* White text stays above 4.5:1 on each tier colour. */
.pro-shop.tier-bronze {
  background: #8a4f24;
  color: #fff;
}
.pro-shop.tier-silver {
  background: #56616f;
  color: #fff;
}
.pro-shop.tier-gold {
  background: #8a6200;
  color: #fff;
}
</style>
