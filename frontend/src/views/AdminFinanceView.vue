<!-- Quản trị: doanh thu dịch vụ của sàn và tiền cần chuyển cho gian hàng. -->
<script setup>
import LteSmallBox from '../components/lte/LteSmallBox.vue'
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { adminFinance, adminShopLedger, recordLedgerPayment } from '../api/finance.api'
import { useFeedback } from '../composables/useFeedback'
import { formatPrice } from '../composables/productPresentation'
import DomainFeedback from '../components/DomainFeedback.vue'
import PageHeader from '../components/ui/PageHeader.vue'
import LedgerTable from '../components/LedgerTable.vue'
import ServiceRevenue from '../components/admin/ServiceRevenue.vue'
import ServicePurchases from '../components/admin/ServicePurchases.vue'

// Selling is free: the platform earns from the listing services sellers buy (top), and it holds the ZaloPay money of each shop and transfers all of it. Here an administrator sees
// what is still to transfer and records each bank transfer.
const data = ref(null)
// This month in local time (toISOString is UTC: early on the 1st it would still give last month).
const today = new Date()
const month = ref(`${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, '0')}`)
const selected = ref(null)
const ledger = ref(null)
const payment = reactive({ amount: '', reference: '', note: '' })
const whole = (amount) => String(Math.abs(Number(amount || 0)))
// The whole payout, to be edited for a partial transfer.
function prefill(row) {
  Object.assign(payment, { amount: whole(row.payout_owed), reference: '', note: '' })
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
const owedText = computed(
  () => `Sàn còn phải chuyển cho gian hàng ${formatPrice(selected.value?.payout_owed)}.`,
)
async function open(row) {
  selected.value = row
  prefill(row)
  await run(async () => (ledger.value = await adminShopLedger(row.shop.id)))
}
async function pay() {
  const row = selected.value
  const ok = await run(async () => {
    await recordLedgerPayment(row.shop.id, {
      direction: 'TO_SHOP',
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
      title="Doanh thu và chuyển tiền"
      eyebrow="Quản trị"
      description="Doanh thu từ dịch vụ tin đăng, và tiền đơn ZaloPay sàn giữ hộ cần chuyển cho từng gian hàng."
    />
    <div class="d-flex gap-2 align-items-center mb-3">
      <label for="finance-month" class="form-label m-0">Tháng</label>
      <input id="finance-month" v-model="month" type="month" class="form-control w-auto" />
    </div>
    <DomainFeedback :busy="busy" :error="error" :success="success" />
    <template v-if="data">
      <ServiceRevenue v-if="data.services" :report="data.services" />
      <ServicePurchases :month="month" @refunded="load" />
      <h2 class="h5 mt-5">Tiền đơn hàng sàn giữ hộ</h2>
      <div class="finance-kpis">
        <LteSmallBox
          :value="data.orders"
          :format="String"
          label="Đơn đã ghi sổ"
          icon="receipt"
          tone="dark"
        />
        <LteSmallBox
          :value="data.platform_subsidy"
          :format="formatPrice"
          label="Sàn bù mã giảm giá"
          icon="ticket"
          tone="dark"
        />
      </div>
      <h2 class="h5 mt-4">Tiền cần chuyển cho gian hàng</h2>
      <p v-if="!data.shops.length">Không có gian hàng nào đang chờ chuyển tiền.</p>
      <ul v-else class="finance-shops">
        <li v-for="row in data.shops" :key="row.shop.id" :data-shop-balance="row.shop.id">
          <span>{{ row.shop.name }}</span>
          <span class="small text-success">Sàn cần chuyển {{ formatPrice(row.payout_owed) }}</span>
          <button type="button" class="btn btn-sm btn-outline-primary" @click="open(row)">
            Chi tiết
          </button>
        </li>
      </ul>
    </template>
    <section v-if="selected" class="workspace-panel mt-4" data-shop-ledger>
      <h2 class="h5">{{ selected.shop.name }}</h2>
      <form class="finance-pay" @submit.prevent="pay">
        <strong>Ghi nhận sàn đã chuyển tiền cho gian hàng</strong>
        <p class="small text-secondary mb-0" data-pay-hint>
          {{ owedText }} Số tiền đã điền sẵn bằng toàn bộ khoản nợ; sửa lại nếu chỉ thanh toán một
          phần. Chỉ ghi nhận sau khi tiền đã chuyển xong (ngoài hệ thống).
        </p>
        <div class="row g-2">
          <div class="col-sm-4">
            <label class="form-label" for="pay-amount">Số tiền sàn đã chuyển (₫)</label>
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
      <h3 class="h6 mt-4">Lịch sử chuyển khoản</h3>
      <p class="small text-secondary">
        Các đơn đã ghi sổ và các lần chuyển khoản. Doanh thu của gian hàng thuộc về gian hàng nên
        không hiển thị ở đây.
      </p>
      <LedgerTable v-if="ledger" :entries="ledger.entries" admin />
    </section>
  </section>
</template>
<style scoped>
.finance-kpis {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
  gap: var(--space-3);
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
