<!-- Người bán: thu nhập, ký quỹ và phí sàn. -->
<script setup>
import LteSmallBox from '../components/lte/LteSmallBox.vue'
import { computed, onMounted, ref } from 'vue'
import { sellerFinance } from '../api/finance.api'
import { useFeedback } from '../composables/useFeedback'
import { formatPrice, formatSignedPrice } from '../composables/productPresentation'
import DomainFeedback from '../components/DomainFeedback.vue'
import PageHeader from '../components/ui/PageHeader.vue'
import EmptyState from '../components/ui/EmptyState.vue'
import LedgerTable from '../components/LedgerTable.vue'
import TrustedShopBadge from '../components/ui/TrustedShopBadge.vue'
import SellerTierDeposit from '../components/seller/SellerTierDeposit.vue'

// The shop's money with the platform. Personal sellers pay nothing. An official shop's fee is never owed: each
// settled order's fee is taken from its deposit, like a bank taking its fee from an account. Below the low mark the
// platform tops the deposit back up from the ZaloPay money it still holds; if that is not enough the seller tops it
// up within the grace days, or the shop takes no new orders until it does (SellerTierDeposit).
const data = ref(null),
  noShop = ref(false)
const { busy, error, success, run } = useFeedback()
const percent = computed(() => (data.value ? `${Number(data.value.commission_rate) * 100}%` : ''))
const deposit = computed(() => data.value?.deposit || null)
const low = computed(() => Number(deposit.value?.balance || 0) < Number(deposit.value?.low || 0))
// The deposit can go below zero when one fee is larger than what is left.
const money = (value) => formatSignedPrice(value, { plus: false })
const when = (value) =>
  new Date(value).toLocaleString('vi-VN', { dateStyle: 'short', timeStyle: 'short' })
// One line of the deposit statement, in words.
const KIND = {
  DEPOSIT: 'Nộp ký quỹ qua ZaloPay',
  TRANSFER: 'Bù từ tiền đơn ZaloPay sàn chưa chuyển',
  OFFSET: 'Trừ phí sàn',
  REFUND: 'Hoàn ký quỹ',
}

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
      title="Thu nhập & phí sàn"
      eyebrow="Không gian người bán"
      description="Phí sàn tính trên doanh thu thực của mỗi đơn thành công và được trừ thẳng vào ký quỹ, không phát sinh nợ."
    />
    <DomainFeedback :busy="busy" :error="error" :success="success" />
    <EmptyState
      v-if="noShop"
      icon="wallet"
      title="Bạn chưa có gian hàng"
      description="Thu nhập và phí sàn được tính theo đơn hàng của gian hàng. Mở gian hàng để bắt đầu bán."
      data-no-shop
    >
      <RouterLink to="/seller/shop" class="btn btn-primary">Mở gian hàng</RouterLink>
    </EmptyState>
    <div v-if="data" class="motion-enter">
      <p v-if="data.shop.is_trusted" class="finance-trusted" data-finance-trusted>
        <TrustedShopBadge /> Ký quỹ của bạn luôn được nạp đúng hạn trong
        {{ data.policy.trusted_months }} tháng gần nhất.
      </p>
      <SellerTierDeposit :data="data" @changed="run(load)" />
      <div class="finance-cards">
        <LteSmallBox
          v-if="data.shop.official"
          data-deposit-card
          :value="deposit.balance"
          :format="money"
          label="Ký quỹ còn"
          icon="wallet"
          :tone="low ? 'danger' : 'success'"
        >
          <span data-fees-taken
            >Đã trừ phí sàn tổng cộng {{ formatPrice(deposit.fees_taken) }}.</span
          >
        </LteSmallBox>
        <LteSmallBox
          data-payout
          :value="data.payout_owed"
          :format="formatPrice"
          label="Sàn cần chuyển cho bạn"
          icon="receipt"
          tone="success"
        >
          <span>Tiền đơn ZaloPay và phần sàn bù mã giảm giá.</span>
        </LteSmallBox>
        <article class="workspace-panel">
          <span class="text-secondary small">Cách tính</span>
          <p class="small mb-0" data-fee-policy>
            Gian hàng chính thức trả phí sàn {{ percent }} doanh thu thực (tiền hàng − mã của gian
            hàng − hàng đã hoàn tiền); người bán cá nhân không mất phí. Đơn được tính sau
            {{ data.return_window_days }} ngày kể từ khi giao, phí trừ ngay vào ký quỹ (cả đơn COD
            lẫn ZaloPay). Ký quỹ dưới {{ formatPrice(data.policy.deposit_low) }}: sàn bù lại đủ
            {{ formatPrice(data.policy.deposit_minimum) }} từ tiền đơn ZaloPay chưa chuyển, không đủ
            thì bạn nạp thêm trong {{ data.policy.deposit_grace_days }} ngày. Mã giảm giá của sàn do
            sàn chịu.
          </p>
        </article>
      </div>

      <section v-if="deposit.entries.length" class="mb-4" data-deposit-statement>
        <h2 class="h5">Sao kê ký quỹ</h2>
        <div class="table-responsive">
          <table class="table align-middle deposit-statement">
            <thead>
              <tr>
                <th scope="col">Thời gian</th>
                <th scope="col">Nội dung</th>
                <th scope="col" class="text-end">Số tiền</th>
                <th scope="col" class="text-end">Số dư</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in deposit.entries" :key="row.id" :data-deposit-entry="row.type">
                <td>{{ when(row.created_at) }}</td>
                <td>
                  {{ KIND[row.type] || row.type }}
                  <small class="d-block text-secondary">Mã {{ row.reference }}</small>
                </td>
                <td
                  class="text-end"
                  :class="Number(row.amount) < 0 ? 'text-danger' : 'text-success'"
                >
                  {{ formatSignedPrice(row.amount) }}
                </td>
                <td class="text-end">{{ money(row.balance_after) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <EmptyState
        v-if="!data.entries.length"
        icon="wallet"
        title="Chưa có đơn nào được tính phí"
        description="Đơn hoàn tất sẽ xuất hiện ở đây sau khi hết hạn trả hàng."
      />
      <LedgerTable v-else :entries="data.entries" seller />
    </div>
  </section>
</template>
<style scoped>
.finance-trusted {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--space-2);
  color: var(--muted);
  font-size: var(--font-size-small);
}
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
}
.deposit-statement td,
.deposit-statement th {
  white-space: nowrap;
}
</style>
