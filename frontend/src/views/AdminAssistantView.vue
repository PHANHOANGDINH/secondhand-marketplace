<!-- Quản trị: tỉ lệ bấm lời chào và lời mời của Passi. -->
<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { nudgeStats } from '../api/assistant.api'
import { useFeedback } from '../composables/useFeedback'
import DomainFeedback from '../components/DomainFeedback.vue'
import PageHeader from '../components/ui/PageHeader.vue'

// How often each greeting and invitation is shown, clicked and closed, to keep the useful ones. A greeting or a
// browser invitation counts as shown when it is made; a server invitation when the visitor sees it.
const TYPES = {
  greet_new: 'Chào khách lần đầu',
  greet_return: 'Chào người quay lại',
  greet_offers: 'Chào theo buổi, mời xem ưu đãi',
  greet_auctions: 'Chào, báo phiên đấu giá trong ngày',
  product_dwell: 'Ở lâu trang sản phẩm',
  auction_upcoming: 'Món sắp lên đấu giá',
  search_empty: 'Tìm kiếm không có kết quả',
  cart_combine: 'Giỏ hàng: gộp đơn, mã giảm giá',
  price_hint: 'Người bán nhập giá',
  outbid: 'Bị trả giá cao hơn',
  price_drop: 'Món quan tâm giảm giá',
  low_stock: 'Món quan tâm sắp hết',
  new_in_category: 'Tin mới trong danh mục hay xem',
  cart_abandoned: 'Giỏ hàng bỏ quên',
  auction_ending: 'Phiên quan tâm sắp kết thúc',
  auction_reminder: 'Nhắc trước giờ mở phiên',
  auction_opened: 'Nhắc lúc phiên mở',
  service_bump: 'Mời đẩy tin ít người xem',
}
const days = ref(30)
const data = ref(null)
const { busy, error, run } = useFeedback()
const rows = computed(() =>
  (data.value?.types || [])
    .map((row) => ({ ...row, label: TYPES[row.type] || row.type }))
    .sort((a, b) => b.shown - a.shown || a.label.localeCompare(b.label, 'vi')),
)
const load = () => run(async () => (data.value = await nudgeStats(days.value)))
watch(days, load)
onMounted(load)
</script>
<template>
  <section>
    <PageHeader
      title="Lời mời của trợ lý"
      eyebrow="Quản trị"
      description="Số lần Passi chào và mời, số lần được bấm hoặc bị đóng, theo từng loại."
    />
    <p class="text-secondary">
      Sửa câu chữ và bật, tắt từng loại lời mời ở
      <RouterLink :to="{ path: '/admin/content', query: { tab: 'passi' } }">Quản lý nội dung</RouterLink>.
    </p>
    <div class="d-flex gap-2 align-items-center mb-3">
      <label for="nudge-days" class="form-label m-0">Trong</label>
      <select id="nudge-days" v-model.number="days" class="form-select w-auto">
        <option :value="7">7 ngày</option>
        <option :value="30">30 ngày</option>
        <option :value="90">90 ngày</option>
      </select>
    </div>
    <DomainFeedback :busy="busy" :error="error" />
    <div v-if="data" class="table-responsive">
      <table class="table align-middle" data-nudge-stats>
        <thead>
          <tr>
            <th scope="col">Loại lời mời</th>
            <th scope="col" class="text-end">Đã hiện</th>
            <th scope="col" class="text-end">Được bấm</th>
            <th scope="col" class="text-end">Bị đóng</th>
            <th scope="col" class="text-end">Tỉ lệ bấm</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="row in rows" :key="row.type" :data-nudge-type="row.type">
            <th scope="row" class="fw-normal">{{ row.label }}</th>
            <td class="text-end">{{ row.shown }}</td>
            <td class="text-end">{{ row.clicked }}</td>
            <td class="text-end">{{ row.dismissed }}</td>
            <td class="text-end" data-click-rate>
              {{ row.shown ? `${String(row.click_rate).replace('.', ',')}%` : '–' }}
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>
</template>
