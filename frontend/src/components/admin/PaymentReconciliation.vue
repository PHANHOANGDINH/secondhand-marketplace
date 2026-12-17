<!-- Quản trị: đối soát một khoản ZaloPay về sau khi đơn đã hủy hoặc bị thừa (trong chi tiết đơn hàng). -->
<script setup>
import { computed, nextTick, onUnmounted, ref, watch } from 'vue'
import * as api from '../../api/admin.api'
import { domainError } from '../../api/domain.api'
import { formatPrice } from '../../composables/productPresentation'
import { getPaymentMethodLabel, getReconciliationOutcomeLabel } from '../../utils/labels'
import { localizeValidationErrors } from '../../utils/validationLabels'
import StatusBadge from '../ui/StatusBadge.vue'
import AccessibleDialog from '../ui/AccessibleDialog.vue'
import DomainFeedback from '../DomainFeedback.vue'
const props = defineProps({ paymentId: { type: String, required: true } })
const emit = defineEmits(['resolved'])
const payment = ref(null),
  error = ref(''),
  success = ref('')
const dialog = ref(null),
  outcome = ref('REFUNDED_OUTSIDE'),
  note = ref(''),
  step = ref('form'),
  saving = ref(false),
  dialogError = ref(''),
  fieldErrors = ref({})
let sequence = 0,
  disposed = false
