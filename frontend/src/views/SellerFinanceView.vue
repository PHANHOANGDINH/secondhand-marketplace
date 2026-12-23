<!-- Người bán: doanh thu bán hàng tự ghi nhận, lịch sử mua gói dịch vụ, huy hiệu uy tín và đóng/mở lại gian hàng. -->
<script setup>
import LteSmallBox from '../components/lte/LteSmallBox.vue'
import { onMounted, ref } from 'vue'
import { sellerFinance } from '../api/finance.api'
import { useFeedback } from '../composables/useFeedback'
import { formatPrice } from '../composables/productPresentation'
import { moment, purchaseStatusLabels } from '../composables/servicePresentation'
import DomainFeedback from '../components/DomainFeedback.vue'
import PageHeader from '../components/ui/PageHeader.vue'
import EmptyState from '../components/ui/EmptyState.vue'
import RevenueChart from '../components/RevenueChart.vue'
import TrustedShopBadge from '../components/ui/TrustedShopBadge.vue'
import ShopClosure from '../components/seller/ShopClosure.vue'

// Orders are paid on delivery, straight to the seller: the platform holds no money for the shop. Revenue here is what
// buyers paid for the shop's completed parts, counted when a part is completed, less what returns refunded.
const data = ref(null),
  noShop = ref(false)
const { busy, error, success, run } = useFeedback()
const number = (value) => Number(value || 0).toLocaleString('vi-VN')

async function load() {
  try {
    data.value = await sellerFinance()
  } catch (failure) {
    // The API answers 404 when the signed-in account has not opened a shop yet.
    if (failure.response?.status !== 404) throw failure
    noShop.value = true
  }
}
onMounted(() => run(load))
</script>
<template>
  <section>
    <PageHeader
      title="Thu nhập"
      eyebrow="Không gian người bán"
      description="Đăng tin và bán hàng miễn phí. Người mua trả tiền cho bạn khi nhận hàng."
    />
    <DomainFeedback :busy="busy" :error="error" :success="success" />
    <EmptyState
      v-if="noShop"
      icon="wallet"
      title="Bạn chưa có gian hàng"
      description="Doanh thu được ghi theo đơn hàng của gian hàng. Mở gian hàng để bắt đầu bán."
      data-no-shop
    >
      <RouterLink to="/seller/shop" class="btn btn-primary">Mở gian hàng</RouterLink>
    </EmptyState>
    <div v-if="data" class="motion-enter">
      <div class="finance-cards">
        <LteSmallBox
          data-income-month
          :value="data.income.month.revenue"
          :format="formatPrice"
          label="Doanh thu tháng này"
          icon="wallet"
          tone="success"
        >
          <span>{{ number(data.income.month.completed_orders) }} đơn hoàn tất</span>
        </LteSmallBox>
        <LteSmallBox
          data-income-total
          :value="data.income.total.revenue"
          :format="formatPrice"
          label="Tổng doanh thu"
          icon="receipt"
          tone="primary"
        >
          <span>{{ number(data.income.total.completed_orders) }} đơn hoàn tất</span>
        </LteSmallBox>
        <article class="workspace-panel">
          <span class="text-secondary small">Cách tính</span>
          <p class="small mb-0" data-income-policy>
            Sàn không thu phần trăm trên đơn và không thu hộ tiền đơn hàng: người mua trả tiền cho bạn
            khi nhận hàng. Doanh thu là số tiền người mua trả cho phần đơn của gian hàng, ghi nhận khi
            đơn hoàn tất, trừ phần đã hoàn do trả hàng. Đơn bị hủy không được tính.
          </p>
          <p class="small mb-0" data-platform-voucher>
            Mã giảm giá của sàn người mua dùng cho đơn của bạn do gian hàng chịu: số tiền bạn nhận là
            số đã trừ mã.
          </p>
        </article>
        <article class="workspace-panel" data-trusted-status>
          <TrustedShopBadge v-if="data.shop.is_trusted" />
          <span v-else class="text-secondary small">Huy hiệu Gian hàng uy tín</span>
          <p class="small mb-0">
            Cần từ {{ data.trusted_criteria.orders }} đơn hoàn tất, điểm đánh giá từ
            {{ data.trusted_criteria.rating.replace('.', ',') }} với ít nhất
            {{ data.trusted_criteria.reviews }} đánh giá, mở từ
            {{ data.trusted_criteria.open_days }} ngày và không bị chế tài trong
            {{ data.trusted_criteria.clean_days }} ngày gần nhất.
          </p>
        </article>
      </div>
      <section class="workspace-panel mb-4" aria-labelledby="income-chart-title">
        <div class="workspace-panel-heading">
          <h2 id="income-chart-title">Doanh thu 12 tháng gần nhất</h2>
        </div>
        <RevenueChart
          :series="data.income.months"
          amount-label="Doanh thu"
          count-label="Đơn hoàn tất"
          chart-label="Doanh thu bán hàng theo tháng"
        />
      </section>
      <section class="workspace-panel mb-4" aria-labelledby="purchases-title">
        <div class="workspace-panel-heading">
          <h2 id="purchases-title">Lịch sử mua gói dịch vụ</h2>
          <RouterLink to="/seller/services" class="btn btn-sm btn-outline-primary"
            >Mua gói dịch vụ</RouterLink
          >
        </div>
        <EmptyState v-if="!data.purchases.length" icon="receipt" title="Bạn chưa mua gói dịch vụ nào" />
        <div v-else class="table-responsive">
          <table class="table align-middle" data-purchases>
            <thead>
              <tr>
                <th scope="col">Ngày</th>
                <th scope="col">Gói</th>
                <th scope="col">Tin đăng</th>
                <th scope="col" class="text-end">Số tiền</th>
                <th scope="col">Trạng thái</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in data.purchases" :key="row.id" :data-purchase="row.id">
                <td>{{ moment(row.created_at) }}</td>
                <td>{{ row.package.name }}</td>
                <td>{{ row.product?.name || 'Cả gian hàng' }}</td>
                <td class="text-end">{{ formatPrice(row.amount) }}</td>
                <td>
                  {{
                    row.refund && row.refund.status !== 'DONE'
                      ? 'Đang hoàn tiền'
                      : purchaseStatusLabels[row.status] || 'Không xác định'
                  }}
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>
      <ShopClosure :data="data" @changed="run(load)" />
    </div>
  </section>
</template>
<style scoped>
.finance-cards {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
  gap: var(--space-3);
  margin-bottom: var(--space-4);
}
.finance-cards .workspace-panel {
  display: grid;
  gap: 0.25rem;
  align-content: start;
  justify-items: start;
}
</style>
