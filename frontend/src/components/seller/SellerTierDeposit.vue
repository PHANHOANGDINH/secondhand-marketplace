<!-- Người bán: hạng gian hàng, ký quỹ và đóng/mở lại gian hàng (trong trang Thu nhập). -->
<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { closeShop, reopenShop, startDeposit, syncDeposit } from '../../api/finance.api'
import { domainError } from '../../api/domain.api'
import { formatPrice } from '../../composables/productPresentation'

// A personal seller pays no fee and no deposit. Reaching the monthly threshold makes the shop official: the fee on
// later orders (after the free months) and a deposit paid through ZaloPay within the grace days, or ZaloPay orders
// only (the shop is never locked). A closed shop's deposit is held, then refunded less the fee still owed.
const props = defineProps({ data: { type: Object, required: true } })
const emit = defineEmits(['changed'])
const route = useRoute(),
  router = useRouter()
const busy = ref(false),
  error = ref(''),
  notice = ref(''),
  amount = ref(''),
  reason = ref(''),
  confirming = ref(false)
const shop = computed(() => props.data.shop)
const policy = computed(() => props.data.policy)
const deposit = computed(() => props.data.deposit)
const closed = computed(() => shop.value.status === 'CLOSED')
const shortfall = computed(() => Number(deposit.value.shortfall || 0))
const percent = computed(() => `${Number(props.data.commission_rate) * 100}%`)
const progress = computed(() =>
  Math.min(
    100,
    Math.round((Number(props.data.month_revenue) / Number(policy.value.official_threshold)) * 100),
  ),
)
const left = computed(() => props.data.unfinished || { orders: 0, returns: 0, auctions: 0 })
const busyWork = computed(() => left.value.orders + left.value.returns + left.value.auctions > 0)
const day = (value) => (value ? new Date(value).toLocaleDateString('vi-VN') : '')
const moment = (value) =>
  value ? new Date(value).toLocaleString('vi-VN', { dateStyle: 'short', timeStyle: 'short' }) : ''
const freeUntil = computed(() =>
  props.data.fee_free_until && new Date(props.data.fee_free_until) > new Date()
    ? day(props.data.fee_free_until)
    : '',
)
const whole = (value) => String(value || '').replace(/\.00$/, '')
watch(
  shortfall,
  () => {
    amount.value = whole(deposit.value.shortfall)
  },
  { immediate: true },
)

async function act(task, done) {
  busy.value = true
  error.value = ''
  notice.value = ''
  try {
    await task()
    if (done) notice.value = done
    emit('changed')
  } catch (failure) {
    error.value = domainError(failure)
  } finally {
    busy.value = false
  }
}
// ZaloPay takes the seller to its own page and back to /seller/finance?deposit=ID.
const pay = () =>
  act(async () => {
    const payment = await startDeposit(amount.value.trim())
    if (payment.order_url) window.location.assign(payment.order_url)
  })
const close = () =>
  act(async () => {
    await closeShop(reason.value.trim())
    confirming.value = false
    reason.value = ''
  }, 'Đã đóng gian hàng.')
