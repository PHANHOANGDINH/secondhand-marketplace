<!-- Vài món khác của cùng gian hàng, hiển thị gọn ở cột bên phải trang sản phẩm. -->
<script setup>
import { ref, watch } from 'vue'
import { listProducts } from '../api/product.api'
import { formatPrice } from '../composables/productPresentation'
import ProductPhoto from './ProductPhoto.vue'
import AppIcon from './ui/AppIcon.vue'
// Up to three other public listings of the seller, newest first. Optional: hidden while loading,
// when the shop has nothing else, or when the request fails.
const props = defineProps({
  shopId: { type: [String, Number], required: true },
  shopSlug: { type: String, default: '' },
  exclude: { type: String, default: '' },
})
const rows = ref([])
let sequence = 0
async function load() {
  const current = ++sequence
  rows.value = []
  try {
    const result = await listProducts({ shop: props.shopId, sort: 'newest', per_page: 4 })
    const list = Array.isArray(result?.data) ? result.data : []
    if (current === sequence)
      rows.value = list.filter((item) => item?.slug && item.slug !== props.exclude).slice(0, 3)
  } catch {
    if (current === sequence) rows.value = []
  }
}
watch(() => [props.shopId, props.exclude], load, { immediate: true })
</script>
<template>
  <section v-if="rows.length" class="shop-more" aria-labelledby="shop-more-title" data-shop-more>
    <header class="shop-more-header">
      <h2 id="shop-more-title">Cùng gian hàng</h2>
      <RouterLink v-if="shopSlug" :to="`/shops/${shopSlug}`" class="shop-more-all"
        >Xem tất cả <AppIcon name="arrowRight" :size="14"
      /></RouterLink>
    </header>
    <ul class="shop-more-list">
      <li v-for="item in rows" :key="item.slug">
        <RouterLink :to="`/products/${item.slug}`" class="shop-more-item">
          <span class="shop-more-photo"
            ><ProductPhoto :src="item.primary_image?.url" :alt="item.name" fit="cover"
          /></span>
          <span class="shop-more-text">
            <span class="shop-more-name">{{ item.name }}</span>
            <span class="shop-more-price">{{
              formatPrice(item.auction?.current_price || item.price)
            }}</span>
          </span>
          <AppIcon name="chevronRight" :size="16" class="shop-more-go" />
        </RouterLink>
      </li>
    </ul>
  </section>
</template>
<style scoped>
.shop-more {
  display: grid;
  gap: var(--space-3);
}
.shop-more-header {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: var(--space-3);
}
.shop-more-header h2 {
  margin: 0;
  font-family: var(--font-display);
  font-size: 1.15rem;
  font-weight: 600;
}
.shop-more-all {
  display: inline-flex;
  align-items: center;
  gap: var(--space-1);
  font-size: var(--font-size-small);
  font-weight: 600;
}
.shop-more-list {
  display: grid;
  gap: var(--space-2);
  margin: 0;
  padding: 0;
  list-style: none;
}
.shop-more-item {
  display: grid;
  grid-template-columns: 56px minmax(0, 1fr) auto;
  align-items: center;
  gap: var(--space-3);
  min-height: var(--control-height);
  padding: var(--space-2);
  border-radius: var(--radius-md);
  background: var(--surface-2);
  color: var(--text);
  text-decoration: none;
  transition: background-color var(--transition-fast);
}
.shop-more-item:hover {
  background: var(--primary-soft);
}
.shop-more-item:focus-visible {
  outline: var(--focus-ring);
  outline-offset: 2px;
}
.shop-more-photo {
  display: block;
  overflow: hidden;
  width: 56px;
  height: 56px;
  border-radius: var(--radius-sm);
  background: var(--surface);
}
.shop-more-text {
  display: grid;
  min-width: 0;
}
.shop-more-name {
  overflow: hidden;
  font-size: var(--font-size-body);
  font-weight: 500;
  white-space: nowrap;
  text-overflow: ellipsis;
}
.shop-more-price {
  color: var(--price);
  font-weight: 700;
  font-variant-numeric: tabular-nums;
}
.shop-more-go {
  color: var(--muted);
}
</style>
