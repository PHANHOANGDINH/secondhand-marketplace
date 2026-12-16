<!-- Người bán: thu nhập và phí sàn. -->
<script setup>
import LteSmallBox from '../components/lte/LteSmallBox.vue'
import { computed, onMounted, reactive, ref } from 'vue'
import { sellerFinance, submitFeeClaim } from '../api/finance.api'
import { useFeedback } from '../composables/useFeedback'
import { formatPrice } from '../composables/productPresentation'
import DomainFeedback from '../components/DomainFeedback.vue'
import PageHeader from '../components/ui/PageHeader.vue'
import EmptyState from '../components/ui/EmptyState.vue'
import LedgerTable from '../components/LedgerTable.vue'
import TrustedShopBadge from '../components/ui/TrustedShopBadge.vue'

// The shop's money with the platform. The fee is progressive by month (revenue up to the free threshold pays
// nothing) and new shops pay nothing at first. ZaloPay orders: the fee is taken out of the money the platform
// pays. COD orders: the fee is owed by the due day of the next month, offset first against ZaloPay money not yet
// paid out, the rest paid to the platform's QR code. Overdue fees go through steps (block listings, hide, lock).
const data = ref(null),
  noShop = ref(false)
const { busy, error, errors, success, run } = useFeedback()
const percent = computed(() => (data.value ? `${Number(data.value.commission_rate) * 100}%` : ''))
const fee = computed(() => Number(data.value?.fee_owed || 0))
const overdue = computed(() => Number(data.value?.overdue_fee || 0))
const pending = computed(() => data.value?.claims.find((claim) => claim.status === 'PENDING'))
const policy = computed(() => data.value?.policy || null)
const steps = computed(
  () => policy.value?.overdue_steps || { remind: 0, block_listing: 7, hide_shop: 15, lock: 30 },
)
// The end of the new-shop exemption, while it lasts.
const freeUntil = computed(() => {
  const until = policy.value?.new_shop_free_until
  return until && new Date(until) > new Date() ? new Date(until).toLocaleDateString('vi-VN') : ''
})
// Where the shop is on the overdue steps, and what comes next.
const overdueStatus = computed(() => {
  const shop = data.value?.shop || {}
  const { block_listing: block, hide_shop: hide, lock } = steps.value
  if (shop.fee_locked)
    return 'Gian hàng đang bị tạm khóa. Hãy chuyển đủ phần quá hạn và báo cho sàn (hoặc gửi kháng nghị); sàn xác nhận xong gian hàng sẽ tự mở lại.'
  if (shop.hidden)
    return `Gian hàng đang bị ẩn khỏi trang công khai và không đăng được tin mới. Quá hạn ${lock} ngày gian hàng sẽ bị tạm khóa.`
  if (shop.listing_blocked)
    return `Gian hàng không đăng được tin mới. Quá hạn ${hide} ngày gian hàng sẽ bị ẩn, ${lock} ngày bị tạm khóa.`
  return `Quá hạn ${block} ngày gian hàng bị chặn đăng tin mới, ${hide} ngày bị ẩn, ${lock} ngày bị tạm khóa.`
})
const date = (value) => value.split('-').reverse().join('/')
const when = (value) =>
  new Date(value).toLocaleString('vi-VN', { dateStyle: 'short', timeStyle: 'short' })
const CLAIM_STATUS = {
  PENDING: 'Chờ sàn xác nhận',
  CONFIRMED: 'Đã xác nhận',
  REJECTED: 'Bị từ chối',
}
// VND without separators, as the API takes it ("45000", not "45.000").
const whole = (amount) => String(amount || '').replace(/\.00$/, '')
const claim = reactive({ amount: '', reference: '', note: '', receipt: null })
const copied = ref('')

