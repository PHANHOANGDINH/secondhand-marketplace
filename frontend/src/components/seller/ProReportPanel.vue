<!-- Người bán: hiệu quả tin của Gian hàng Mall (lượt đẩy tin miễn phí mỗi tháng, lượt xem và lượt nhấp theo tin). -->
<script setup>
import { computed, ref, watch } from 'vue'
import { freeBump, getListingReport } from '../../api/service.api'
import { useFeedback } from '../../composables/useFeedback'
import AppIcon from '../ui/AppIcon.vue'
import DomainFeedback from '../DomainFeedback.vue'
import EmptyState from '../ui/EmptyState.vue'

const props = defineProps({ shop: { type: Object, required: true } })
const emit = defineEmits(['changed'])
const days = ref(30),
  report = ref(null)
const { busy: saving, error, success, run } = useFeedback()
const rows = computed(() => report.value?.listings || [])
// Free bumps of this Vietnam month (null when no Mall package is running); unused ones do not carry over.
const free = ref(props.shop.free_bumps || null)
const bumping = ref('')
watch(
  () => props.shop.free_bumps,
  (value) => {
    free.value = value || null
  },
)
const bump = (row) =>
  run(async () => {
    bumping.value = row.id
    try {
      free.value = await freeBump(row.id)
      emit('changed')
    } finally {
      bumping.value = ''
    }
  }, `Đã đẩy tin “${row.name}” lên đầu.`)
const loadReport = async () => {
  if (props.shop.is_pro) report.value = await getListingReport(days.value).catch(() => null)
}
watch([() => props.shop.is_pro, days], loadReport, { immediate: true })
</script>
<template>
  <section class="workspace-panel" aria-labelledby="pro-report-title" data-pro-report>
    <div class="workspace-panel-heading pro-report-head">
      <h2 id="pro-report-title">Lượt xem và lượt nhấp theo tin</h2>
      <template v-if="shop.is_pro">
        <label class="visually-hidden" for="pro-days">Khoảng thời gian</label>
        <select id="pro-days" v-model.number="days" class="form-select w-auto">
          <option :value="7">7 ngày</option>
          <option :value="30">30 ngày</option>
          <option :value="90">90 ngày</option>
        </select>
      </template>
    </div>
    <EmptyState
      v-if="!shop.is_pro"
      icon="chart"
      title="Dành cho Gian hàng Mall"
      description="Gian hàng Mall xem được lượt xem, lượt nhấp của từng tin và có lượt đẩy tin miễn phí mỗi tháng (Mall Đồng 5, Mall Bạc 15, Mall Vàng 30)."
      data-pro-report-locked
    >
      <RouterLink to="/seller/services/pro" class="btn btn-primary"
        >Xem gói Gian hàng Mall</RouterLink
      >
    </EmptyState>
    <template v-else>
      <DomainFeedback :busy="saving" :error="error" :success="success" />
      <p v-if="free" class="pro-free" data-free-bumps>
        <AppIcon name="bolt" :size="18" />
        <span
          >Lượt đẩy tin miễn phí tháng này: còn <strong>{{ free.left }}/{{ free.allowance }}</strong
          >. Lượt chưa dùng không cộng dồn sang tháng sau.</span
        >
      </p>
      <div v-if="rows.length" class="table-responsive">
        <table class="table align-middle" data-report>
          <thead>
            <tr>
              <th scope="col">Tin đăng</th>
              <th scope="col" class="text-end">Lượt xem</th>
              <th scope="col" class="text-end">Lượt nhấp</th>
              <th v-if="free" scope="col"><span class="visually-hidden">Đẩy tin miễn phí</span></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in rows" :key="row.id">
              <td>{{ row.name }}</td>
              <td class="text-end">{{ row.views.toLocaleString('vi-VN') }}</td>
              <td class="text-end">{{ row.clicks.toLocaleString('vi-VN') }}</td>
              <td v-if="free" class="text-end">
                <button
                  v-if="row.status === 'ACTIVE'"
                  type="button"
                  class="btn btn-sm btn-outline-primary text-nowrap"
                  :disabled="saving || free.left < 1"
                  :data-free-bump="row.id"
                  @click="bump(row)"
                >
                  {{ bumping === row.id ? 'Đang đẩy…' : 'Đẩy miễn phí' }}
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <p v-else-if="report" class="text-secondary mb-0">Gian hàng chưa có tin đăng.</p>
    </template>
  </section>
</template>
<style scoped>
.pro-free {
  display: flex;
  align-items: flex-start;
  gap: var(--space-2);
  margin: 0 0 var(--space-4);
  padding: var(--space-3);
  border-radius: var(--radius-md);
  background: var(--primary-soft);
  color: var(--primary-ink);
}
.pro-report-head {
  justify-content: space-between;
  align-items: center;
}
</style>
