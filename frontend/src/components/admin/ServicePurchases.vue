<!-- Quản trị: các lượt mua dịch vụ tin đăng trong tháng và hoàn tiền (bắt buộc lý do). -->
<script setup>
import { reactive, ref, watch } from 'vue'
import { listServicePurchases, refundServicePurchase } from '../../api/finance.api'
import { domainError } from '../../api/domain.api'
import { formatPrice } from '../../composables/productPresentation'
import { moment, purchaseStatusLabels, serviceTypeLabels } from '../../composables/servicePresentation'
import DomainFeedback from '../DomainFeedback.vue'

const props = defineProps({ month: { type: String, default: '' } })
const emit = defineEmits(['refunded'])
// A refund goes back through ZaloPay when the money came through it; otherwise the administrator pays it back by hand
// and records it here. Only a service that has not started is refunded, and asking twice refunds nothing more.
const filters = [
  ['', 'Tất cả'],
  ['PAID', 'Đã thanh toán'],
  ['REFUNDED', 'Đã hoàn tiền'],
  ['REFUND_OPEN', 'Hoàn tiền chưa xong'],
  ['PENDING', 'Chờ thanh toán'],
  ['FAILED', 'Không thanh toán'],
]
const refundLabels = { PENDING: 'Đang hoàn tiền', FAILED: 'Hoàn tiền chưa thành công', DONE: 'Đã hoàn tiền' }
const status = ref(''),
  page = ref(1),
  rows = ref([]),
  meta = ref(null),
  loading = ref(false),
  error = ref(''),
  notice = ref(''),
  editing = ref(null),
  sending = ref(false)
const form = reactive({ reason: '', manual: false, errors: {} })

