<!-- Việc người bán cần xử lý. -->
<script setup>
import { computed, onMounted, ref } from 'vue'
import { getActionCenter } from '../../api/inventory.api'
import { useFeedback } from '../../composables/useFeedback'
import DomainFeedback from '../DomainFeedback.vue'
import AppIcon from '../ui/AppIcon.vue'
const data = ref(null)
const { busy, error, run } = useFeedback()
// Most urgent first. "todo" items wait on the seller; the others are for information.
const cards = [
  ['orders_requiring_action', 'Đơn cần xử lý', '/seller/orders?action_required=1', 'receipt', true],
  ['returns_requiring_action', 'Trả hàng cần xử lý', '/seller/returns', 'refresh', true],
  ['offers_requiring_action', 'Trả giá chờ trả lời', '/seller/offers', 'tag', true],
  ['auctions_ending_soon', 'Đấu giá sắp kết thúc', '/seller/auctions?ending_soon=1', 'clock', true],
  ['out_of_stock_products', 'Hết hàng', '/seller/inventory?filter=out_of_stock', 'box', true],
  ['low_stock_products', 'Sắp hết hàng', '/seller/inventory?filter=low_stock', 'box', true],
  ['rejected_products', 'Sản phẩm bị từ chối', '/seller/inventory?filter=rejected', 'flag', true],
  ['pending_products', 'Tin chờ duyệt', '/seller/inventory?filter=pending', 'eye', false],
  ['live_auctions', 'Đấu giá đang diễn ra', '/seller/auctions?live_now=1', 'gavel', false],
]
const waiting = computed(() =>
  data.value
    ? cards.reduce((sum, [key, , , , todo]) => sum + (todo ? Number(data.value[key] || 0) : 0), 0)
    : 0,
)
const load = () =>
  run(async () => {
    data.value = await getActionCenter()
  })
onMounted(load)
</script>
<template>
  <section class="todo" aria-labelledby="seller-actions-title">
    <div class="todo-head">
      <div>
        <h2 id="seller-actions-title" class="todo-title">Cần xử lý</h2>
        <p class="todo-lead" data-todo-summary>
          <template v-if="!data">Tình trạng hiện tại của gian hàng.</template>
          <template v-else-if="waiting"
            >{{ waiting }} việc đang chờ bạn, tính đến lúc này.</template
          >
          <template v-else>Không có việc nào đang chờ. Gian hàng đang ổn.</template>
        </p>
      </div>
      <button
        type="button"
        class="btn btn-outline-secondary btn-sm btn-icon"
        :disabled="busy"
        @click="load"
      >
        <AppIcon name="refresh" :size="16" />Làm mới
      </button>
    </div>
    <DomainFeedback :busy="busy" :error="error" />
    <div v-if="data && !error" class="todo-grid">
      <RouterLink
        v-for="[key, label, to, icon, todo] in cards"
        :key="key"
        :to="to"
        class="todo-item"
        :class="{ 'is-hot': todo && data[key] > 0, 'is-zero': !data[key] }"
        :data-todo="key"
      >
        <span class="todo-icon" aria-hidden="true"><AppIcon :name="icon" :size="18" /></span>
        <span class="todo-text">
          <strong>{{ data[key] ?? 0 }}</strong>
          <span>{{ label }}</span>
        </span>
      </RouterLink>
    </div>
    <p v-if="data && !error" class="todo-note">
      Sắp hết: từ 1 đến {{ data.low_stock_threshold }} sản phẩm. Sắp kết thúc: trong
      {{ data.ending_soon_minutes }} phút. Đơn trực tuyến chỉ cần xử lý khi đã xác nhận thanh toán.
    </p>
  </section>
</template>
<style scoped>
.todo {
  display: grid;
  gap: var(--space-3);
  padding: var(--space-5);
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: var(--radius-lg);
  box-shadow: var(--shadow-card);
}
.todo-head {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  justify-content: space-between;
  gap: var(--space-2);
}
.todo-title {
  margin: 0;
  font-size: 1.1rem;
}
.todo-lead {
  margin: var(--space-1) 0 0;
  color: var(--muted);
}
.todo-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(12.5rem, 1fr));
  gap: var(--space-2);
}
.todo-item {
  display: flex;
  align-items: center;
  gap: var(--space-3);
  min-width: 0;
  padding: var(--space-3);
  color: var(--text);
  text-decoration: none;
  background: var(--surface-2);
  border: 1px solid transparent;
  border-radius: var(--radius-md);
  transition:
    border-color var(--transition-fast),
    background-color var(--transition-fast);
}
.todo-item:hover {
  border-color: var(--border);
}
.todo-item:focus-visible {
  outline: none;
  box-shadow: var(--focus-ring);
}
.todo-item.is-hot {
  background: var(--primary-soft);
  border-color: rgba(var(--primary-rgb), 0.25);
}
.todo-item.is-zero {
  color: var(--muted);
}
.todo-icon {
  display: inline-grid;
  flex: none;
  width: 2.25rem;
  height: 2.25rem;
  place-items: center;
  color: var(--muted);
  background: var(--surface);
  border-radius: var(--radius-sm);
}
.todo-item.is-hot .todo-icon {
  color: var(--on-primary);
  background: var(--primary);
}
.todo-text {
  display: grid;
  min-width: 0;
  line-height: 1.25;
}
.todo-text strong {
  font-family: var(--font-money);
  font-size: 1.3rem;
}
.todo-text span {
  font-size: var(--font-size-small);
}
.todo-note {
  margin: 0;
  font-size: var(--font-size-small);
  color: var(--muted);
}
@media (max-width: 575px) {
  .todo {
    padding: var(--space-4);
  }
  .todo-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
  .todo-item {
    gap: var(--space-2);
    padding: var(--space-2);
  }
  .todo-icon {
    width: 1.9rem;
    height: 1.9rem;
  }
}
</style>