async function load() {
  try {
    data.value = await sellerFinance()
    claim.amount = whole(data.value.fee_owed)
  } catch (failure) {
    // The API answers 404 when the signed-in account has not opened a shop yet.
    if (failure.response?.status !== 404) throw failure
    noShop.value = true
  }
}
async function copy(text, what) {
  try {
    await navigator.clipboard.writeText(text)
    copied.value = what
  } catch {
    copied.value = ''
  }
}
function pickReceipt(event) {
  claim.receipt = event.target.files?.[0] || null
}
async function report() {
  const form = new FormData()
  form.append('amount', claim.amount.trim())
  form.append('reference', claim.reference.trim())
  if (claim.note.trim()) form.append('note', claim.note.trim())
  if (claim.receipt) form.append('receipt', claim.receipt)
  const ok = await run(async () => {
    await submitFeeClaim(form)
    data.value = await sellerFinance()
  }, 'Đã báo cho sàn. Sàn sẽ đối chiếu tài khoản và xác nhận.')
  if (ok)
    Object.assign(claim, {
      amount: whole(data.value.fee_owed),
      reference: '',
      note: '',
      receipt: null,
    })
}
onMounted(() => run(load))
</script>
<template>
  <section>
    <PageHeader
      title="Thu nhập & phí sàn"
      eyebrow="Không gian người bán"
      description="Phí sàn tính trên doanh thu thực của mỗi đơn thành công, sau khi hết hạn trả hàng."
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
    <template v-if="data">
      <p v-if="overdue > 0" class="alert alert-danger" role="alert" data-fee-overdue>
        Phí sàn quá hạn: <strong>{{ formatPrice(data.overdue_fee) }}</strong
        ><template v-if="data.overdue_days != null">
          (đã quá hạn {{ data.overdue_days }} ngày)</template
        >. {{ overdueStatus }}
      </p>
      <p v-if="data.shop.is_trusted" class="finance-trusted" data-finance-trusted>
        <TrustedShopBadge /> Bạn đã thanh toán phí sàn đúng hạn các kỳ gần nhất.
      </p>
      <div class="finance-cards">
        <LteSmallBox
          data-fee
          :value="formatPrice(data.fee_owed)"
          label="Phí sàn cần nộp"
          icon="wallet"
          :tone="fee > 0 ? 'danger' : 'success'"
        >
          <span v-if="data.next_due" data-fee-due
            >Cần nộp {{ formatPrice(data.next_due.amount) }} trước hết ngày
            {{ date(data.next_due.date) }}</span
          >
          <span v-else>Bạn đã nộp đủ phí sàn.</span>
        </LteSmallBox>
        <LteSmallBox
          data-payout
          :value="formatPrice(data.payout_owed)"
          label="Sàn cần chuyển cho bạn"
          icon="receipt"
          tone="success"
        >
          <span>Tiền đơn ZaloPay (đã trừ phí sàn) và phần sàn bù mã giảm giá.</span>
        </LteSmallBox>
        <article class="workspace-panel">
          <span class="text-secondary small">Cách tính</span>
          <p class="small mb-0" data-fee-policy>
            Phí sàn {{ percent }} doanh thu thực (tiền hàng − mã của gian hàng − hàng đã hoàn tiền),
            tính lũy tiến theo tháng<template
              v-if="policy && Number(policy.free_monthly_threshold) > 0"
              >: {{ formatPrice(policy.free_monthly_threshold) }} doanh thu đầu tiên mỗi tháng được
              miễn phí, chỉ phần vượt chịu phí</template
            >.<template v-if="freeUntil">
              Gian hàng mới được miễn phí sàn đến hết ngày {{ freeUntil }}.</template
            >
            Đơn được tính sau {{ data.return_window_days }} ngày kể từ khi giao. Đơn ZaloPay: sàn
            trừ phí ngay vào tiền chuyển cho bạn. Đơn COD: phí của tháng đến hạn ngày
            {{ data.due_day }}
            tháng sau; đến hạn sàn tự cấn trừ vào tiền ZaloPay chưa chuyển, phần còn lại nộp qua mã
            QR. Mã giảm giá của sàn do sàn chịu.
          </p>
        </article>
      </div>

      <section v-if="fee > 0 || pending" class="workspace-panel fee-pay" data-fee-payment>
        <h2 class="h5">Thanh toán phí sàn</h2>
        <div class="fee-pay-grid">
          <figure class="fee-qr">
            <a
              v-if="data.payment.qr_url"
              :href="data.payment.qr_url"
              target="_blank"
              rel="noopener"
              title="Mở mã QR cỡ lớn"
              ><img :src="data.payment.qr_url" alt="Mã QR chuyển khoản phí sàn" data-fee-qr
            /></a>
            <figcaption v-else class="small text-secondary" data-fee-no-qr>
              Sàn chưa cài mã QR thanh toán. Vui lòng liên hệ quản trị viên.
            </figcaption>
          </figure>
          <div>
            <ol class="fee-steps">
              <li>Mở ứng dụng ngân hàng và quét mã QR.</li>
              <li>
                Số tiền: <strong>{{ formatPrice(data.fee_owed) }}</strong>
                <button
                  type="button"
                  class="btn btn-sm btn-link"
                  data-copy-amount
                  @click="copy(whole(data.fee_owed), 'amount')"
                >
                  {{ copied === 'amount' ? 'Đã sao chép' : 'Sao chép' }}
                </button>
              </li>
              <li>
                Nội dung chuyển khoản: <strong>{{ data.payment.transfer_content }}</strong>
                <button
                  type="button"
                  class="btn btn-sm btn-link"
                  data-copy-content
                  @click="copy(data.payment.transfer_content, 'content')"
                >
                  {{ copied === 'content' ? 'Đã sao chép' : 'Sao chép' }}
                </button>
              </li>
              <li>Chuyển xong, báo cho sàn ở bên dưới kèm mã giao dịch.</li>
            </ol>
            <p v-if="pending" class="alert alert-info small mb-0" data-fee-pending>
              Bạn đã báo chuyển {{ formatPrice(pending.amount) }} (mã {{ pending.reference }}) lúc
              {{ when(pending.created_at) }}. Sàn đang đối chiếu và sẽ xác nhận.
            </p>
            <form v-else class="fee-claim" data-fee-claim @submit.prevent="report">
              <div class="row g-2">
                <div class="col-sm-6">
                  <label class="form-label" for="claim-amount">Số tiền đã chuyển (₫)</label>
                  <input
                    id="claim-amount"
                    v-model="claim.amount"
                    class="form-control"
                    inputmode="numeric"
                    required
                  />
                  <small class="text-secondary">{{ formatPrice(claim.amount) }}</small>
                </div>
                <div class="col-sm-6">
                  <label class="form-label" for="claim-ref">Mã giao dịch</label>
                  <input
                    id="claim-ref"
                    v-model="claim.reference"
                    class="form-control"
                    maxlength="100"
                    placeholder="Mã trên biên lai ngân hàng"
                    required
                  />
                </div>
                <div class="col-sm-6">
                  <label class="form-label" for="claim-note">Ghi chú</label>
                  <input
                    id="claim-note"
                    v-model="claim.note"
                    class="form-control"
                    maxlength="1000"
                    placeholder="Không bắt buộc"
                  />
                </div>
                <div class="col-sm-6">
                  <label class="form-label" for="claim-receipt">Ảnh biên lai</label>
                  <input
                    id="claim-receipt"
                    type="file"
                    class="form-control"
                    accept="image/jpeg,image/png,image/webp"
                    @change="pickReceipt"
                  />
                </div>
              </div>
              <p v-for="(messages, field) in errors" :key="field" class="text-danger small mb-0">
                {{ messages.join(' ') }}
              </p>
              <button class="btn btn-primary mt-2" :disabled="busy" data-fee-claim-submit>
                Tôi đã chuyển khoản
              </button>
            </form>
          </div>
        </div>
      </section>

      <section v-if="data.claims.length" class="mb-4" data-fee-claims>
        <h2 class="h6">Các lần báo chuyển khoản</h2>
        <ul class="fee-claims">
          <li v-for="row in data.claims" :key="row.id" :data-claim-status="row.status">
            <span
              >{{ when(row.created_at) }} · {{ formatPrice(row.amount) }} · mã
              {{ row.reference }}</span
            >
            <span
              class="badge"
              :class="{
                'text-bg-warning': row.status === 'PENDING',
                'text-bg-success': row.status === 'CONFIRMED',
                'text-bg-danger': row.status === 'REJECTED',
              }"
              >{{ CLAIM_STATUS[row.status] }}</span
            >
            <small v-if="row.review_reason" class="d-block text-secondary">{{
              row.review_reason
            }}</small>
          </li>
        </ul>
      </section>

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
.fee-pay {
  margin-bottom: var(--space-4);
}
.fee-pay-grid {
  display: grid;
  grid-template-columns: minmax(0, 300px) 1fr;
  gap: var(--space-4);
  align-items: start;
}
.fee-qr {
  margin: 0;
}
.fee-qr img {
  width: 100%;
  max-width: 300px;
  /* rounded enough to hide the dark corners of a phone screenshot of the QR card */
  border-radius: 1.6rem;
  box-shadow: 0 0 0 1px var(--border);
  background: #fff;
}
.fee-steps {
  padding-left: 1.2rem;
}
.fee-steps li + li {
  margin-top: 0.25rem;
}
.fee-steps .btn-link {
  padding: 0 0.25rem;
  vertical-align: baseline;
}
.fee-claim > .btn {
  justify-self: start;
}
.fee-claims {
  display: grid;
  gap: var(--space-2);
  margin: 0;
  padding: 0;
  list-style: none;
}
.fee-claims li {
  padding: var(--space-2) var(--space-3);
  border: 1px solid var(--border);
  border-radius: var(--radius-sm);
}
.fee-claims .badge {
  margin-left: 0.5rem;
}
@media (max-width: 575px) {
  .fee-pay-grid {
    grid-template-columns: 1fr;
  }
}
</style>
