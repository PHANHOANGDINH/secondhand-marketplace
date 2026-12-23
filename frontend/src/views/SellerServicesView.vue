<!-- Người bán: dịch vụ của tôi, chia 4 trang con: mua dịch vụ, Gian hàng Mall, hiệu quả tin, lịch sử mua. -->
<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import {
  buyService,
  checkPurchase,
  getServices,
  listServicePackages,
  serviceError,
} from '../api/service.api'
import { closeGatewayTab, gatewayTabOpen, redirectToGateway } from '../api/payment.api'
import { domainError } from '../api/domain.api'
import {
  boostSchedule,
  boostState,
  effectText,
  moment,
  purchaseStatusLabels,
  serviceTypeIcons,
} from '../composables/servicePresentation'
import { formatPrice } from '../composables/productPresentation'
import AppIcon from '../components/ui/AppIcon.vue'
import DomainFeedback from '../components/DomainFeedback.vue'
import EmptyState from '../components/ui/EmptyState.vue'
import PageHeader from '../components/ui/PageHeader.vue'
import ProShopPanel from '../components/seller/ProShopPanel.vue'
import ProReportPanel from '../components/seller/ProReportPanel.vue'
import AuctionCreditsPanel from '../components/seller/AuctionCreditsPanel.vue'
import ServicePicker from '../components/seller/ServicePicker.vue'

// The service starts on the server once ZaloPay confirms the money; this page only asks for the result.
const ASK_EVERY_MS = 3000
const ASK_FOR_MS = 30000
// While the ZaloPay tab opened here is still open the seller is paying there.
const PAYING_EVERY_MS = 5000
const PAYING_FOR_MS = 15 * 60_000

const route = useRoute(),
  router = useRouter()
// One page, four addresses: switching tabs keeps this page, so a payment opened on one tab is still followed on another.
const tabs = [
  { path: '/seller/services', label: 'Mua dịch vụ', key: 'buy' },
  { path: '/seller/services/pro', label: 'Gian hàng Mall', key: 'pro' },
  { path: '/seller/services/report', label: 'Hiệu quả tin', key: 'report' },
  { path: '/seller/services/history', label: 'Lịch sử mua', key: 'history' },
]
const tab = computed(() => (tabs.find((item) => item.path === route.path) || tabs[0]).key)
const data = ref(null),
  packages = ref([]),
  noShop = ref(false),
  loading = ref(true),
  buying = ref(false),
  waiting = ref(false),
  error = ref(''),
  notice = ref('')
let revision = 0
const running = computed(() => (data.value?.boosts || []).filter((row) => row.status !== 'EXPIRED'))
const ended = computed(() => (data.value?.boosts || []).filter((row) => row.status === 'EXPIRED'))
const listingPackages = computed(() =>
  packages.value.filter((row) => !['PRO_SHOP', 'AUCTION'].includes(row.type)),
)
const proPackages = computed(() => packages.value.filter((row) => row.type === 'PRO_SHOP'))
const auctionPackages = computed(() => packages.value.filter((row) => row.type === 'AUCTION'))
// "Mua thêm lượt" on the auctions page opens this page with ?package=AUCTION_1.
const wantedPackage = computed(() => String(route.query.package || ''))
const productId = computed(() =>
  /^[1-9]\d*$/.test(String(route.query.product || '')) ? String(route.query.product) : '',
)

