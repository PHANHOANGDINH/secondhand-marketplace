<!-- Quản trị: doanh thu sàn và công nợ gian hàng. -->
<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue'
import {
  adminFinance,
  adminShopLedger,
  decideFeeClaim,
  recordLedgerPayment,
} from '../api/finance.api'
import { useFeedback } from '../composables/useFeedback'
import { formatPrice, formatSignedPrice, subtractPrice } from '../composables/productPresentation'
import DomainFeedback from '../components/DomainFeedback.vue'
import PageHeader from '../components/ui/PageHeader.vue'
import LedgerTable from '../components/LedgerTable.vue'

// Platform revenue (commission minus the platform vouchers it pays for), the fee each shop owes (paid by transfer
// to the platform's QR code, reported by the seller and confirmed here) and what the platform owes each shop.
const data = ref(null)
// This month in local time (toISOString is UTC: early on the 1st it would still give last month).
const today = new Date()
const month = ref(`${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, '0')}`)
const selected = ref(null)
const ledger = ref(null)
const payment = reactive({ direction: 'FROM_SHOP', amount: '', reference: '', note: '' })
const rejecting = ref(null)
const rejectReason = ref('')
const when = (value) =>
  new Date(value).toLocaleString('vi-VN', { dateStyle: 'short', timeStyle: 'short' })
