<!-- Gợi ý cho bạn: sản phẩm và gian hàng theo 10 thao tác gần nhất. -->
<script setup>
import { computed, ref, watch } from 'vue'
import { useAuthStore } from '../stores/auth'
import { listForYou } from '../api/recommendation.api'
import ProductCard from './ProductCard.vue'
import SkeletonState from './ui/SkeletonState.vue'
import TrustedShopBadge from './ui/TrustedShopBadge.vue'

// The server reads what the user just viewed, searched and put in the cart; guests and new users get best
// sellers and new listings. `exclude` drops the product being viewed (its view may not be recorded yet), and
// `reloadKey` asks again when the page shows another product.
const props = defineProps({
  limit: { type: Number, default: 8 },
  exclude: { type: String, default: '' },
  reloadKey: { type: [String, Number], default: '' },
})
const auth = useAuthStore(),
  result = ref(null),
  busy = ref(false)
const products = computed(() =>
  (result.value?.products || []).filter((product) => product.slug !== props.exclude),
)
const shops = computed(() => result.value?.shops || [])
let sequence = 0
async function load() {
  const current = ++sequence
  busy.value = true
  try {
    const data = await listForYou(props.limit + (props.exclude ? 1 : 0))
    if (current === sequence) result.value = data
  } catch {
    // Optional: on failure the section stays hidden.
    if (current === sequence) result.value = null
  } finally {
    if (current === sequence) busy.value = false
  }
}
watch(() => [props.reloadKey, auth.user?.id], load, { immediate: true })
</script>
<template>
  <section
    v-if="busy || products.length || shops.length"
    class="for-you"
    aria-labelledby="for-you-title"
    :aria-busy="busy"
    data-for-you
  >
    <header class="for-you-header">
      <h2 id="for-you-title" class="h4 for-you-title">Gợi ý cho bạn</h2>
      <p v-if="result" class="for-you-note" data-for-you-note>
        {{
          result.personalized
            ? 'Dựa trên những món bạn vừa xem, tìm và thêm vào giỏ.'
            : 'Món bán chạy và mới đăng trên sàn.'
        }}
      </p>
    </header>
    <SkeletonState v-if="busy && !result" :count="4" label="Đang tải gợi ý cho bạn…" />
    <template v-else>
      <ul v-if="shops.length" class="for-you-shops" aria-label="Gian hàng gợi ý">
        <li v-for="shop in shops" :key="shop.id">
          <RouterLink :to="`/shops/${shop.slug}`" class="for-you-shop" :data-for-you-shop="shop.id"
            ><span class="for-you-shop-name">{{ shop.name }}</span
            ><TrustedShopBadge v-if="shop.is_trusted" compact
          /></RouterLink>
        </li>
      </ul>
      <div class="row g-3">
        <div
          v-for="product in products.slice(0, limit)"
          :key="product.id"
          class="col-6 col-md-4 col-lg-3"
        >
          <ProductCard :product="product" />
        </div>
      </div>
    </template>
  </section>
</template>
<style scoped>
.for-you {
  margin-block: clamp(1.5rem, 4vw, 3rem);
}
.for-you-header {
  margin-bottom: var(--space-4);
}
.for-you-title {
  margin: 0;
  font-size: 1.35rem;
  font-weight: 800;
  letter-spacing: -0.02em;
}
.for-you-note {
  margin: var(--space-1) 0 0;
  color: var(--muted);
  font-size: var(--font-size-small);
}
.for-you-shops {
  /* Holds the screen-reader name of the trusted badge (absolutely placed) inside the scrolling row,
     otherwise it would widen the whole page on a phone. */
  position: relative;
  display: flex;
  gap: var(--space-2);
  margin: 0 0 var(--space-4);
  padding: 0 0 var(--space-1);
  overflow-x: auto;
  list-style: none;
  scrollbar-width: thin;
}
.for-you-shop {
  display: inline-flex;
  align-items: center;
  gap: var(--space-2);
  min-height: var(--control-height);
  max-width: 16rem;
  padding: 0 var(--space-3);
  border: 1px solid var(--border);
  border-radius: var(--radius-pill);
  color: var(--text);
  text-decoration: none;
  white-space: nowrap;
}
.for-you-shop:hover {
  border-color: var(--primary);
  color: var(--primary);
}
.for-you-shop:focus-visible {
  outline: var(--focus-ring);
  outline-offset: 2px;
}
.for-you-shop-name {
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
}
</style>
