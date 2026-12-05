<!-- Sản phẩm gợi ý, tương tự hoặc mới nhất. -->
<script setup>
import { computed, ref, watch } from 'vue'
import { useAuthStore } from '../stores/auth'
import { listRecommendations, listSimilarProducts } from '../api/recommendation.api'
import { listProducts } from '../api/product.api'
import ProductCard from './ProductCard.vue'
import SkeletonState from './ui/SkeletonState.vue'
import AppIcon from './ui/AppIcon.vue'
// Without a slug: personal recommendations. With a slug: products similar to that one.
// `latest` shows the newest public listings instead.
const props = defineProps({
  title: { type: String, required: true },
  slug: { type: String, default: '' },
  limit: { type: Number, default: 12 },
  latest: Boolean,
  moreTo: { type: [String, Object], default: null },
  moreLabel: { type: String, default: 'Xem tất cả' },
  // When the list does not fill a desktop row of four, the rest of the row becomes a link to browse further.
  fillTo: { type: [String, Object], default: null },
  fillLabel: { type: String, default: 'Xem thêm sản phẩm' },
})
const auth = useAuthStore(),
  rows = ref([]),
  busy = ref(false)
// Columns (of 12) left empty in the last desktop row; 0 when the row is full.
const spare = computed(() => (rows.value.length % 4 ? 12 - (rows.value.length % 4) * 3 : 0))
const headingId = props.latest
  ? 'latest-products-title'
  : props.slug
    ? 'similar-products-title'
    : 'recommendations-title'
const fetchRows = async () =>
  props.latest
    ? (await listProducts({ sort: 'newest', per_page: props.limit })).data
    : props.slug
      ? listSimilarProducts(props.slug, props.limit)
      : listRecommendations(props.limit)
let sequence = 0
async function load() {
  const current = ++sequence
  busy.value = true
  rows.value = []
  try {
    const result = await fetchRows()
    if (current === sequence) rows.value = Array.isArray(result) ? result : []
  } catch {
    // Suggestions are optional: on failure the section simply stays hidden.
    if (current === sequence) rows.value = []
  } finally {
    if (current === sequence) busy.value = false
  }
}
watch(() => [props.slug, auth.user?.id], load, { immediate: true })
</script>
<template>
  <section
    v-if="busy || rows.length"
    class="product-suggestions"
    :aria-labelledby="headingId"
    :aria-busy="busy"
  >
    <header class="product-suggestions-header">
      <h2 :id="headingId" class="h4 product-suggestions-title">{{ title }}</h2>
      <RouterLink v-if="moreTo && rows.length" :to="moreTo" class="product-suggestions-more">{{
        moreLabel
      }}</RouterLink>
    </header>
    <SkeletonState v-if="busy" :count="4" :label="`Đang tải ${title.toLowerCase()}…`" />
    <div v-else class="row g-3">
      <div v-for="product in rows" :key="product.id" class="col-6 col-md-4 col-lg-3">
        <ProductCard :product="product" />
      </div>
      <div v-if="fillTo && spare" :class="`col-12 col-lg-${spare}`" data-suggestions-fill>
        <RouterLink :to="fillTo" class="product-suggestions-fill">
          <span class="product-suggestions-fill-icon" aria-hidden="true"
            ><AppIcon name="grid" :size="24"
          /></span>
          <strong>{{ fillLabel }}</strong>
          <span>Còn nhiều món đồ khác đang chờ chủ mới, lọc theo khu vực, tình trạng và giá.</span>
          <span class="product-suggestions-fill-go"
            >Khám phá <AppIcon name="arrowRight" :size="16"
          /></span>
        </RouterLink>
      </div>
    </div>
  </section>
</template>
<style scoped>
.product-suggestions-fill {
  display: grid;
  align-content: center;
  justify-items: start;
  gap: var(--space-2);
  height: 100%;
  min-height: 12rem;
  padding: clamp(1.25rem, 3vw, 2.5rem);
  border-radius: var(--radius-xl);
  background: var(--field);
  color: var(--on-field);
  text-decoration: none;
  transition: transform var(--transition-fast);
}
.product-suggestions-fill:hover {
  transform: translateY(-2px);
}
.product-suggestions-fill:focus-visible {
  outline: var(--focus-ring);
  outline-offset: 3px;
}
.product-suggestions-fill-icon {
  display: grid;
  place-items: center;
  width: 48px;
  height: 48px;
  border-radius: var(--radius-md);
  background: rgb(255 255 255 / 12%);
}
.product-suggestions-fill strong {
  font-family: var(--font-display);
  font-size: clamp(1.3rem, 2.4vw, 1.9rem);
  font-weight: 500;
  line-height: 1.15;
}
.product-suggestions-fill > span:not([class]) {
  max-width: 44ch;
  color: var(--on-field-muted);
}
.product-suggestions-fill-go {
  display: inline-flex;
  align-items: center;
  gap: var(--space-2);
  margin-top: var(--space-2);
  padding: 0.55rem 1.1rem;
  border-radius: var(--radius-pill);
  background: var(--on-field);
  color: var(--field);
  font-weight: 600;
}
@media (prefers-reduced-motion: reduce) {
  .product-suggestions-fill {
    transition: none;
  }
}
.product-suggestions {
  margin-block: clamp(1.5rem, 4vw, 3rem);
}
.product-suggestions-header {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: var(--space-3);
  margin-bottom: var(--space-4);
}
.product-suggestions-title {
  margin: 0;
  font-size: 1.35rem;
  font-weight: 800;
  letter-spacing: -0.02em;
}
.product-suggestions-more {
  display: inline-flex;
  align-items: center;
  min-height: 44px;
  font-size: 0.85rem;
  font-weight: 700;
  text-decoration: none;
}
</style>
