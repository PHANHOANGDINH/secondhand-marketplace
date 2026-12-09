<!-- Hàng ô đếm nhanh đầu trang danh sách, lấy số từ API tổng quan đã có. -->
<script setup>
import { inject, onMounted, ref } from 'vue'
import { getAdminDashboard } from '../../api/admin.api'
import { getActionCenter } from '../../api/inventory.api'
import LteInfoBox from './LteInfoBox.vue'
import { workspaceKey } from './workspace'
// items: [field, label, icon, tone, to]. Admin counts come from the admin overview, seller counts from the action center.
const props = defineProps({
  source: {
    type: String,
    required: true,
    validator: (value) => ['admin', 'seller'].includes(value),
  },
  items: { type: Array, required: true },
})
const areas = { admin: 'Quản trị', seller: 'Kênh người bán' }
// Only inside its own workspace: a buyer page sharing the view neither shows nor fetches it.
const shown = inject(workspaceKey, '') === areas[props.source],
  counts = ref(null)
onMounted(async () => {
  if (!shown) return
  try {
    counts.value = await (props.source === 'admin' ? getAdminDashboard() : getActionCenter())
  } catch {
    // The counts are a shortcut; without them the page itself still works.
    counts.value = null
  }
})
</script>
<template>
  <div v-if="shown && counts" class="lte-counts mb-4">
    <LteInfoBox
      v-for="[field, label, icon, tone, to] in items"
      :key="field"
      :to="to"
      :label="label"
      :value="counts[field] ?? 0"
      :icon="icon"
      :tone="counts[field] ? tone : 'muted'"
      :data-count="field"
    />
  </div>
</template>
<style scoped>
.lte-counts {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(15rem, 100%), 1fr));
  gap: var(--space-3);
}
@media (max-width: 575px) {
  .lte-counts {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}
</style>
