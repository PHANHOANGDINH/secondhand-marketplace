<!-- Danh sách gian hàng. -->
<script setup>
import UserAvatar from '../components/ui/UserAvatar.vue'
import ProShopBadge from '../components/ui/ProShopBadge.vue'
import TrustedShopBadge from '../components/ui/TrustedShopBadge.vue'
import { onMounted, ref } from 'vue'
import { listShops } from '../api/shop.api'
import { useFeedback } from '../composables/useFeedback'
import DomainFeedback from '../components/DomainFeedback.vue'
import PageHeader from '../components/ui/PageHeader.vue'
import EmptyState from '../components/ui/EmptyState.vue'
import CollectionPager from '../components/CollectionPager.vue'
const rows = ref([]),
  meta = ref(null),
  search = ref(''),
  mall = ref(false),
  trusted = ref(false)
const { busy, error, run } = useFeedback()
const load = (page = 1) =>
  run(async () => {
    const result = await listShops({
      page,
      search: search.value || undefined,
      // Both ticked: shops that are Mall and trusted.
      mall: mall.value ? 1 : undefined,
      trusted: trusted.value ? 1 : undefined,
    })
    rows.value = result.data
    meta.value = result.meta
  })
onMounted(() => load())
</script>
<template>
  <section class="buyer-flow">
    <PageHeader
      title="Khám phá gian hàng"
      description="Tìm gian hàng và những món đồ đang chờ một hành trình mới."
    />
    <form class="d-flex gap-2 buyer-filter" @submit.prevent="load()">
      <label for="search" class="visually-hidden">Tìm theo tên</label
      ><input
        id="search"
        v-model="search"
        maxlength="100"
        placeholder="Tìm theo tên gian hàng"
        class="form-control"
      /><button class="btn btn-outline-secondary" :disabled="busy">Tìm</button>
    </form>
    <div class="d-flex flex-wrap gap-3 mb-3" role="group" aria-label="Lọc gian hàng">
      <div class="form-check">
        <input
          id="shops-mall"
          v-model="mall"
          class="form-check-input"
          type="checkbox"
          data-filter-mall
          @change="load()"
        />
        <label class="form-check-label" for="shops-mall">Gian hàng Mall</label>
      </div>
      <div class="form-check">
        <input
          id="shops-trusted"
          v-model="trusted"
          class="form-check-input"
          type="checkbox"
          data-filter-trusted
          @change="load()"
        />
        <label class="form-check-label" for="shops-trusted">Gian hàng uy tín</label>
      </div>
    </div>
    <DomainFeedback :busy="busy" :error="error" />
    <EmptyState
      v-if="!rows.length && !busy && !error"
      title="Chưa tìm thấy gian hàng."
      description="Thử tìm với tên khác để khám phá thêm gian hàng."
    />
    <div class="row g-3">
      <article v-for="shop in rows" :key="shop.id" class="col-md-6 col-lg-4">
        <div class="card h-100 public-shop-card">
          <div class="card-body shop-card-body">
            <UserAvatar class="shop-card-picture" :name="shop.name" :url="shop.logo_url || ''" />
            <div class="shop-card-text">
              <h2 class="h5">
                <RouterLink :to="`/shops/${shop.slug}`">{{ shop.name }}</RouterLink>
              </h2>
              <p v-if="shop.is_pro || shop.is_trusted" class="d-flex flex-wrap gap-1">
                <ProShopBadge v-if="shop.is_pro" :tier="shop.mall_tier" /><TrustedShopBadge
                  v-if="shop.is_trusted"
                />
              </p>
              <p class="text-break">{{ shop.description }}</p>
            </div>
          </div>
        </div>
      </article>
    </div>
    <CollectionPager :meta="meta" :busy="busy" @page="load" />
  </section>
</template>
<style scoped>
.shop-card-body {
  display: flex;
  align-items: flex-start;
  gap: var(--space-3);
}
.shop-card-picture {
  flex: none;
  display: grid;
  place-items: center;
  width: 52px;
  height: 52px;
  border-radius: 50%;
  background: var(--accent);
  color: var(--accent-ink);
  font-weight: 800;
}
.shop-card-text {
  flex: 1;
  min-width: 0;
}
</style>
