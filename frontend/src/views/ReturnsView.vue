<!-- Yêu cầu trả hàng (người bán và quản trị). -->
<script setup>
import WorkspaceCounts from '../components/lte/WorkspaceCounts.vue'
import { onMounted, ref, watch } from 'vue'
import { listAdminReturns, listSellerReturns } from '../api/return.api'
import { useFeedback } from '../composables/useFeedback'
import { returnStatusLabels } from '../utils/labels'
import DomainFeedback from '../components/DomainFeedback.vue'
import CollectionPager from '../components/CollectionPager.vue'
import PageHeader from '../components/ui/PageHeader.vue'
import EmptyState from '../components/ui/EmptyState.vue'
import IconButton from '../components/ui/IconButton.vue'
import ReturnCard from '../components/returns/ReturnCard.vue'

// Returns to handle: the seller's own shops, or (admin, to look only) every shop. Returns are settled between
// the buyer and the seller; a disagreement comes to the administrators as a report about the shop.
const props = defineProps({ admin: Boolean })
const role = props.admin ? 'admin' : 'seller'
const result = ref(null)
const status = ref('')
const { busy, error, run } = useFeedback()
async function load(page = 1) {
  await run(async () => {
    result.value = await (props.admin ? listAdminReturns : listSellerReturns)({
      page,
      per_page: 20,
      ...(status.value ? { status: status.value } : {}),
    })
  })
}
function updated(next) {
  const rows = result.value?.data || []
  const index = rows.findIndex((row) => row.id === next.id)
  if (index >= 0) rows.splice(index, 1, next)
}
watch(status, () => load())
onMounted(() => load())
</script>
<template>
  <section>
    <PageHeader
      title="Trả hàng"
      :eyebrow="admin ? 'Quản trị' : 'Không gian người bán'"
      :description="
        admin
          ? 'Xem yêu cầu trả hàng toàn sàn. Người mua và người bán tự giải quyết; bất đồng được gửi thành tố cáo gian hàng.'
          : 'Yêu cầu trả hàng của người mua: phản hồi trong 48 giờ, nhận lại hàng và tự chuyển khoản hoàn tiền.'
      "
    />
    <WorkspaceCounts
      source="seller"
      :items="[['returns_requiring_action', 'Trả hàng cần xử lý', 'refresh', 'danger', null]]"
    />
    <div class="returns-toolbar">
      <label class="visually-hidden" for="returns-status">Lọc theo trạng thái</label>
      <select id="returns-status" v-model="status" class="form-select returns-filter">
        <option value="">Tất cả trạng thái</option>
        <option v-for="(label, value) in returnStatusLabels" :key="value" :value="value">
          {{ label }}
        </option>
      </select>
      <IconButton
        class="btn btn-outline-secondary"
        icon="refresh"
        label="Tải lại"
        :disabled="busy"
        @click="load()"
      />
    </div>
    <DomainFeedback :busy="busy" :error="error" />
    <EmptyState
      v-if="result && !result.data.length"
      icon="refresh"
      title="Chưa có yêu cầu trả hàng"
      :description="
        status ? 'Không có yêu cầu nào ở trạng thái này.' : 'Yêu cầu trả hàng mới sẽ hiện ở đây.'
      "
    />
    <div v-else-if="result" class="returns-list">
      <ReturnCard
        v-for="ret in result.data"
        :key="ret.id"
        :ret="ret"
        :role="role"
        show-order
        @updated="updated"
      />
    </div>
    <CollectionPager :meta="result?.meta" :busy="busy" @page="load" />
  </section>
</template>
<style scoped>
.returns-toolbar {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-2);
  margin-bottom: var(--space-3);
}
.returns-filter {
  width: auto;
  min-width: 220px;
}
.returns-list {
  display: grid;
  /* Cards as wide as the page, never as wide as a long order code. */
  grid-template-columns: minmax(0, 1fr);
  gap: var(--space-3);
}
</style>
