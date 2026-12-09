<!-- Việc người bán cần xử lý. -->
<script setup>
import { computed, onMounted, ref } from 'vue'
import { getActionCenter } from '../../api/inventory.api'
import { useFeedback } from '../../composables/useFeedback'
import DomainFeedback from '../DomainFeedback.vue'
import AppIcon from '../ui/AppIcon.vue'
import LteCard from '../lte/LteCard.vue'
import LteInfoBox from '../lte/LteInfoBox.vue'
const data = ref(null)
const { busy, error, run } = useFeedback()
// Most urgent first. "todo" items wait on the seller; the others are for information.
const cards = [
  [
    'orders_requiring_action',
    'Đơn cần xử lý',
    '/seller/orders?action_required=1',
    'receipt',
    true,
    'primary',
  ],
  ['returns_requiring_action', 'Trả hàng cần xử lý', '/seller/returns', 'refresh', true, 'danger'],
  ['offers_requiring_action', 'Trả giá chờ trả lời', '/seller/offers', 'tag', true, 'primary'],
  [
    'auctions_ending_soon',
    'Đấu giá sắp kết thúc',
    '/seller/auctions?ending_soon=1',
    'clock',
    true,
    'warning',
  ],
  [
    'out_of_stock_products',
    'Hết hàng',
    '/seller/inventory?filter=out_of_stock',
    'box',
    true,
    'danger',
  ],
  [
    'low_stock_products',
    'Sắp hết hàng',
    '/seller/inventory?filter=low_stock',
    'box',
    true,
    'warning',
  ],
  [
    'rejected_products',
    'Sản phẩm bị từ chối',
    '/seller/inventory?filter=rejected',
    'flag',
    true,
    'danger',
  ],
  ['pending_products', 'Tin chờ duyệt', '/seller/inventory?filter=pending', 'eye', false, 'dark'],
  [
    'live_auctions',
    'Đấu giá đang diễn ra',
    '/seller/auctions?live_now=1',
    'gavel',
    false,
    'success',
  ],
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
  <LteCard title="Cần xử lý" class="todo">
    <template #tools>
      <button
        type="button"
        class="btn btn-outline-secondary btn-sm btn-icon"
        :disabled="busy"
        @click="load"
      >
        <AppIcon name="refresh" :size="16" />Làm mới
      </button>
    </template>
    <p class="todo-lead" data-todo-summary>
      <template v-if="!data">Tình trạng hiện tại của gian hàng.</template>
      <template v-else-if="waiting"
        ><strong>{{ waiting }}</strong> việc đang chờ bạn, tính đến lúc này.</template
      >
      <template v-else>Không có việc nào đang chờ. Gian hàng đang ổn.</template>
    </p>
    <DomainFeedback :busy="busy" :error="error" />
    <div v-if="data && !error" class="todo-grid">
      <LteInfoBox
        v-for="[key, label, to, icon, todo, tone] in cards"
        :key="key"
        :to="to"
        :label="label"
        :value="data[key] ?? 0"
        :icon="icon"
        :tone="data[key] ? tone : 'muted'"
        :class="{ 'is-hot': todo && data[key] > 0, 'is-zero': !data[key] }"
        :data-todo="key"
      />
    </div>
    <template v-if="data && !error" #footer>
      <p class="todo-note">
        Sắp hết: từ 1 đến {{ data.low_stock_threshold }} sản phẩm. Sắp kết thúc: trong
        {{ data.ending_soon_minutes }} phút. Đơn trực tuyến chỉ cần xử lý khi đã xác nhận thanh
        toán.
      </p>
    </template>
  </LteCard>
</template>
<style scoped>
.todo-lead {
  margin: 0 0 var(--space-3);
  color: var(--muted);
}
.todo-lead strong {
  color: var(--primary-ink);
}
.todo-grid {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: var(--space-3);
}
.todo-grid .is-zero {
  opacity: 0.72;
}
.todo-grid .is-hot {
  box-shadow:
    inset 0 0 0 1px rgba(var(--primary-rgb), 0.3),
    0 1px 3px rgb(var(--shadow-rgb) / 16%);
}
.todo-note {
  margin: 0;
  font-size: var(--font-size-small);
  color: var(--muted);
}
@media (max-width: 1199px) {
  .todo-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}
</style>
