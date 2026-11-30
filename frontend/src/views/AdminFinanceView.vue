<script setup>
import { onMounted, reactive, ref, watch } from 'vue'
import { adminFinance, adminShopLedger, recordLedgerPayment } from '../api/finance.api'
import { useFeedback } from '../composables/useFeedback'
import { formatPrice } from '../composables/productPresentation'
import DomainFeedback from '../components/DomainFeedback.vue'
import PageHeader from '../components/ui/PageHeader.vue'
import LedgerTable from '../components/LedgerTable.vue'

// Platform revenue (commission minus the platform vouchers it pays for) and what each shop owes or is owed.
const data = ref(null)
const month = ref(new Date().toISOString().slice(0, 7))
const selected = ref(null)
const ledger = ref(null)
const payment = reactive({ amount: '', reference: '', note: '' })
const { busy, error, errors, success, run } = useFeedback()
async function load() {
  await run(async () => (data.value = await adminFinance({ month: month.value })))
}
async function open(row) {
  selected.value = row
  Object.assign(payment, { amount: String(Math.abs(Number(row.balance))), reference: '', note: '' })
  await run(async () => (ledger.value = await adminShopLedger(row.shop.id)))
}
async function pay() {
  const row = selected.value
  const direction = Number(row.balance) > 0 ? 'TO_SHOP' : 'FROM_SHOP'
  const amount = payment.amount.includes('.') ? payment.amount : `${payment.amount}.00`
  const ok = await run(async () => {
    await recordLedgerPayment(row.shop.id, {
      direction,
      amount,
      reference: payment.reference,
      ...(payment.note ? { note: payment.note } : {}),
    })
    ledger.value = await adminShopLedger(row.shop.id)
    data.value = await adminFinance({ month: month.value })
    selected.value = data.value.shops.find((item) => item.shop.id === row.shop.id) || null
  }, 'Đã ghi nhận thanh toán.')
  if (ok && selected.value) payment.amount = String(Math.abs(Number(selected.value.balance)))
}
watch(month, load)
onMounted(load)
</script>
<template>
  <section>
    <PageHeader
      title="Doanh thu sàn"
      eyebrow="Quản trị"
      description="Phí sàn thu được, phần sàn bù mã giảm giá, và số dư với từng gian hàng."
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
          ><strong>{{ formatPrice(Number(data.gross) - Number(data.refunds)) }}</strong>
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
            formatPrice(data.net)
          }}</strong>
        </article>
      </div>
      <h2 class="h5 mt-4">Số dư với gian hàng</h2>
      <p v-if="!data.shops.length">Không có gian hàng nào đang có số dư.</p>
      <ul v-else class="finance-shops">
        <li v-for="row in data.shops" :key="row.shop.id" :data-shop-balance="row.shop.id">
          <span>{{ row.shop.name }}</span>
          <span :class="Number(row.balance) > 0 ? 'text-success' : 'text-danger'"
            >{{ Number(row.balance) > 0 ? 'Sàn nợ' : 'Gian hàng nợ' }}
            {{ formatPrice(Math.abs(Number(row.balance))) }}</span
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
        <strong>{{
          Number(selected.balance) > 0
            ? 'Ghi nhận sàn đã chuyển tiền cho gian hàng'
            : 'Ghi nhận gian hàng đã thanh toán phí'
        }}</strong>
        <div class="row g-2">
          <div class="col-sm-4">
            <label class="form-label" for="pay-amount">Số tiền (₫)</label>
            <input
              id="pay-amount"
              v-model="payment.amount"
              class="form-control"
              inputmode="decimal"
              required
            />
          </div>
          <div class="col-sm-4">
            <label class="form-label" for="pay-ref">Mã giao dịch</label>
            <input
              id="pay-ref"
              v-model="payment.reference"
              class="form-control"
              maxlength="100"
              required
            />
          </div>
          <div class="col-sm-4">
            <label class="form-label" for="pay-note">Ghi chú</label>
            <input id="pay-note" v-model="payment.note" class="form-control" maxlength="1000" />
          </div>
        </div>
        <p v-for="(messages, field) in errors" :key="field" class="text-danger small mb-0">
          {{ messages.join(' ') }}
        </p>
        <button class="btn btn-primary mt-2" :disabled="busy">Ghi nhận</button>
      </form>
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
.finance-pay {
  display: grid;
  gap: var(--space-2);
  margin-bottom: var(--space-3);
}
</style>