const whole = (amount) => String(Math.abs(Number(amount || 0)))
// The fee comes first: it is what most shops owe.
function prefill(row) {
  const direction =
    Number(row.fee_owed) > 0 || Number(row.payout_owed) <= 0 ? 'FROM_SHOP' : 'TO_SHOP'
  Object.assign(payment, {
    direction,
    amount: whole(direction === 'FROM_SHOP' ? row.fee_owed : row.payout_owed),
    reference: '',
    note: '',
  })
}
const { busy, error, errors, success, run } = useFeedback()
// A cleared month picker sends nothing: the server uses this month.
const query = () => (month.value ? { month: month.value } : {})
async function load() {
  await run(async () => (data.value = await adminFinance(query())))
}
// The amount as it will be recorded: VND without thousands separators ("38100", not "38.100").
const amount = computed(() =>
  payment.amount.includes('.') ? payment.amount.trim() : `${payment.amount.trim()}.00`,
)
const amountPreview = computed(() => formatPrice(amount.value))
const owedText = computed(() =>
  payment.direction === 'FROM_SHOP'
    ? `Gian hàng còn nợ phí sàn ${formatPrice(selected.value?.fee_owed)}.`
    : `Sàn còn phải chuyển cho gian hàng ${formatPrice(selected.value?.payout_owed)}.`,
)
function direct(direction) {
  payment.direction = direction
  payment.amount = whole(
    direction === 'FROM_SHOP' ? selected.value?.fee_owed : selected.value?.payout_owed,
  )
}
async function open(row) {
  selected.value = row
  prefill(row)
  await run(async () => (ledger.value = await adminShopLedger(row.shop.id)))
}
async function decide(claim, action) {
  const ok = await run(
    async () => {
      await decideFeeClaim(claim.id, {
        action,
        expected_status: 'PENDING',
        ...(action === 'REJECT' ? { reason: rejectReason.value } : {}),
      })
      data.value = await adminFinance(query())
    },
    action === 'CONFIRM' ? 'Đã xác nhận khoản phí sàn.' : 'Đã từ chối và báo cho người bán.',
  )
  if (ok) {
    rejecting.value = null
    rejectReason.value = ''
  }
}
async function pay() {
  const row = selected.value
  const ok = await run(async () => {
    await recordLedgerPayment(row.shop.id, {
      direction: payment.direction,
      amount: amount.value,
      reference: payment.reference,
      ...(payment.note ? { note: payment.note } : {}),
    })
    ledger.value = await adminShopLedger(row.shop.id)
    data.value = await adminFinance(query())
    selected.value = data.value.shops.find((item) => item.shop.id === row.shop.id) || null
  }, 'Đã ghi nhận thanh toán.')
  if (ok && selected.value) prefill(selected.value)
}
watch(month, load)
onMounted(load)
</script>
<template>
  <section>
    <PageHeader
      title="Doanh thu sàn"
      eyebrow="Quản trị"
      description="Phí sàn thu được, phần sàn bù mã giảm giá, khoản người bán báo đã chuyển và công nợ với từng gian hàng."
    />
    <div class="d-flex gap-2 align-items-center mb-3">
      <label for="finance-month" class="form-label m-0">Tháng</label>
      <input id="finance-month" v-model="month" type="month" class="form-control w-auto" />
    </div>
    <DomainFeedback :busy="busy" :error="error" :success="success" />
    <template v-if="data">
      <div class="finance-kpis">
        <article class="workspace-panel">
          <span>Đơn đã tính phí</span><strong>{{ data.orders }}</strong>
        </article>
        <article class="workspace-panel">
          <span>Doanh thu gian hàng</span
          ><strong>{{ formatPrice(subtractPrice(data.gross, data.refunds)) }}</strong>
        </article>
        <article class="workspace-panel">
          <span>Phí sàn ({{ Number(data.commission_rate) * 100 }}%)</span
          ><strong>{{ formatPrice(data.commission) }}</strong>
        </article>
        <article class="workspace-panel">
          <span>Sàn bù mã giảm giá</span><strong>−{{ formatPrice(data.platform_subsidy) }}</strong>
        </article>
        <article class="workspace-panel" data-net>
          <span>Lợi nhuận sàn</span
          ><strong :class="Number(data.net) >= 0 ? 'text-success' : 'text-danger'">{{
            formatSignedPrice(data.net, { plus: false })
          }}</strong>
        </article>
      </div>
      <h2 class="h5 mt-4">Người bán báo đã chuyển phí sàn</h2>
      <p v-if="!data.pending_claims.length" data-no-claims>Không có khoản nào chờ xác nhận.</p>
      <ul v-else class="finance-shops finance-claims" data-fee-claims>
        <li v-for="claim in data.pending_claims" :key="claim.id" :data-fee-claim="claim.id">
          <span
            ><strong>{{ claim.shop.name }}</strong> · {{ formatPrice(claim.amount) }} · mã
            {{ claim.reference }}
            <small class="d-block text-secondary"
              >{{ when(claim.created_at) }}{{ claim.note ? ` · ${claim.note}` : '' }}</small
            >
            <a v-if="claim.receipt_url" :href="claim.receipt_url" target="_blank" rel="noopener"
              >Xem biên lai</a
            ></span
          >
          <form
            v-if="rejecting === claim.id"
            class="d-flex gap-2"
            @submit.prevent="decide(claim, 'REJECT')"
          >
            <label class="visually-hidden" :for="`reject-${claim.id}`">Lý do từ chối</label>
            <input
              :id="`reject-${claim.id}`"
              v-model="rejectReason"
              class="form-control form-control-sm"
              maxlength="900"
              placeholder="Lý do (người bán sẽ đọc)"
              required
            />
            <button class="btn btn-sm btn-danger" :disabled="busy" data-claim-reject-send>
              Từ chối
            </button>
            <button type="button" class="btn btn-sm btn-link" @click="rejecting = null">Hủy</button>
          </form>
          <span v-else class="d-flex gap-2">
            <button
              type="button"
              class="btn btn-sm btn-primary"
              :disabled="busy"
              data-claim-confirm
              @click="decide(claim, 'CONFIRM')"
            >
              Đã nhận tiền
            </button>
            <button
              type="button"
              class="btn btn-sm btn-outline-danger"
              :disabled="busy"
              data-claim-reject
              @click="rejecting = claim.id"
            >
              Từ chối
            </button>
          </span>
        </li>
      </ul>
      <p class="small text-secondary mt-2 mb-0">
        Chỉ bấm "Đã nhận tiền" sau khi thấy khoản chuyển trong tài khoản ngân hàng của sàn. Gian
        hàng bị khóa vì nợ phí sẽ tự mở lại khi đã nộp đủ phần quá hạn.
      </p>
      <h2 class="h5 mt-4">Công nợ với gian hàng</h2>
      <p v-if="!data.shops.length">Không có gian hàng nào đang có công nợ.</p>
      <ul v-else class="finance-shops">
        <li v-for="row in data.shops" :key="row.shop.id" :data-shop-balance="row.shop.id">
          <span
            >{{ row.shop.name }}
            <span v-if="row.shop.fee_locked" class="badge text-bg-danger"
              >Khóa vì nợ phí</span
            ></span
          >
          <span class="small">
            <span :class="Number(row.fee_owed) > 0 ? 'text-danger' : 'text-secondary'"
              >Nợ phí sàn {{ formatPrice(row.fee_owed) }}</span
            >
            ·
            <span :class="Number(row.payout_owed) > 0 ? 'text-success' : 'text-secondary'"
              >Sàn cần chuyển {{ formatPrice(row.payout_owed) }}</span
            ></span
          >
          <button type="button" class="btn btn-sm btn-outline-primary" @click="open(row)">
            Chi tiết
          </button>
        </li>
      </ul>
    </template>
    <section v-if="selected" class="workspace-panel mt-4" data-shop-ledger>
      <h2 class="h5">{{ selected.shop.name }}</h2>
      <form class="finance-pay" @submit.prevent="pay">
        <strong>Ghi nhận thanh toán ngoài hệ thống</strong>
        <div class="btn-group btn-group-sm" role="group" aria-label="Chiều thanh toán">
          <button
            type="button"
            class="btn"
            :class="payment.direction === 'FROM_SHOP' ? 'btn-primary' : 'btn-outline-primary'"
            :aria-pressed="payment.direction === 'FROM_SHOP'"
            data-direction="FROM_SHOP"
            @click="direct('FROM_SHOP')"
          >
            Gian hàng nộp phí sàn
          </button>
          <button
            type="button"
            class="btn"
            :class="payment.direction === 'TO_SHOP' ? 'btn-primary' : 'btn-outline-primary'"
            :aria-pressed="payment.direction === 'TO_SHOP'"
            data-direction="TO_SHOP"
            @click="direct('TO_SHOP')"
          >
            Sàn chuyển tiền cho gian hàng
          </button>
        </div>
        <p class="small text-secondary mb-0" data-pay-hint>
          {{ owedText }} Số tiền đã điền sẵn bằng toàn bộ khoản nợ; sửa lại nếu chỉ thanh toán một
          phần. Chỉ ghi nhận sau khi tiền đã chuyển xong (ngoài hệ thống).
        </p>
        <div class="row g-2">
          <div class="col-sm-4">
            <label class="form-label" for="pay-amount">{{
              payment.direction === 'TO_SHOP'
                ? 'Số tiền sàn đã chuyển (₫)'
                : 'Số tiền gian hàng đã trả (₫)'
            }}</label>
            <input
              id="pay-amount"
              v-model="payment.amount"
              class="form-control"
              inputmode="numeric"
              placeholder="VD: 38100"
              aria-describedby="pay-amount-preview"
              required
            />
            <small
              id="pay-amount-preview"
              class="d-block mt-1"
              :class="amountPreview === '—' ? 'text-danger' : 'text-secondary'"
              data-pay-preview
              >{{
                amountPreview === '—'
                  ? 'Nhập số tiền bằng chữ số, không dùng dấu chấm phân cách hàng nghìn.'
                  : `Sẽ ghi nhận: ${amountPreview}`
              }}</small
            >
          </div>
          <div class="col-sm-4">
            <label class="form-label" for="pay-ref">Mã giao dịch chuyển khoản</label>
            <input
              id="pay-ref"
              v-model="payment.reference"
              class="form-control"
              maxlength="100"
              placeholder="Mã trên sao kê ngân hàng"
              required
            />
          </div>
          <div class="col-sm-4">
            <label class="form-label" for="pay-note">Ghi chú</label>
            <input
              id="pay-note"
              v-model="payment.note"
              class="form-control"
              maxlength="1000"
              placeholder="Không bắt buộc"
            />
          </div>
        </div>
        <p v-for="(messages, field) in errors" :key="field" class="text-danger small mb-0">
          {{ messages.join(' ') }}
        </p>
        <button
          class="btn btn-primary mt-2"
          :disabled="busy || amountPreview === '—'"
          data-pay-submit
        >
          Ghi nhận thanh toán
        </button>
      </form>
      <h3 class="h6 mt-4">Lịch sử số dư</h3>
      <p class="small text-secondary">
        Số dư thay đổi là phần chênh lệch sau khi trừ phí: dấu + là sàn nợ thêm gian hàng, dấu − là
        gian hàng nợ thêm sàn.
      </p>
      <LedgerTable v-if="ledger" :entries="ledger.entries" />
    </section>
  </section>
</template>
<style scoped>
.finance-kpis {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
  gap: var(--space-3);
}
.finance-kpis .workspace-panel {
  display: grid;
  gap: 0.25rem;
}
.finance-kpis span {
  color: var(--muted);
  font-size: 0.85rem;
}
.finance-kpis strong {
  font-family: var(--font-money);
  font-size: 1.3rem;
}
.finance-shops {
  display: grid;
  gap: var(--space-2);
  margin: 0;
  padding: 0;
  list-style: none;
}
.finance-shops li {
  display: grid;
  grid-template-columns: 1fr auto auto;
  align-items: center;
  gap: var(--space-3);
  padding: var(--space-2) var(--space-3);
  border: 1px solid var(--border);
  border-radius: var(--radius-sm);
}
.finance-shops.finance-claims li {
  grid-template-columns: 1fr auto;
}
.finance-pay {
  display: grid;
  gap: var(--space-2);
  margin-bottom: var(--space-3);
  padding: var(--space-3);
  border: 1px solid var(--border);
  border-radius: var(--radius-sm);
}
.finance-pay > .btn {
  justify-self: start;
}
</style>
