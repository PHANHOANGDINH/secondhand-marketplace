<script setup>
import { computed, onMounted, ref } from 'vue'
import { sellerFinance } from '../api/finance.api'
import { useFeedback } from '../composables/useFeedback'
import { formatPrice } from '../composables/productPresentation'
import DomainFeedback from '../components/DomainFeedback.vue'
import PageHeader from '../components/ui/PageHeader.vue'
import EmptyState from '../components/ui/EmptyState.vue'
import LedgerTable from '../components/LedgerTable.vue'

// The shop's balance with the platform: commission is settled per order after the return window.
const data = ref(null),
  noShop = ref(false)
const { busy, error, run } = useFeedback()
const percent = computed(() => (data.value ? `${Number(data.value.commission_rate) * 100}%` : ''))
const balance = computed(() => Number(data.value?.balance || 0))
onMounted(() =>
  run(async () => {
    try {
      data.value = await sellerFinance()
    } catch (failure) {
      // The API answers 404 when the signed-in account has not opened a shop yet.
      if (failure.response?.status !== 404) throw failure
      noShop.value = true
    }
  }),
)
</script>
<template>
  <section>
    <PageHeader
      title="Thu nhập & phí sàn"
      eyebrow="Không gian người bán"
      description="Phí sàn tính trên doanh thu thực của mỗi đơn, sau khi hết hạn trả hàng."
    />
    <DomainFeedback :busy="busy" :error="error" />
    <EmptyState
      v-if="noShop"
      icon="wallet"
      title="Bạn chưa có gian hàng"
      description="Thu nhập và phí sàn được tính theo đơn hàng của gian hàng. Mở gian hàng để bắt đầu bán."
      data-no-shop
    >
      <RouterLink to="/seller/shop" class="btn btn-primary">Mở gian hàng</RouterLink>
    </EmptyState>
    <template v-if="data">
      <div class="finance-cards">
        <article class="workspace-panel" data-balance>
          <span class="text-secondary small">Số dư với sàn</span>
          <strong class="finance-amount" :class="balance >= 0 ? 'text-success' : 'text-danger'">{{
            formatPrice(Math.abs(balance))
          }}</strong>
          <span class="small">{{
            balance > 0
              ? 'Sàn sẽ chuyển cho bạn'
              : balance < 0
                ? 'Bạn cần thanh toán phí cho sàn'
                : 'Đã cân bằng'
          }}</span>
        </article>
        <article class="workspace-panel">
          <span class="text-secondary small">Cách tính</span>
          <p class="small mb-0">
            Phí sàn {{ percent }} doanh thu thực (tiền hàng − mã của gian hàng − hàng đã hoàn tiền).
            Mã giảm giá của sàn do sàn chịu và được bù lại cho bạn. Đơn ZaloPay: sàn giữ tiền và
            chuyển phần thực nhận. Đơn COD: bạn đã thu tiền mặt nên thanh toán phí cho sàn. Đơn được
            tính sau {{ data.return_window_days }} ngày kể từ khi giao.
          </p>
        </article>
      </div>
      <EmptyState
        v-if="!data.entries.length"
        icon="wallet"
        title="Chưa có đơn nào được tính phí"
        description="Đơn hoàn tất sẽ xuất hiện ở đây sau khi hết hạn trả hàng."
      />
      <LedgerTable v-else :entries="data.entries" seller />
    </template>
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
}
.finance-amount {
  font-family: var(--font-money);
  font-size: 1.6rem;
}
</style>