const time = (value) => (value ? new Date(value).toLocaleString('vi-VN') : '—')
const canSubmit = computed(() => !saving.value && note.value.trim().length > 0)
async function load() {
  const ticket = ++sequence
  error.value = ''
  try {
    const detail = await api.getAdminPayment(props.paymentId)
    if (!disposed && ticket === sequence) payment.value = detail
  } catch (failure) {
    if (!disposed && ticket === sequence) error.value = domainError(failure)
  }
}
function open(row) {
  dialog.value = row
  outcome.value = 'REFUNDED_OUTSIDE'
  note.value = ''
  step.value = 'form'
  dialogError.value = ''
  fieldErrors.value = {}
}
function close() {
  if (!saving.value) dialog.value = null
}
async function submit() {
  if (!canSubmit.value || !dialog.value) return
  // Recording a refund is irreversible here, so it always takes a second, explicit confirmation.
  if (outcome.value === 'REFUNDED_OUTSIDE' && step.value === 'form') {
    step.value = 'confirm'
    await nextTick()
    document.getElementById('reconciliation-confirm')?.focus()
    return
  }
  const target = dialog.value
  saving.value = true
  dialogError.value = ''
  fieldErrors.value = {}
  try {
    const updated = await api.resolveReconciliation(target.id, {
      outcome: outcome.value,
      note: note.value.trim(),
      expected_status: target.status,
    })
    if (disposed) return
    dialog.value = null
    payment.value = updated
    success.value = `Đã ghi nhận đối soát: ${getReconciliationOutcomeLabel(outcome.value)}.`
    emit('resolved', updated)
  } catch (failure) {
    if (disposed) return
    step.value = 'form'
    fieldErrors.value = localizeValidationErrors(failure.response?.data?.errors)
    dialogError.value =
      failure.response?.status === 409
        ? outcome.value === 'KEEP_PAID'
          ? 'Không thể giữ khoản thanh toán này hoặc giao dịch đã thay đổi. Tải lại và kiểm tra trước khi thử lại.'
          : 'Giao dịch đã thay đổi hoặc đã được đối soát. Vui lòng tải lại.'
        : domainError(failure)
  } finally {
    if (!disposed) saving.value = false
  }
}
watch(() => props.paymentId, load, { immediate: true })
onUnmounted(() => {
  disposed = true
  sequence++
})
</script>
<template>
  <div class="payment-reconciliation-wrap">
    <DomainFeedback :error="error" :success="success" />
    <div v-if="payment" class="payment-reconciliation" :data-payment-detail="payment.id">
      <h4 class="h6">Khoản thanh toán lần {{ payment.attempt_number }}</h4>
      <dl class="payment-facts">
        <dt>Phương thức</dt>
        <dd>{{ getPaymentMethodLabel(payment.method) }}</dd>
        <dt>Trạng thái thanh toán</dt>
        <dd><StatusBadge :status="payment.status" domain="payment" /></dd>
        <dt>Số tiền</dt>
        <dd>{{ formatPrice(payment.amount) }}</dd>
        <dt>Mã giao dịch của sàn</dt>
        <dd class="text-break">{{ payment.transaction_reference }}</dd>
        <dt>Mã giao dịch cổng thanh toán</dt>
        <dd class="text-break">{{ payment.gateway_transaction_id || '—' }}</dd>
        <dt>Tạo lúc</dt>
        <dd>{{ time(payment.created_at) }}</dd>
      </dl>
      <p v-if="payment.order.has_other_paid_payment" class="alert alert-warning">
        Đơn này đã có một khoản thanh toán thành công khác: khoản này là tiền thừa.
      </p>
      <template v-if="!payment.reconciliation_open">
        <p class="mb-1">
          <strong>Đã đối soát</strong> lúc {{ time(payment.reconciliation_resolved_at) }}
        </p>
        <p v-if="payment.reconciliation_resolved_by" class="mb-1">
          Người xử lý: {{ payment.reconciliation_resolved_by.name }}
        </p>
        <p class="payment-note"><strong>Ghi chú:</strong> {{ payment.reconciliation_note }}</p>
      </template>
      <button
        v-else-if="payment.can_resolve"
        type="button"
        class="btn btn-primary"
        :data-resolve="payment.id"
        @click="open(payment)"
      >
        Xử lý đối soát
      </button>
      <p v-else class="text-secondary mb-0">
        Bạn không thể tự đối soát khoản thanh toán thuộc đơn hàng của chính mình.
      </p>
    </div>
    <AccessibleDialog
      v-if="dialog"
      id="reconciliation-dialog"
      title="Xử lý đối soát"
      :description="`Đơn ${dialog.order.order_code} · ${formatPrice(dialog.amount)}`"
      :busy="saving"
      @dismiss="close"
    >
      <form id="reconciliation-form" @submit.prevent="submit">
        <fieldset :disabled="saving || step === 'confirm'" class="mb-3">
          <legend class="h6">Kết quả đối soát</legend>
          <div class="form-check">
            <input
              id="outcome-refunded"
              v-model="outcome"
              class="form-check-input"
              type="radio"
              name="outcome"
              value="REFUNDED_OUTSIDE"
            /><label class="form-check-label" for="outcome-refunded"
              >{{ getReconciliationOutcomeLabel('REFUNDED_OUTSIDE') }}
              <small class="d-block text-secondary"
                >Bạn đã hoàn tiền cho người mua qua cổng thanh toán hoặc kênh khác. Thanh toán được
                ghi là đã hoàn tiền.</small
              ></label
            >
          </div>
          <div class="form-check mt-2">
            <input
              id="outcome-keep"
              v-model="outcome"
              class="form-check-input"
              type="radio"
              name="outcome"
              value="KEEP_PAID"
              :disabled="!dialog.can_keep_paid"
            /><label class="form-check-label" for="outcome-keep"
              >{{ getReconciliationOutcomeLabel('KEEP_PAID') }}
              <small class="d-block text-secondary">{{
                dialog.can_keep_paid
                  ? 'Tiền hợp lệ và đơn còn hiệu lực. Thanh toán được ghi là đã thanh toán để người bán tiếp tục xử lý đơn.'
                  : 'Không khả dụng: đơn đã bị hủy, đã có khoản thanh toán khác hoặc số tiền không khớp.'
              }}</small></label
            >
          </div>
          <div v-for="message in fieldErrors.outcome || []" :key="message" class="text-danger">
            {{ message }}
          </div>
          <label for="reconciliation-note" class="form-label mt-3"
            >Ghi chú đối soát <span aria-hidden="true">*</span></label
          ><textarea
            id="reconciliation-note"
            v-model="note"
            name="note"
            class="form-control"
            rows="3"
            maxlength="1000"
            required
            :aria-invalid="!!fieldErrors.note"
            aria-describedby="reconciliation-note-help"
          />
          <p id="reconciliation-note-help" class="form-text">
            Bắt buộc. Ghi mã hoàn tiền, kênh xử lý hoặc căn cứ giữ khoản thanh toán.
          </p>
          <div v-for="message in fieldErrors.note || []" :key="message" class="text-danger">
            {{ message }}
          </div>
        </fieldset>
        <div v-if="step === 'confirm'" class="alert alert-warning" data-confirm-step>
          <p class="mb-2">
            <strong>Xác nhận lần cuối.</strong> Hệ thống không tự hoàn tiền. Chỉ tiếp tục khi bạn đã
            hoàn {{ formatPrice(dialog.amount) }} cho người mua ở bên ngoài hệ thống. Thao tác này
            không thể hoàn tác.
          </p>
        </div>
        <p v-if="dialogError" class="text-danger" role="alert">{{ dialogError }}</p>
      </form>
      <template #footer>
        <button
          v-if="step === 'confirm'"
          type="button"
          class="btn btn-outline-secondary"
          :disabled="saving"
          @click="step = 'form'"
        >
          Quay lại
        </button>
        <button type="button" class="btn btn-outline-secondary" :disabled="saving" @click="close">
          Hủy bỏ
        </button>
        <button
          id="reconciliation-confirm"
          type="submit"
          form="reconciliation-form"
          :class="step === 'confirm' ? 'btn btn-danger' : 'btn btn-primary'"
          :disabled="!canSubmit"
        >
          {{
            saving
              ? 'Đang lưu…'
              : step === 'confirm'
                ? 'Tôi đã hoàn tiền, ghi nhận'
                : outcome === 'REFUNDED_OUTSIDE'
                  ? 'Tiếp tục'
                  : 'Ghi nhận đối soát'
          }}
        </button>
      </template>
    </AccessibleDialog>
  </div>
</template>
<style scoped>
.payment-facts {
  display: grid;
  grid-template-columns: minmax(8rem, 40%) 1fr;
  gap: 0.35rem 1rem;
}
.payment-facts dt {
  font-weight: 600;
  color: var(--bs-secondary-color);
}
.payment-facts dd {
  margin: 0;
}
.payment-note {
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}
@media (max-width: 767px) {
  .payment-facts {
    grid-template-columns: 1fr;
  }
}
</style>
