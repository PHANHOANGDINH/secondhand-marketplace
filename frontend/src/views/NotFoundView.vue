<!-- Trang không tìm thấy (404). -->
<script setup>
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import AppIcon from '../components/ui/AppIcon.vue'
// A lost visitor gets a way back in: a search, the two main exits and the main areas of the marketplace.
const router = useRouter()
const keyword = ref('')
const places = [
  { to: '/auctions', icon: 'gavel', label: 'Sàn đấu giá' },
  { to: '/shops', icon: 'store', label: 'Gian hàng' },
  { to: '/help', icon: 'message', label: 'Trợ giúp' },
]
const search = () =>
  router.push({ path: '/products', query: keyword.value.trim() ? { q: keyword.value.trim() } : {} })
</script>
<template>
  <section class="not-found" aria-labelledby="not-found-title">
    <div class="not-found-art" aria-hidden="true">
      <span class="not-found-digit">4</span>
      <span class="not-found-box"><AppIcon name="box" :size="56" /></span>
      <span class="not-found-digit">4</span>
    </div>
    <h1 id="not-found-title">Không tìm thấy trang</h1>
    <p class="not-found-lead">
      Đường dẫn này không tồn tại, hoặc món đồ đã tìm được chủ mới. Bạn có thể quay về trang chủ
      hoặc tìm sản phẩm.
    </p>
    <form class="not-found-search" role="search" aria-label="Tìm sản phẩm" @submit.prevent="search">
      <label class="visually-hidden" for="not-found-q">Tìm món đồ</label>
      <AppIcon name="search" :size="18" />
      <input
        id="not-found-q"
        v-model="keyword"
        type="search"
        placeholder="Bạn đang tìm món đồ gì?"
      />
      <button type="submit" class="btn btn-primary">Tìm</button>
    </form>
    <div class="not-found-actions">
      <RouterLink to="/" class="btn btn-outline-secondary">Trang chủ</RouterLink>
      <RouterLink to="/products" class="btn btn-primary">Xem sản phẩm</RouterLink>
    </div>
    <nav class="not-found-places" aria-label="Đi tới khu vực khác">
      <RouterLink v-for="place in places" :key="place.to" :to="place.to" class="not-found-place"
        ><AppIcon :name="place.icon" :size="20" />{{ place.label }}</RouterLink
      >
    </nav>
  </section>
</template>
<style scoped>
.not-found {
  display: grid;
  /* One column no wider than the card: the search field's natural width would widen it on a phone. */
  grid-template-columns: minmax(0, 1fr);
  justify-items: center;
  align-content: center;
  gap: var(--space-4);
  min-height: min(70dvh, 40rem);
  margin-block: var(--space-6);
  padding: clamp(1.5rem, 5vw, 3.5rem);
  border-radius: 32px;
  background: var(--surface);
  border: 1px solid var(--border);
  text-align: center;
}
.not-found-art {
  display: flex;
  align-items: center;
  gap: clamp(0.5rem, 2vw, 1rem);
  color: var(--primary);
}
.not-found-digit {
  font-family: var(--font-display);
  font-size: clamp(5rem, 14vw, 9rem);
  font-weight: 500;
  line-height: 0.9;
}
.not-found-box {
  display: grid;
  place-items: center;
  width: clamp(5rem, 13vw, 8rem);
  aspect-ratio: 1;
  border-radius: 50%;
  background: var(--field);
  color: var(--on-field);
  transform: rotate(-8deg);
}
.not-found h1 {
  margin: var(--space-2) 0 0;
  font-family: var(--font-display);
  font-size: clamp(1.6rem, 3vw, 2.2rem);
  font-weight: 600;
}
.not-found-lead {
  max-width: 52ch;
  margin: 0;
  color: var(--muted);
  line-height: 1.6;
}
.not-found-search {
  display: flex;
  align-items: center;
  gap: var(--space-2);
  width: min(32rem, 100%);
  padding: 0.35rem 0.35rem 0.35rem 1rem;
  border: 1px solid var(--border);
  border-radius: var(--radius-pill);
  background: var(--surface-2);
  color: var(--muted);
}
.not-found-search:focus-within {
  outline: var(--focus-ring);
  outline-offset: 2px;
}
.not-found-search input {
  flex: 1;
  min-width: 0;
  min-height: 40px;
  border: 0;
  background: transparent;
  color: var(--text);
  outline: none;
}
.not-found-search .btn,
.not-found-actions .btn {
  min-height: var(--control-height);
  padding-inline: var(--space-5);
  border-radius: var(--radius-pill);
  font-weight: 600;
}
.not-found-actions,
.not-found-places {
  display: flex;
  flex-wrap: wrap;
  justify-content: center;
  gap: var(--space-2);
}
.not-found-places {
  margin-top: var(--space-2);
  padding-top: var(--space-4);
  border-top: 1px solid var(--border);
}
.not-found-place {
  display: inline-flex;
  align-items: center;
  gap: var(--space-2);
  min-height: var(--control-height);
  padding: 0 var(--space-4);
  border-radius: var(--radius-pill);
  background: var(--primary-soft);
  color: var(--primary-ink);
  font-weight: 600;
  text-decoration: none;
}
.not-found-place:hover {
  background: var(--primary);
  color: var(--on-primary);
}
</style>
