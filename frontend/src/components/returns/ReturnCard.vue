<!-- Thẻ một yêu cầu trả hàng. -->
<script setup>
import { computed, reactive, ref } from 'vue'
import AppIcon from '../ui/AppIcon.vue'
import StatusBadge from '../ui/StatusBadge.vue'
import ProductPhoto from '../ProductPhoto.vue'
import { formatPrice } from '../../composables/productPresentation'
import { useFeedback } from '../../composables/useFeedback'
import { returnActionFor } from '../../api/return.api'
import ReportDialog from '../ReportDialog.vue'
import { getPaymentMethodLabel, returnReasonLabels } from '../../utils/labels'

// One return as the buyer, the seller or an administrator sees it, with the steps that side can take now
// (the API lists them in `actions` and checks them again). The buyer and the seller settle it between them; an
// administrator only looks. A buyer who disagrees reports the shop, with this order and return attached.
const props = defineProps({
  ret: { type: Object, required: true },
  role: { type: String, default: 'buyer' },
  // List pages show which order the return belongs to.
  showOrder: Boolean,
})
const emit = defineEmits(['updated'])
const { busy, error, errors, run } = useFeedback()
const open = ref('')
const form = reactive({ reason: '', carrier: '', tracking_code: '', reference: '' })

const labels = computed(() => ({
  cancel: 'Hủy yêu cầu',
  ship: 'Tôi đã gửi hàng trả',
  approve: 'Đồng ý trả hàng',
  reject: 'Từ chối',
  receive: 'Đã nhận lại hàng',
  refund: 'Đã hoàn tiền',
}))
// The buyer may report the shop while the return is not settled in their favour.
const canReport = computed(
  () =>
    props.role === 'buyer' &&
    props.ret.shop?.id &&
    ['REJECTED', 'DISPUTED', 'REQUESTED', 'RECEIVED'].includes(props.ret.status),
)
const danger = (action) => ['cancel', 'reject'].includes(action)
const needsReason = (action) => action === 'reject'
const date = (value) =>
  value ? new Date(value).toLocaleString('vi-VN', { dateStyle: 'short', timeStyle: 'short' }) : ''
const orderLink = computed(() =>
  props.role === 'seller'
    ? `/seller/orders/${props.ret.shop_order_id}`
    : `/orders/${props.ret.order_id}`,
)

