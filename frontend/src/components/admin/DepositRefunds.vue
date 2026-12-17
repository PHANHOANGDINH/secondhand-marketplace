<!-- Quản trị: hoàn ký quỹ cho gian hàng đã đóng (sàn chuyển khoản tay rồi ghi nhận ở đây). -->
<script setup>
import { onMounted, reactive, ref } from 'vue'
import { depositRefunds, refundDeposit } from '../../api/finance.api'
import { domainError } from '../../api/domain.api'
import { formatPrice } from '../../composables/productPresentation'

// A closed shop's deposit is held, the fee still owed is offset against it, and what is left goes back to the
// seller. The administrator transfers it by hand and records it here: the amount is the whole balance.
const rows = ref([]),
  open = ref(null),
  busy = ref(false),
  error = ref(''),
  notice = ref('')
const form = reactive({ reference: '', note: '' })
const when = (value) =>
  value ? new Date(value).toLocaleString('vi-VN', { dateStyle: 'short', timeStyle: 'short' }) : ''
async function load() {
  rows.value = await depositRefunds()
}
function start(row) {
  open.value = row.shop.id
  Object.assign(form, { reference: '', note: '' })
}
async function record(row) {
  busy.value = true
  error.value = ''
  notice.value = ''
  try {
    await refundDeposit(row.shop.id, {
      amount: row.balance,
      reference: form.reference.trim(),
      note: form.note.trim(),
    })
    open.value = null
    notice.value = `Đã ghi nhận hoàn ${formatPrice(row.balance)} cho ${row.shop.name}.`
    await load()
  } catch (failure) {
    error.value = domainError(failure)
  } finally {
    busy.value = false
  }
}
onMounted(async () => {
  try {
    await load()
  } catch (failure) {
    error.value = domainError(failure)
  }
})
</script>
<template>
  <section id="deposit-refunds" class="mt-4" data-deposit-refunds>
    <h2 class="h5">Hoàn ký quỹ gian hàng đã đóng</h2>
    <p v-if="error" class="alert alert-danger" role="alert">{{ error }}</p>
    <p v-if="notice" class="alert alert-success" role="status">{{ notice }}</p>
    <p v-if="!rows.length" data-no-deposit-refunds>Không có khoản ký quỹ nào cần hoàn.</p>
    <ul v-else class="finance-shops">
      <li v-for="row in rows" :key="row.shop.id" :data-deposit-refund="row.shop.id">
        <span
          ><strong>{{ row.shop.name }}</strong> · cần hoàn {{ formatPrice(row.balance) }}
          <small class="d-block text-secondary"
            >Đóng {{ when(row.closed_at) }} · hết hạn giữ {{ when(row.refund_due_at) }}</small
          >
          <small v-if="Number(row.fee_owed) > 0" class="d-block text-danger"
            >Còn nợ phí {{ formatPrice(row.fee_owed) }}: sàn sẽ tự cấn trừ trước khi hoàn.</small
          ></span
        >
        <form v-if="open === row.shop.id" class="deposit-refund-form" @submit.prevent="record(row)">
          <label class="visually-hidden" :for="`refund-ref-${row.shop.id}`">Mã giao dịch</label>
          <input
            :id="`refund-ref-${row.shop.id}`"
            v-model="form.reference"
            class="form-control form-control-sm"
            maxlength="100"
            placeholder="Mã giao dịch chuyển khoản"
            required
          />
          <label class="visually-hidden" :for="`refund-note-${row.shop.id}`">Ghi chú</label>
          <input
            :id="`refund-note-${row.shop.id}`"
            v-model="form.note"
            class="form-control form-control-sm"
            minlength="5"
            maxlength="1000"
            placeholder="Ghi chú (ít nhất 5 ký tự)"
            required
          />
          <button class="btn btn-sm btn-primary" :disabled="busy" data-deposit-refund-send>
            Ghi nhận đã hoàn
          </button>
          <button type="button" class="btn btn-sm btn-link" @click="open = null">Hủy</button>
        </form>
        <button
          v-else
          type="button"
          class="btn btn-sm btn-outline-primary"
          :disabled="busy || Number(row.fee_owed) > 0"
          data-deposit-refund-open
          @click="start(row)"
        >
          Hoàn ký quỹ
        </button>
      </li>
    </ul>
  </section>
</template>
<style scoped>
.deposit-refund-form {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
}
</style>
