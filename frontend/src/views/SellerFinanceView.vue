<!-- Người bán: tiền bán hàng sàn sẽ chuyển và đóng/mở lại gian hàng. -->
<script setup>
import LteSmallBox from '../components/lte/LteSmallBox.vue'
import { onMounted, ref } from 'vue'
import { sellerFinance } from '../api/finance.api'
import { useFeedback } from '../composables/useFeedback'
import { formatPrice } from '../composables/productPresentation'
import DomainFeedback from '../components/DomainFeedback.vue'
import PageHeader from '../components/ui/PageHeader.vue'
import EmptyState from '../components/ui/EmptyState.vue'
import LedgerTable from '../components/LedgerTable.vue'
import TrustedShopBadge from '../components/ui/TrustedShopBadge.vue'
import ShopClosure from '../components/seller/ShopClosure.vue'

// Selling is free: the platform transfers the whole ZaloPay revenue it holds for the shop, plus what it bears of the
// platform's own vouchers.
const data = ref(null),
  noShop = ref(false)
const { busy, error, success, run } = useFeedback()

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
      description="Đăng tin và bán hàng miễn phí. Tiền đơn ZaloPay sàn giữ hộ được chuyển đủ cho bạn."
    />
    <DomainFeedback :busy="busy" :error="error" :success="success" />
    <EmptyState
      v-if="noShop"
      icon="wallet"
      title="Bạn chưa có gian hàng"
      description="Thu nhập được ghi theo đơn hàng của gian hàng. Mở gian hàng để bắt đầu bán."
      data-no-shop
    >
      <RouterLink to="/seller/shop" class="btn btn-primary">Mở gian hàng</RouterLink>
    </EmptyState>
    <div v-if="data" class="motion-enter">
      <div class="finance-cards">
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
          <p class="small mb-0" data-payout-policy>
            Sàn không thu phần trăm trên đơn hàng. Đơn ZaloPay: sàn chuyển đủ tiền hàng, trừ mã giảm
            giá của gian hàng và hàng đã hoàn tiền. Đơn COD: bạn đã nhận tiền từ người mua. Mã giảm
            giá của sàn do sàn bù. Đơn được ghi sổ sau {{ data.return_window_days }} ngày kể từ khi
            giao.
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
      <EmptyState
        v-if="!data.entries.length"
        icon="wallet"
        title="Chưa có đơn nào được ghi sổ"
        description="Đơn hoàn tất sẽ xuất hiện ở đây sau khi hết hạn trả hàng."
      />
      <LedgerTable v-else :entries="data.entries" seller />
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