function choose(action) {
  open.value = open.value === action ? '' : action
  Object.assign(form, { reason: '', carrier: '', tracking_code: '', reference: '' })
}
async function submit() {
  const action = open.value
  const data = { action, expected_status: props.ret.status }
  if (needsReason(action) || (action === 'approve' && form.reason)) data.reason = form.reason
  if (action === 'ship')
    Object.assign(data, { carrier: form.carrier, tracking_code: form.tracking_code })
  if (action === 'refund') data.reference = form.reference
  await run(async () => {
    const updated = await returnActionFor[props.role](props.ret.id, data)
    open.value = ''
    emit('updated', updated)
  })
}
</script>
<template>
  <article class="return-card" :data-return="ret.id">
    <header class="return-card-head">
      <ProductPhoto
        :src="ret.product_image_url"
        :alt="ret.product_name"
        class="return-card-photo"
      />
      <div class="return-card-title">
        <strong>{{ ret.product_name }}</strong>
        <span class="text-secondary small"
          >Trả {{ ret.quantity }} món · {{ returnReasonLabels[ret.reason] || ret.reason }}</span
        >
        <span v-if="showOrder" class="small"
          ><RouterLink v-if="role !== 'admin'" :to="orderLink">Đơn {{ ret.order_code }}</RouterLink
          ><template v-else>Đơn {{ ret.order_code }} · {{ ret.shop?.name }}</template> ·
          {{ getPaymentMethodLabel(ret.payment_method) }}</span
        >
      </div>
      <StatusBadge :status="ret.status" domain="return" />
    </header>

    <p class="return-card-text">{{ ret.description }}</p>
    <div v-if="ret.evidence_urls.length" class="return-card-evidence" aria-label="Ảnh bằng chứng">
      <a
        v-for="(url, index) in ret.evidence_urls"
        :key="url"
        :href="url"
        target="_blank"
        rel="noopener"
        ><img :src="url" :alt="`Ảnh bằng chứng ${index + 1}`" loading="lazy"
      /></a>
    </div>

    <dl class="return-card-money">
      <div>
        <dt>Giá trị món trả</dt>
        <dd>{{ formatPrice(ret.item_amount) }}</dd>
      </div>
      <div>
        <dt>Phí trả hàng</dt>
        <dd v-if="Number(ret.fee_amount) > 0">
          −{{ formatPrice(ret.fee_amount) }} <small>(người mua chịu)</small>
        </dd>
        <dd v-else>Miễn phí <small>(lỗi người bán)</small></dd>
      </div>
      <div class="return-card-refund">
        <dt>Số tiền hoàn</dt>
        <dd>{{ formatPrice(ret.refund_amount) }}</dd>
      </div>
    </dl>

    <ul class="return-card-facts">
      <li v-if="ret.status === 'REQUESTED'">
        <AppIcon name="clock" :size="15" />Người bán phản hồi trước {{ date(ret.respond_by) }}
      </li>
      <li v-if="ret.refund_account">
        <AppIcon name="wallet" :size="15" />Tài khoản nhận hoàn tiền:
        <strong>{{ ret.refund_account }}</strong>
      </li>
      <li v-if="ret.seller_note">
        <AppIcon name="store" :size="15" />Người bán: {{ ret.seller_note }}
      </li>
      <!-- Requests from before the change may carry a dispute and an administrator's note. -->
      <li v-if="ret.dispute_reason">
        <AppIcon name="flag" :size="15" />Khiếu nại: {{ ret.dispute_reason }}
      </li>
      <li v-if="ret.admin_note">
        <AppIcon name="shield" :size="15" />Quản trị viên: {{ ret.admin_note }}
      </li>
      <li v-if="ret.status === 'DISPUTED' && role !== 'admin'">
        <AppIcon name="store" :size="15" />Yêu cầu này đã chuyển lại cho người bán quyết định.
      </li>
      <li v-if="ret.return_tracking_code">
        <AppIcon name="truck" :size="15" />Gửi trả qua {{ ret.return_carrier }} · mã
        {{ ret.return_tracking_code }}
      </li>
      <li v-if="ret.refund_reference">
        <AppIcon name="check" :size="15" />Mã giao dịch hoàn tiền: {{ ret.refund_reference }}
        <template v-if="ret.refunded_at"> · {{ date(ret.refunded_at) }}</template>
      </li>
      <li v-if="role === 'seller' && ret.payment_method === 'ZALOPAY' && ret.status === 'RECEIVED'">
        <AppIcon name="wallet" :size="15" />Đơn ZaloPay: bạn chuyển hoàn cho người mua; sàn trả lại
        số tiền này cho bạn khi chốt sổ đơn.
      </li>
    </ul>
    <ReportDialog
      v-if="canReport"
      target-type="SHOP"
      :target-id="ret.shop.id"
      :shop-order-id="ret.shop_order_id"
      :return-request-id="ret.id"
      label="Tố cáo gian hàng"
    />

    <p v-if="error" class="text-danger small mb-2" role="alert">{{ error }}</p>
    <div v-if="ret.actions.length" class="return-card-actions">
      <button
        v-for="action in ret.actions"
        :key="action"
        type="button"
        class="btn btn-sm"
        :class="
          open === action
            ? 'btn-secondary'
            : danger(action)
              ? 'btn-outline-danger'
              : 'btn-outline-primary'
        "
        :aria-expanded="open === action"
        :data-return-action="action"
        @click="choose(action)"
      >
        {{ labels[action] }}
      </button>
    </div>
    <form v-if="open" class="return-card-form" @submit.prevent="submit">
      <template v-if="open === 'ship'">
        <label class="form-label" :for="`carrier-${ret.id}`">Đơn vị vận chuyển</label>
        <input
          :id="`carrier-${ret.id}`"
          v-model="form.carrier"
          class="form-control"
          required
          maxlength="100"
          placeholder="Ví dụ: GHN, GHTK, Viettel Post"
        />
        <label class="form-label mt-2" :for="`tracking-${ret.id}`">Mã vận đơn</label>
        <input
          :id="`tracking-${ret.id}`"
          v-model="form.tracking_code"
          class="form-control"
          required
          maxlength="100"
        />
      </template>
      <template v-if="open === 'refund'">
        <label class="form-label" :for="`reference-${ret.id}`">Mã giao dịch chuyển khoản</label>
        <input
          :id="`reference-${ret.id}`"
          v-model="form.reference"
          class="form-control"
          required
          maxlength="100"
        />
        <p class="form-text">
          Chuyển {{ formatPrice(ret.refund_amount) }} cho người mua rồi nhập mã giao dịch.
        </p>
      </template>
      <template v-if="needsReason(open) || open === 'approve'">
        <label class="form-label" :for="`reason-${ret.id}`">{{
          needsReason(open) ? 'Lý do' : 'Ghi chú cho người mua (không bắt buộc)'
        }}</label>
        <textarea
          :id="`reason-${ret.id}`"
          v-model="form.reason"
          class="form-control"
          rows="2"
          maxlength="1000"
          :required="needsReason(open)"
        />
      </template>
      <p v-if="open === 'cancel'" class="mb-2">
        Hủy yêu cầu trả hàng này? Bạn sẽ không gửi lại được cho món này.
      </p>
      <p v-if="open === 'receive'" class="mb-2">
        Xác nhận đã nhận lại hàng. Món đồ được cộng lại vào kho ở trạng thái ẩn để bạn kiểm tra
        trước khi đăng lại.
      </p>
      <p v-for="(messages, field) in errors" :key="field" class="text-danger small mb-1">
        {{ messages.join(' ') }}
      </p>
      <button class="btn btn-primary btn-sm mt-2" :disabled="busy">
        {{ busy ? 'Đang xử lý…' : 'Xác nhận: ' + labels[open].toLowerCase() }}
      </button>
    </form>
  </article>
