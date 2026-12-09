<!-- Kho voucher của người mua. -->
<script setup>
import { computed, onMounted, ref } from 'vue'
import { myVouchers } from '../api/voucher.api'
import { useFeedback } from '../composables/useFeedback'
import { voucherSummary } from '../composables/productPresentation'
import DomainFeedback from '../components/DomainFeedback.vue'
import PageHeader from '../components/ui/PageHeader.vue'
import EmptyState from '../components/ui/EmptyState.vue'
import AppIcon from '../components/ui/AppIcon.vue'

// The buyer's voucher wallet: saved from shop pages or earned by missions. At checkout they appear in the
// voucher list, so nothing has to be typed.
const rows = ref(null)
const tab = ref('USABLE')
const tabs = [
  ['USABLE', 'Dùng được'],
  ['SCHEDULED', 'Sắp áp dụng'],
  ['USED', 'Đã dùng'],
  ['EXPIRED', 'Hết hạn'],
]
const { busy, error, run } = useFeedback()
const shown = computed(() => (rows.value || []).filter((row) => row.state === tab.value))
const count = (state) => (rows.value || []).filter((row) => row.state === state).length
const day = (value) => new Date(value).toLocaleDateString('vi-VN')
onMounted(() => run(async () => (rows.value = await myVouchers())))
</script>
<template>
  <section class="buyer-flow">
    <PageHeader
      title="Kho voucher"
      description="Voucher bạn đã lưu và voucher tặng từ ưu đãi khách hàng. Khi thanh toán, chỉ cần chọn — không phải nhập mã."
    />
    <div class="my-vouchers-tabs" role="group" aria-label="Lọc voucher">
      <button
        v-for="[value, label] in tabs"
        :key="value"
        type="button"
        class="btn btn-sm"
        :class="tab === value ? 'btn-primary' : 'btn-outline-secondary'"
        :aria-pressed="tab === value"
        :data-tab="value"
        @click="tab = value"
      >
        {{ label }} ({{ count(value) }})
      </button>
    </div>
    <DomainFeedback :busy="busy" :error="error" />
    <EmptyState
      v-if="rows && !shown.length"
      icon="ticket"
      title="Chưa có voucher ở mục này"
      description="Lưu voucher ở trang gian hàng, hoặc hoàn tất đơn hàng để nhận voucher tặng từ ưu đãi khách hàng."
    >
      <RouterLink class="btn btn-primary" to="/shops">Khám phá gian hàng</RouterLink>
    </EmptyState>
    <ul v-else-if="rows" class="my-vouchers-list">
      <li
        v-for="row in shown"
        :key="row.id"
        class="my-voucher"
        :class="{ 'is-off': row.state !== 'USABLE' }"
        :data-wallet="row.id"
      >
        <span class="my-voucher-icon" aria-hidden="true"><AppIcon name="ticket" :size="22" /></span>
        <div class="my-voucher-body">
          <strong>{{ voucherSummary(row.voucher) }}</strong>
          <span class="small">
            <template v-if="row.voucher.shop"
              >Gian hàng
              <RouterLink :to="`/shops/${row.voucher.shop.slug}`">{{
                row.voucher.shop.name
              }}</RouterLink></template
            ><template v-else>Toàn sàn</template> · HSD {{ day(row.voucher.ends_at) }}
          </span>
          <span class="small text-secondary"
            >{{ row.source === 'MISSION' ? 'Ưu đãi khách hàng' : 'Đã lưu' }} · Mã
            {{ row.voucher.code }}</span
          >
        </div>
      </li>
    </ul>
  </section>
</template>
<style scoped>
.my-vouchers-tabs {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-2);
  margin-bottom: var(--space-3);
}
.my-vouchers-list {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
  gap: var(--space-3);
  margin: 0;
  padding: 0;
  list-style: none;
}
.my-voucher {
  display: flex;
  gap: var(--space-3);
  padding: var(--space-3);
  border: 1px dashed var(--primary);
  border-radius: var(--radius-md);
  background: var(--surface);
}
.my-voucher.is-off {
  opacity: 0.6;
  border-color: var(--border);
}
.my-voucher-icon {
  display: grid;
  place-items: center;
  flex: 0 0 44px;
  height: 44px;
  border-radius: var(--radius-sm);
  background: var(--surface-2);
  color: var(--primary);
}
.my-voucher-body {
  display: grid;
  min-width: 0;
  overflow-wrap: anywhere;
}
</style>