async function load() {
  try {
    ;[data.value, packages.value] = await Promise.all([getServices(), listServicePackages()])
  } catch (failure) {
    if (failure.response?.status === 404) noShop.value = true
    else error.value = domainError(failure)
  } finally {
    loading.value = false
  }
}
const pause = (ms) => new Promise((resolve) => setTimeout(resolve, ms))
/** Hỏi kết quả một lượt mua cho tới khi có, hoặc hết thời gian chờ. */
async function follow(id) {
  const current = ++revision
  const started = Date.now()
  waiting.value = true
  notice.value = ''
  error.value = ''
  try {
    for (;;) {
      const purchase = await checkPurchase(id)
      if (current !== revision) return
      if (purchase.status !== 'PENDING') {
        if (closeGatewayTab()) window.focus()
        if (purchase.refund)
          error.value =
            'Đã nhận tiền nhưng không bật được dịch vụ. Sàn sẽ hoàn lại số tiền này cho bạn.'
        else if (purchase.status === 'PAID')
          notice.value = `Đã thanh toán “${purchase.package.name}”.`
        else error.value = 'Lượt thanh toán không thành công. Bạn chưa bị trừ tiền cho dịch vụ này.'
        await load()
        return
      }
      const paying = gatewayTabOpen()
      const every = paying ? PAYING_EVERY_MS : ASK_EVERY_MS
      if (Date.now() - started + every > (paying ? PAYING_FOR_MS : ASK_FOR_MS)) break
      await pause(every)
      if (current !== revision) return
    }
    notice.value = 'Sàn chưa nhận được tiền. Nếu bạn đã thanh toán, dịch vụ sẽ tự bật sau ít phút.'
  } catch (failure) {
    if (current === revision) error.value = domainError(failure)
  } finally {
    if (current === revision) waiting.value = false
  }
}
async function buy({ item, listing }) {
  if (buying.value) return
  buying.value = true
  error.value = ''
  notice.value = ''
  try {
    const purchase = await buyService(item, listing?.id)
    if (redirectToGateway(purchase.order_url) === 'tab') follow(purchase.id)
  } catch (failure) {
    error.value = serviceError(failure, domainError)
    // The price or the package changed: show what is on sale now.
    if (failure.response?.status === 409) await load()
  } finally {
    buying.value = false
  }
}
onMounted(async () => {
  await load()
  // Back from ZaloPay ("?purchase=12", it may append its own parameters): ask once, then drop it from the address.
  const id = /^([1-9]\d{0,18})(?!\d)/.exec(String(route.query.purchase || ''))?.[1]
  if (!id || noShop.value) return
  const query = { ...route.query }
  delete query.purchase
  router.replace({ query })
  follow(id)
})
onUnmounted(() => {
  ++revision
})
</script>
<template>
  <section>
    <PageHeader
      title="Dịch vụ của tôi"
      eyebrow="Không gian người bán"
      description="Đăng tin và bán hàng miễn phí. Mua thêm dịch vụ khi bạn muốn tin được nhiều người thấy hơn."
    />
    <nav class="service-tabs" aria-label="Mục dịch vụ" data-service-tabs>
      <RouterLink
        v-for="item in tabs"
        :key="item.key"
        :to="{ path: item.path }"
        class="service-tab"
        :class="{ 'is-active': tab === item.key }"
        :aria-current="tab === item.key ? 'page' : undefined"
        :data-service-tab="item.key"
        >{{ item.label }}</RouterLink
      >
    </nav>
    <DomainFeedback :busy="loading" :error="error" :success="notice" />
    <p v-if="waiting" class="alert alert-info" role="status" data-waiting>
      Đang chờ kết quả thanh toán từ ZaloPay…
    </p>
    <EmptyState
      v-if="noShop"
      icon="bolt"
      title="Bạn chưa có gian hàng"
      description="Dịch vụ dành cho tin đăng của gian hàng. Mở gian hàng để bắt đầu bán."
      data-no-shop
    >
      <RouterLink to="/seller/shop" class="btn btn-primary">Mở gian hàng</RouterLink>
    </EmptyState>
    <div v-if="data" class="motion-enter">
      <p v-if="data.refusal" class="alert alert-warning" role="status" data-refusal>
        {{ data.refusal }}
      </p>
      <template v-if="tab === 'buy'">
        <ServicePicker
          :packages="listingPackages"
          :product-id="productId"
          :busy="buying"
          :disabled="Boolean(data.refusal)"
          @buy="buy"
        />

        <section class="workspace-panel" aria-labelledby="running-title">
          <div class="workspace-panel-heading">
            <h2 id="running-title">Đang chạy</h2>
          </div>
          <EmptyState
            v-if="!running.length"
            icon="bolt"
            title="Chưa có dịch vụ nào đang chạy"
            description="Dịch vụ bạn mua hiện ở đây cùng lịch đẩy tin và hiệu quả."
          />
          <ul v-else class="service-rows">
            <li v-for="boost in running" :key="boost.id" class="service-row" :data-boost="boost.id">
              <span class="service-row-icon"><AppIcon :name="serviceTypeIcons[boost.type]" /></span>
              <div class="service-row-body">
                <p class="service-row-title">
                  <strong>{{ boost.name }}</strong>
                  <span class="service-state" :class="`is-${boostState(boost).tone}`">{{
                    boostState(boost).label
                  }}</span>
                </p>
                <RouterLink v-if="boost.product" :to="`/products/${boost.product.slug}`">{{
                  boost.product.name
                }}</RouterLink>
                <p class="service-row-note">{{ boostSchedule(boost) }}</p>
                <dl v-if="boost.product" class="service-effect">
                  <div>
                    <dt>7 ngày trước đó</dt>
                    <dd>{{ effectText(boost.effect?.before) }}</dd>
                  </div>
                  <div>
                    <dt>Từ khi chạy</dt>
                    <dd>{{ effectText(boost.effect?.during) }}</dd>
                  </div>
                </dl>
              </div>
            </li>
          </ul>
        </section>

        <AuctionCreditsPanel
          :credits="data.shop.auction_credits"
          :packages="auctionPackages"
          :wanted="wantedPackage"
          :busy="buying"
          :disabled="Boolean(data.refusal)"
          @buy="buy"
        />

        <section v-if="ended.length" class="workspace-panel" aria-labelledby="ended-title">
          <div class="workspace-panel-heading">
            <h2 id="ended-title">Đã xong gần đây</h2>
          </div>
          <div class="table-responsive">
            <table class="table align-middle" data-ended>
              <thead>
                <tr>
                  <th scope="col">Dịch vụ</th>
                  <th scope="col">Tin đăng</th>
                  <th scope="col">7 ngày trước đó</th>
                  <th scope="col">Từ khi chạy</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="boost in ended" :key="boost.id" :data-boost="boost.id">
                  <td>
                    {{ boost.name
                    }}<small class="d-block text-secondary">{{ boostSchedule(boost) }}</small>
                  </td>
                  <td>{{ boost.product?.name || 'Cả gian hàng' }}</td>
                  <td>{{ boost.product ? effectText(boost.effect?.before) : '' }}</td>
                  <td>{{ boost.product ? effectText(boost.effect?.during) : '' }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>
      </template>

      <ProShopPanel
        v-else-if="tab === 'pro'"
        :shop="data.shop"
        :packages="proPackages"
        :busy="buying"
        :disabled="Boolean(data.refusal)"
        @buy="buy"
      />

      <ProReportPanel v-else-if="tab === 'report'" :shop="data.shop" @changed="load" />

      <section v-else class="workspace-panel" aria-labelledby="history-title">
        <div class="workspace-panel-heading">
          <h2 id="history-title">Lịch sử mua</h2>
        </div>
        <EmptyState v-if="!data.purchases.length" icon="receipt" title="Bạn chưa mua dịch vụ nào" />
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
                  <button
                    v-if="row.order_url"
                    type="button"
                    class="btn btn-sm btn-outline-primary ms-2"
                    :disabled="waiting"
                    data-check
                    @click="follow(row.id)"
                  >
                    Kiểm tra lại
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>
    </div>
  </section>
</template>
<style scoped>
/* The same underlined tabs as "Tin đăng của tôi", each one a page of its own. */
.service-tabs {
  display: flex;
  gap: var(--space-1);
  margin-bottom: var(--space-4);
  border-bottom: 1px solid var(--border);
  overflow-x: auto;
  scrollbar-width: none;
}
.service-tabs::-webkit-scrollbar {
  display: none;
}
.service-tab {
  display: inline-flex;
  flex: none;
  align-items: center;
  min-height: 44px;
  padding: 0 var(--space-3);
  border-bottom: 3px solid transparent;
  color: var(--text-muted);
  font-size: 0.85rem;
  font-weight: 700;
  text-decoration: none;
  white-space: nowrap;
  transition:
    color var(--transition-fast),
    border-color var(--transition-fast);
}
.service-tab:hover,
.service-tab.is-active {
  color: var(--primary);
}
.service-tab.is-active {
  border-bottom-color: var(--primary);
}
.service-tab:focus-visible {
  outline: var(--focus-ring);
  outline-offset: -2px;
}
.service-rows {
  display: grid;
  gap: var(--space-3);
  margin: 0;
  padding: 0;
  list-style: none;
}
.service-row {
  display: flex;
  gap: var(--space-3);
  padding: var(--space-4);
  border: 1px solid var(--border);
  border-radius: var(--radius-md);
}
.service-row-icon {
  display: grid;
  flex: none;
  place-items: center;
  width: var(--control-height);
  height: var(--control-height);
  border-radius: var(--radius-sm);
  background: var(--primary-soft);
  color: var(--primary-ink);
}
.service-row-body {
  display: grid;
  gap: var(--space-1);
  min-width: 0;
  overflow-wrap: anywhere;
}
.service-row-title {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--space-2);
  margin: 0;
}
.service-row-note {
  margin: 0;
  color: var(--muted);
  font-size: var(--font-size-small);
}
.service-state {
  padding: 0 var(--space-2);
  border-radius: var(--radius-pill);
  background: var(--surface-2);
  color: var(--muted);
  font-size: 0.75rem;
  font-weight: 600;
  line-height: 1.6;
}
.service-state.is-success {
  background: var(--success-soft);
  color: var(--success-ink);
}
.service-state.is-warning {
  background: var(--warning-soft);
  color: var(--warning-ink);
}
.service-state.is-primary {
  background: var(--primary-soft);
  color: var(--primary-ink);
}
.service-effect {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-2) var(--space-6);
  margin: var(--space-2) 0 0;
  font-size: var(--font-size-small);
}
.service-effect dt {
  color: var(--muted);
  font-weight: 400;
}
.service-effect dd {
  margin: 0;
  font-weight: 600;
}
</style>