</template>
<style scoped>
.return-card {
  display: grid;
  gap: var(--space-2);
  padding: var(--space-3);
  border: 1px solid var(--border);
  border-radius: var(--radius-md);
  background: var(--surface);
}
.return-card-head {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  gap: var(--space-3);
}
.return-card-photo {
  flex: 0 0 56px;
  width: 56px;
  height: 56px;
}
.return-card-title {
  display: grid;
  /* Room for the product name first; on a phone the status moves to the next line. */
  flex: 1 1 10rem;
  min-width: 0;
  overflow-wrap: anywhere;
}
.return-card-text {
  margin: 0;
  white-space: pre-line;
  overflow-wrap: anywhere;
}
.return-card-evidence {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-2);
}
.return-card-evidence img {
  width: 72px;
  height: 72px;
  object-fit: cover;
  border-radius: var(--radius-sm);
  border: 1px solid var(--border);
}
.return-card-money {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: var(--space-2);
  margin: 0;
  padding: var(--space-2) var(--space-3);
  border-radius: var(--radius-sm);
  background: var(--surface-2);
}
.return-card-money dt {
  font-size: 0.75rem;
  font-weight: 600;
  color: var(--muted);
}
.return-card-money dd {
  margin: 0;
  font-family: var(--font-money);
}
.return-card-refund dd {
  font-weight: 700;
  color: var(--primary);
}
.return-card-facts {
  display: grid;
  gap: 0.25rem;
  margin: 0;
  padding: 0;
  list-style: none;
  font-size: 0.875rem;
}
.return-card-facts li {
  display: flex;
  gap: 0.4rem;
  align-items: baseline;
  overflow-wrap: anywhere;
}
.return-card-actions {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-2);
}
.return-card-form {
  padding-top: var(--space-2);
  border-top: 1px dashed var(--border);
}
@media (max-width: 575px) {
  .return-card-money {
    grid-template-columns: 1fr;
  }
}
</style>
