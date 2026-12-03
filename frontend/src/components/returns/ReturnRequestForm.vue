<!-- Biểu mẫu yêu cầu trả hàng. -->
<script setup>
import { computed, reactive, ref } from 'vue'
import AppIcon from '../ui/AppIcon.vue'
import { formatPrice } from '../../composables/productPresentation'
import { useFeedback } from '../../composables/useFeedback'
import { requestReturn } from '../../api/return.api'
import { returnReasonLabels, sellerFaultReasons } from '../../utils/labels'

// The buyer asks to return one delivered line. The quote (paid share, fee) comes from the API; the
// server computes the final amounts again when the request is sent.
const props = defineProps({
  item: { type: Object, required: true },
  paymentMethod: { type: String, default: 'COD' },
})
const emit = defineEmits(['created', 'close'])
const MAX_IMAGES = 5
const { busy, error, errors, run } = useFeedback()
const form = reactive({ quantity: 1, reason: '', description: '', refund_account: '' })
const images = ref([])
const quote = computed(() => props.item.return_quote)
const reasons = computed(() =>
  Object.keys(returnReasonLabels).filter(
    (reason) => !quote.value.seller_fault_only || sellerFaultReasons.includes(reason),
  ),
)
const sellerFault = computed(() => sellerFaultReasons.includes(form.reason))
const whole = computed(() => Number(form.quantity) === props.item.quantity)
const refund = computed(() => Number(quote.value.paid_amount) - Number(quote.value.buyer_fee))
const deadline = computed(() =>
  quote.value.deadline
    ? new Date(quote.value.deadline).toLocaleString('vi-VN', {
        dateStyle: 'short',
        timeStyle: 'short',
      })
    : '',
)

function pick(event) {
  images.value = Array.from(event.target.files || []).slice(0, MAX_IMAGES)
}
async function submit() {
  const data = new FormData()
  data.append('quantity', String(form.quantity))
  data.append('reason', form.reason)
  data.append('description', form.description)
  if (props.paymentMethod !== 'ZALOPAY') data.append('refund_account', form.refund_account)
  images.value.forEach((file) => data.append('images[]', file))
  await run(async () => emit('created', await requestReturn(props.item.id, data)))
}
</script>
<template>
  <form class="return-request" :data-return-form="item.id" @submit.prevent="submit">
    <header class="return-request-head">
      <h4 class="h6 mb-0">Yêu cầu trả: {{ item.product_name }}</h4>
      <button type="button" class="btn btn-sm btn-link" @click="emit('close')">Đóng</button>
    </header>
    <p class="small text-secondary mb-2">
      <AppIcon name="clock" :size="14" /> Hạn gửi yêu cầu: {{ deadline }}. Người bán có 48 giờ để
      phản hồi.
    </p>
    <div v-if="item.quantity > 1" class="mb-2">
      <label class="form-label" :for="`return-qty-${item.id}`">Số lượng trả</label>
      <input
        :id="`return-qty-${item.id}`"
        v-model.number="form.quantity"
        type="number"
        min="1"
        :max="item.quantity"
        class="form-control"
        required
      />
    </div>
    <div class="mb-2">
      <label class="form-label" :for="`return-reason-${item.id}`">Lý do</label>
      <select :id="`return-reason-${item.id}`" v-model="form.reason" class="form-select" required>
        <option value="" disabled>Chọn lý do</option>
        <option v-for="reason in reasons" :key="reason" :value="reason">
          {{ returnReasonLabels[reason] }}
        </option>
      </select>
      <p v-if="quote.seller_fault_only" class="form-text">
        Món đấu giá chỉ được trả khi không đúng với tin đăng.
      </p>
    </div>
    <div class="mb-2">
      <label class="form-label" :for="`return-desc-${item.id}`">Mô tả vấn đề</label>
      <textarea
        :id="`return-desc-${item.id}`"
        v-model="form.description"
        class="form-control"
        rows="3"
        minlength="10"
        maxlength="1000"
        required
        placeholder="Ví dụ: màn hình có vết nứt góc trái, mô tả ghi không trầy xước."
      />
    </div>
    <div class="mb-2">
      <label class="form-label" :for="`return-images-${item.id}`"
        >Ảnh bằng chứng {{ sellerFault ? '(bắt buộc)' : '(không bắt buộc)' }}</label
      >
      <input
        :id="`return-images-${item.id}`"
        type="file"
        class="form-control"
        accept="image/jpeg,image/png,image/webp"
        multiple
        :required="sellerFault"
        @change="pick"
      />
      <p class="form-text">
        Tối đa {{ MAX_IMAGES }} ảnh JPG, PNG hoặc WebP, mỗi ảnh tối đa 5 MB. Nên chụp lúc mở hộp.
      </p>
    </div>
    <div v-if="paymentMethod !== 'ZALOPAY'" class="mb-2">
      <label class="form-label" :for="`return-account-${item.id}`">Tài khoản nhận hoàn tiền</label>
      <input
        :id="`return-account-${item.id}`"
        v-model="form.refund_account"
        class="form-control"
        maxlength="255"
        required
        placeholder="Ngân hàng · số tài khoản · tên chủ tài khoản"
      />
      <p class="form-text">
        Đơn thanh toán khi nhận hàng: người bán chuyển khoản hoàn tiền vào tài khoản này.
      </p>
    </div>

    <div v-if="form.reason" class="return-request-quote" role="status">
      <template v-if="sellerFault">
        <strong>Miễn phí trả hàng</strong> khi người bán hoặc quản trị viên xác nhận lỗi. Hoàn
        {{ whole ? formatPrice(quote.paid_amount) : 'theo số lượng trả' }}. Nếu kết luận không phải
        lỗi người bán, phí trả hàng {{ formatPrice(quote.buyer_fee) }} sẽ được trừ.
      </template>
      <template v-else>
        Phí trả hàng (người mua đổi ý): <strong>{{ formatPrice(quote.buyer_fee) }}</strong
        >. Số tiền hoàn dự kiến:
        <strong>{{ whole ? formatPrice(refund) : 'tính theo số lượng trả' }}</strong
        >.
      </template>
    </div>

    <p v-if="error" class="text-danger small mb-1" role="alert">{{ error }}</p>
    <p v-for="(messages, field) in errors" :key="field" class="text-danger small mb-1">
      {{ messages.join(' ') }}
    </p>
    <button class="btn btn-primary btn-icon mt-2" :disabled="busy">
      <AppIcon name="send" :size="16" />{{ busy ? 'Đang gửi…' : 'Gửi yêu cầu trả hàng' }}
    </button>
  </form>
</template>
<style scoped>
.return-request {
  display: grid;
  gap: 0.25rem;
  padding: var(--space-3);
  border: 1px solid var(--primary);
  border-radius: var(--radius-md);
  background: var(--surface);
}
.return-request-head {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: var(--space-2);
}
.return-request-quote {
  padding: var(--space-2) var(--space-3);
  border-radius: var(--radius-sm);
  background: var(--surface-2);
  font-size: 0.875rem;
}
</style>