async function load() {
  loading.value = true
  error.value = ''
  try {
    const params = { page: page.value, ...(props.month ? { month: props.month } : {}), ...(status.value ? { status: status.value } : {}) }
    const result = await listServicePurchases(params)
    rows.value = result.data
    meta.value = result.meta
  } catch (failure) {
    error.value = domainError(failure)
  } finally {
    loading.value = false
  }
}
function open(row) {
  editing.value = row.id
  notice.value = ''
  // Not through ZaloPay (or ZaloPay refused): only a refund paid by hand can be recorded.
  Object.assign(form, { reason: '', manual: !row.zalopay, errors: {} })
}
async function refund(row) {
  sending.value = true
  error.value = ''
  form.errors = {}
  try {
    const result = await refundServicePurchase(row.id, { expected_status: row.status, reason: form.reason.trim(), manual: form.manual })
    notice.value =
      result.refund.status === 'DONE'
        ? `Đã hoàn ${formatPrice(row.amount)} cho “${row.shop.name}”.`
        : result.refund.status === 'FAILED'
          ? `ZaloPay chưa hoàn được tiền: ${result.refund.message || 'không rõ lý do'}. Bạn có thể thử lại, hoặc chuyển tiền thủ công rồi ghi nhận.`
          : 'Đã gửi yêu cầu hoàn tiền tới ZaloPay, đang chờ kết quả.'
    editing.value = null
    emit('refunded')
    await load()
  } catch (failure) {
    form.errors = failure.response?.data?.errors || {}
    error.value = domainError(failure)
    // Changed meanwhile (409): show it as it is now.
    if (failure.response?.status === 409) await load()
  } finally {
    sending.value = false
  }
}
watch(
  () => [props.month, status.value],
  () => {
    page.value = 1
    load()
  },
)
watch(page, load)
load()
</script>
<template>
  <section class="workspace-panel mt-5" aria-labelledby="service-purchases-title" data-service-purchases>
    <div class="workspace-panel-heading flex-wrap gap-2">
      <h2 id="service-purchases-title" class="h5 m-0">Lượt mua dịch vụ và hoàn tiền</h2>
      <div class="d-flex align-items-center gap-2">
        <label for="service-purchase-status" class="form-label m-0">Lọc</label>
        <select id="service-purchase-status" v-model="status" class="form-select w-auto">
          <option v-for="[value, label] in filters" :key="value" :value="value">{{ label }}</option>
        </select>
      </div>
    </div>
    <p v-if="meta?.open_refunds" class="alert alert-warning" role="status" data-open-refunds>
      {{ meta.open_refunds }} lượt hoàn tiền chưa xong (chờ chuyển tiền thủ công hoặc ZaloPay chưa hoàn được).
      <button type="button" class="btn btn-link p-0 align-baseline" @click="status = 'REFUND_OPEN'">Xem</button>
    </p>
    <DomainFeedback :busy="loading" :error="error" :success="notice" />
    <p v-if="!loading && !rows.length" class="text-secondary">Không có lượt mua nào.</p>
    <ul v-else class="purchase-rows">
      <li v-for="row in rows" :key="row.id" class="purchase-row" :data-purchase-row="row.id">
        <div class="purchase-main">
          <strong>{{ row.package.name }}</strong>
          <span>{{ row.shop.name }}{{ row.product ? ` · ${row.product.name}` : ' · Cả gian hàng' }}</span>
          <small class="text-secondary"
            >{{ moment(row.created_at) }} · {{ serviceTypeLabels[row.package.type] }} · {{ formatPrice(row.amount) }}</small
          >
          <small v-if="row.refund" class="purchase-refund" data-refund-state>
            {{ refundLabels[row.refund.status] }}
            {{ row.refund.method === 'MANUAL' ? '(thủ công)' : '(ZaloPay)' }} · {{ row.refund.reason
            }}{{ row.refund.message ? ` · ${row.refund.message}` : '' }}
          </small>
        </div>
        <div class="purchase-side">
          <span class="purchase-status">{{ purchaseStatusLabels[row.status] || row.status }}</span>
          <button
            v-if="row.refundable && editing !== row.id"
            type="button"
            class="btn btn-sm btn-outline-danger"
            :data-refund="row.id"
            @click="open(row)"
          >
            {{ row.refund ? 'Hoàn lại' : 'Hoàn tiền' }}
          </button>
          <small v-else-if="row.status === 'PAID' && row.refusal" class="text-secondary">{{ row.refusal }}</small>
        </div>
        <form v-if="editing === row.id" class="purchase-form" data-refund-form @submit.prevent="refund(row)">
          <label class="form-label" :for="`refund-reason-${row.id}`">Lý do hoàn tiền</label>
          <textarea
            :id="`refund-reason-${row.id}`"
            v-model="form.reason"
            class="form-control"
            rows="2"
            minlength="5"
            maxlength="500"
            required
          ></textarea>
          <p v-if="form.errors.reason" class="text-danger small m-0">{{ form.errors.reason[0] }}</p>
          <div class="form-check">
            <input
              :id="`refund-manual-${row.id}`"
              v-model="form.manual"
              class="form-check-input"
              type="checkbox"
              :disabled="!row.zalopay"
            />
            <label class="form-check-label" :for="`refund-manual-${row.id}`">
              Tôi đã chuyển tiền cho người bán ngoài ZaloPay (ghi nhận hoàn thủ công)
            </label>
          </div>
          <p class="small text-secondary m-0">
            {{
              form.manual
                ? 'Sàn chỉ ghi nhận, không gửi tiền qua ZaloPay.'
                : `ZaloPay sẽ hoàn ${formatPrice(row.amount)} vào tài khoản đã thanh toán.`
            }}
            Dịch vụ chưa chạy sẽ dừng ngay.
          </p>
          <div class="d-flex flex-wrap gap-2">
            <button class="btn btn-danger btn-sm" :disabled="sending">
              {{ sending ? 'Đang hoàn tiền…' : 'Xác nhận hoàn tiền' }}
            </button>
            <button type="button" class="btn btn-outline-secondary btn-sm" :disabled="sending" @click="editing = null">
              Hủy
            </button>
          </div>
        </form>
      </li>
    </ul>
    <nav v-if="meta && meta.last_page > 1" class="d-flex align-items-center gap-2 mt-3" aria-label="Trang lượt mua">
      <button type="button" class="btn btn-sm btn-outline-secondary" :disabled="page <= 1 || loading" @click="page--">
        Trang trước
      </button>
      <span class="small">Trang {{ meta.current_page }}/{{ meta.last_page }}</span>
      <button
        type="button"
        class="btn btn-sm btn-outline-secondary"
        :disabled="page >= meta.last_page || loading"
        @click="page++"
      >
        Trang sau
      </button>
    </nav>
  </section>
</template>
<style scoped>
.purchase-rows {
  display: grid;
  gap: var(--space-2);
  margin: 0;
  padding: 0;
  list-style: none;
}
.purchase-row {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto;
  gap: var(--space-2) var(--space-4);
  align-items: start;
  padding: var(--space-3) var(--space-4);
  border: 1px solid var(--border);
  border-radius: var(--radius-md);
}
.purchase-main {
  display: grid;
  gap: 2px;
  min-width: 0;
  overflow-wrap: anywhere;
}
.purchase-side {
  display: grid;
  gap: var(--space-2);
  justify-items: end;
  text-align: end;
  max-width: 16rem;
}
.purchase-status {
  font-weight: 600;
  font-size: var(--font-size-small);
}
.purchase-refund {
  color: var(--warning-ink);
}
.purchase-form {
  display: grid;
  grid-column: 1 / -1;
  gap: var(--space-2);
  padding-top: var(--space-2);
  border-top: 1px solid var(--border);
}
@media (max-width: 575.98px) {
  .purchase-row {
    grid-template-columns: minmax(0, 1fr);
  }
  .purchase-side {
    justify-items: start;
    text-align: start;
    max-width: none;
  }
}
</style>