const reopen = () => act(reopenShop, 'Gian hàng đã mở lại.')
// Back from ZaloPay: ask the gateway once, then drop ?deposit= so a reload does not ask again.
onMounted(async () => {
  const id = String(route.query.deposit || '')
  if (!/^[1-9]\d*$/.test(id)) return
  await act(async () => {
    const result = await syncDeposit(id)
    notice.value =
      result.data?.status === 'PAID'
        ? 'Sàn đã nhận tiền ký quỹ.'
        : 'Sàn chưa nhận được tiền ký quỹ. Nếu đã thanh toán, vui lòng chờ ít phút rồi tải lại.'
  })
  const query = { ...route.query }
  delete query.deposit
  router.replace({ query })
})
</script>
<template>
  <section class="workspace-panel seller-tier" data-seller-tier>
    <h2 class="h5">Hạng gian hàng</h2>
    <p v-if="error" class="alert alert-danger" role="alert">{{ error }}</p>
    <p v-if="notice" class="alert alert-success" role="status">{{ notice }}</p>
    <template v-if="!shop.official">
      <p class="mb-2" data-tier="personal">
        <strong>Người bán cá nhân</strong>: không mất phí sàn, không cần ký quỹ.
      </p>
      <div
        class="progress mb-1"
        role="progressbar"
        aria-label="Doanh thu tháng này so với ngưỡng gian hàng chính thức"
        :aria-valuenow="progress"
        aria-valuemin="0"
        aria-valuemax="100"
      >
        <div class="progress-bar" :style="{ width: `${progress}%` }"></div>
      </div>
      <p class="small text-secondary" data-tier-progress>
        Doanh thu đơn hoàn tất tháng này {{ formatPrice(data.month_revenue) }} /
        {{ formatPrice(policy.official_threshold) }}. Khi đạt ngưỡng, gian hàng thành gian hàng
        chính thức: phí sàn {{ percent }} cho các đơn hoàn tất sau đó<template
          v-if="policy.new_shop_free_months > 0"
        >
          (miễn phí {{ policy.new_shop_free_months }} tháng đầu)</template
        >, ký quỹ tối thiểu {{ formatPrice(policy.deposit_minimum) }} nộp trong
        {{ policy.deposit_grace_days }} ngày.
      </p>
    </template>
    <template v-else>
      <p class="mb-2" data-tier="official">
        <strong>Gian hàng chính thức</strong> từ ngày {{ day(shop.official_at) }}. Phí sàn
        {{ percent }} các đơn hoàn tất từ ngày này<template v-if="freeUntil"
          >, miễn phí đến hết ngày {{ freeUntil }}</template
        >.
      </p>
      <div class="deposit-box" data-deposit>
        <p class="mb-1">
          Ký quỹ: <strong>{{ formatPrice(deposit.balance) }}</strong> (tối thiểu
          {{ formatPrice(deposit.minimum) }})
        </p>
        <p v-if="shortfall > 0" class="text-danger small mb-2" data-deposit-shortfall>
          Còn thiếu {{ formatPrice(deposit.shortfall)
          }}<template v-if="deposit.due_at"> , cần nộp trước {{ moment(deposit.due_at) }}</template
          >. Quá hạn gian hàng chỉ nhận đơn thanh toán ZaloPay (không bị khóa).
        </p>
        <form v-if="shortfall > 0" class="deposit-form" @submit.prevent="pay">
          <label for="deposit-amount" class="form-label small">Số tiền nộp (₫)</label>
          <div class="input-group">
            <input
              id="deposit-amount"
              v-model="amount"
              class="form-control"
              inputmode="numeric"
              :min="whole(deposit.shortfall)"
              required
            />
            <button type="submit" class="btn btn-primary" :disabled="busy" data-deposit-pay>
              Nộp qua ZaloPay
            </button>
          </div>
        </form>
      </div>
    </template>
    <ul v-if="!shop.cod_available || shop.demoted" class="small mb-0 tier-limits" data-tier-limits>
      <li v-if="shop.deposit_cod_blocked">Chỉ nhận đơn ZaloPay cho tới khi nộp đủ ký quỹ.</li>
      <li v-if="shop.fee_cod_blocked">
        Chỉ nhận đơn ZaloPay vì phí sàn quá hạn; thanh toán đủ để nhận COD lại.
      </li>
      <li v-if="shop.demoted">Gian hàng đang bị giảm hiển thị vì phí sàn quá hạn.</li>
    </ul>

    <h3 class="h6 mt-3">Đóng hoặc mở lại gian hàng</h3>
    <template v-if="closed">
      <p class="small" data-shop-closed>
        Gian hàng đã đóng ngày {{ day(shop.closed_at) }}.<template
          v-if="shop.deposit_refund_due_at && Number(deposit.balance) > 0"
        >
          Ký quỹ được giữ đến {{ moment(shop.deposit_refund_due_at) }}, sau đó sàn hoàn phần còn lại
          sau khi trừ phí còn nợ.</template
        >
        Mở lại cần thanh toán hết phí sàn còn nợ<template v-if="shop.official">
          và nộp đủ ký quỹ</template
        >.
      </p>
      <button
        type="button"
        class="btn btn-primary"
        :disabled="busy"
        data-shop-reopen
        @click="reopen"
      >
        Mở lại gian hàng
      </button>
    </template>
    <template v-else-if="shop.status === 'ACTIVE'">
      <p v-if="busyWork" class="small text-secondary" data-shop-open-work>
        Chưa đóng được: còn {{ left.orders }} đơn, {{ left.returns }} yêu cầu trả hàng và
        {{ left.auctions }} phiên đấu giá chưa xong.
      </p>
      <p v-else class="small text-secondary">
        Đóng gian hàng sẽ ẩn gian hàng và mọi tin đang bán.<template
          v-if="Number(deposit.balance) > 0"
        >
          Ký quỹ được giữ {{ policy.refund_hold_days }} ngày rồi hoàn lại sau khi trừ phí còn
          nợ.</template
        >
      </p>
      <button
        v-if="!confirming"
        type="button"
        class="btn btn-outline-danger"
        :disabled="busy || busyWork"
        data-shop-close
        @click="confirming = true"
      >
        Đóng gian hàng
      </button>
      <form v-else class="close-form" data-shop-close-form @submit.prevent="close">
        <label for="close-reason" class="form-label small">Lý do đóng gian hàng</label>
        <textarea
          id="close-reason"
          v-model="reason"
          class="form-control mb-2"
          rows="2"
          minlength="5"
          maxlength="500"
          required
        ></textarea>
        <div class="d-flex gap-2">
          <button
            type="button"
            class="btn btn-outline-secondary"
            :disabled="busy"
            @click="confirming = false"
          >
            Hủy bỏ
          </button>
          <button type="submit" class="btn btn-danger" :disabled="busy || reason.trim().length < 5">
            Xác nhận đóng gian hàng
          </button>
        </div>
      </form>
    </template>
  </section>
</template>
<style scoped>
.seller-tier .progress {
  height: 0.5rem;
}
.deposit-box {
  border: 1px solid var(--bs-border-color);
  border-radius: 0.75rem;
  padding: 0.75rem;
}
.deposit-form {
  max-width: 24rem;
}
.tier-limits {
  margin-top: 0.75rem;
  padding-left: 1.1rem;
  color: var(--bs-danger-text-emphasis);
}
</style>
