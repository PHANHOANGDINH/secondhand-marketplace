<!-- Quản trị: doanh thu sàn của một tháng: gói dịch vụ đã thanh toán (theo loại, theo gói, theo ngày, 12 tháng). -->
<script setup>
import { computed } from 'vue'
import LteSmallBox from '../lte/LteSmallBox.vue'
import RevenueChart from '../RevenueChart.vue'
import { formatPrice } from '../../composables/productPresentation'
import { serviceTypeLabels } from '../../composables/servicePresentation'
const props = defineProps({ report: { type: Object, required: true } })
const number = (value) => Number(value || 0).toLocaleString('vi-VN')
const share = computed(() => `${String(props.report.buyer_share).replace('.', ',')}%`)
// RevenueChart reads "completed_orders" for its count column.
const series = (rows) => rows.map((row) => ({ ...row, completed_orders: row.count }))
</script>
<template>
  <section class="service-revenue" aria-labelledby="service-revenue-title" data-service-revenue>
    <h2 id="service-revenue-title" class="h5">Doanh thu sàn tháng {{ report.month.split('-').reverse().join('/') }}</h2>
    <div class="finance-kpis">
      <LteSmallBox :value="report.revenue" :format="formatPrice" label="Doanh thu sàn" icon="wallet" tone="primary" :value-attrs="{ 'data-service-total': '' }" />
      <LteSmallBox :value="report.purchases" :format="number" label="Lượt mua đã thanh toán" icon="receipt" tone="success" />
      <LteSmallBox :value="report.bumped_listings" :format="number" label="Tin được đẩy" icon="chevronUp" tone="warning" />
      <LteSmallBox :value="share" label="Người bán có mua dịch vụ" icon="store" tone="dark">
        {{ number(report.buyers) }} trên {{ number(report.sellers) }} gian hàng đang mở
      </LteSmallBox>
    </div>
    <p class="text-secondary small mt-2" data-revenue-rule>
      Tính các gói dịch vụ đã thanh toán qua ZaloPay, ghi nhận lúc chuyển "Đã thanh toán"; không tính gói đã hoàn tiền và
      lượt mua mẫu. Sàn không thu hộ tiền đơn hàng nên doanh thu sàn chỉ gồm gói dịch vụ.
    </p>
    <h3 class="h6 mt-4">Theo loại gói</h3>
    <div class="table-responsive">
      <table class="table align-middle" data-revenue-types>
        <thead>
          <tr>
            <th scope="col">Loại gói</th>
            <th scope="col" class="text-end">Lượt mua</th>
            <th scope="col" class="text-end">Doanh thu</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="row in report.types || []" :key="row.type">
            <th scope="row" class="fw-normal">{{ serviceTypeLabels[row.type] || row.type }}</th>
            <td class="text-end">{{ number(row.count) }}</td>
            <td class="text-end">{{ formatPrice(row.revenue) }}</td>
          </tr>
        </tbody>
      </table>
    </div>
    <h3 class="h6 mt-4">Theo gói</h3>
    <p v-if="!report.packages.length" class="text-secondary">Tháng này chưa có lượt mua nào.</p>
    <div v-else class="table-responsive">
      <table class="table align-middle" data-revenue-packages>
        <thead>
          <tr>
            <th scope="col">Gói</th>
            <th scope="col">Loại</th>
            <th scope="col" class="text-end">Lượt mua</th>
            <th scope="col" class="text-end">Doanh thu</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="row in report.packages" :key="row.code">
            <th scope="row" class="fw-normal">{{ row.name }}</th>
            <td>{{ serviceTypeLabels[row.type] }}</td>
            <td class="text-end">{{ number(row.count) }}</td>
            <td class="text-end">{{ formatPrice(row.revenue) }}</td>
          </tr>
        </tbody>
      </table>
    </div>
    <h3 class="h6 mt-4">Theo ngày</h3>
    <RevenueChart :series="series(report.days)" amount-label="Doanh thu sàn" count-label="Lượt mua" chart-label="Doanh thu sàn theo ngày" />
    <h3 class="h6 mt-4">12 tháng gần nhất</h3>
    <RevenueChart :series="series(report.months)" amount-label="Doanh thu sàn" count-label="Lượt mua" chart-label="Doanh thu sàn theo tháng" />
  </section>
</template>
<style scoped>
.finance-kpis {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
  gap: var(--space-3);
}
</style>
