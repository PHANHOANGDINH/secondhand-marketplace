<!-- Thẻ một cuộc thương lượng giá. -->
<script setup>
import { computed, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import AppIcon from '../ui/AppIcon.vue'
import StatusBadge from '../ui/StatusBadge.vue'
import ProductPhoto from '../ProductPhoto.vue'
import { formatPrice } from '../../composables/productPresentation'
import { useFeedback } from '../../composables/useFeedback'
import { useCartStore } from '../../stores/cart'
import { offerAction } from '../../api/offer.api'

// One price negotiation as the buyer or the seller sees it, with the steps that side can take now
// (the API lists them in `actions` and checks them again).
const props = defineProps({
  offer: { type: Object, required: true },
  role: { type: String, default: 'buyer' },
  // The product page already shows the product.
  compact: Boolean,
})
const emit = defineEmits(['updated'])
const seller = computed(() => props.role === 'seller')
const { busy, error, errors, run } = useFeedback()
const cart = useCartStore()
const router = useRouter()
const open = ref('')
const form = reactive({ price: '', reason: '' })

// The price waiting for an answer: the buyer's after their turn, the seller's after theirs.
const onTable = computed(() =>
  props.offer.status === 'COUNTERED' ? props.offer.seller_price : props.offer.buyer_price,
)
const labels = computed(() => ({
  accept: `Đồng ý giá ${formatPrice(onTable.value)}`,
  counter: seller.value ? 'Đề nghị giá khác' : 'Trả giá lại',
  decline: 'Từ chối',
  cancel: 'Hủy thỏa thuận',
}))
const danger = (action) => ['decline', 'cancel'].includes(action)
const date = (value) =>
  value ? new Date(value).toLocaleString('vi-VN', { dateStyle: 'short', timeStyle: 'short' }) : ''
const deadline = computed(() => {
  const { status, held, expires_at: at } = props.offer
  if (status === 'ACCEPTED') return `Giá đã chốt dùng được đến ${date(at)}`
  if (status === 'PENDING' && !held) return `Người bán cần trả lời trước ${date(at)}`
  if (['PENDING', 'COUNTERED'].includes(status))
    return `Hàng được giữ cho người mua đến ${date(at)}`
  return ''
})

function choose(action) {
  open.value = open.value === action ? '' : action
  Object.assign(form, { price: '', reason: '' })
}
async function submit() {
  const action = open.value
  const data = { action, expected_status: props.offer.status }
  if (action === 'counter') data.price = String(Math.round(Number(form.price)))
  if (form.reason.trim()) data.reason = form.reason.trim()
  await run(async () => {
    const updated = await offerAction(seller.value, props.offer.id, data)
    open.value = ''
    emit('updated', updated)
  })
}
// The agreed price is applied by the server at checkout: add the agreed quantity and go there.
async function buy() {
  await run(async () => {
    await cart.add(props.offer.product.id, props.offer.quantity)
    const line = cart.data?.items?.find(
      (item) => String(item.product?.id) === String(props.offer.product.id),
    )
    await router.push(line ? { path: '/checkout', query: { items: String(line.id) } } : '/cart')
  })
}
</script>
<template>
  <article class="offer-card workspace-panel" data-offer-card>
    <header class="offer-head">
      <template v-if="!compact && offer.product">
        <ProductPhoto
          class="offer-photo"
          :src="offer.product.image_url"
          :alt="offer.product.name"
        />
        <div class="offer-title">
          <RouterLink :to="`/products/${offer.product.slug}`" class="fw-semibold">{{
            offer.product.name
          }}</RouterLink>
          <span v-if="seller && offer.buyer" class="small text-secondary" data-offer-buyer
            >Người mua: {{ offer.buyer.name }}
            <span v-if="offer.buyer.follows_product" class="offer-chip"
              ><AppIcon name="heart" :size="12" filled />Đang theo dõi sản phẩm</span
            ></span
          >
          <span v-else-if="offer.shop" class="small text-secondary"
            >Gian hàng: {{ offer.shop.name }}</span
          >
        </div>
      </template>
      <StatusBadge :status="offer.status" domain="offer" class="ms-auto" />
    </header>

    <dl class="offer-prices">
      <div>
        <dt>Giá niêm yết</dt>
        <dd>{{ formatPrice(offer.list_price) }}</dd>
      </div>
      <div>
        <dt>Người mua đề nghị</dt>
        <dd>{{ formatPrice(offer.buyer_price) }}</dd>
      </div>
      <div v-if="offer.seller_price">
        <dt>Người bán đề nghị</dt>
        <dd>{{ formatPrice(offer.seller_price) }}</dd>
      </div>
      <div v-if="offer.agreed_price">
        <dt>Giá đã chốt</dt>
        <dd class="text-success fw-bold" data-agreed>{{ formatPrice(offer.agreed_price) }}</dd>
      </div>
      <div>
        <dt>Số lượng</dt>
        <dd>{{ offer.quantity }}</dd>
      </div>
    </dl>
    <p v-if="offer.message" class="small mb-1">Lời nhắn của người mua: “{{ offer.message }}”</p>
    <p v-if="offer.seller_note" class="small mb-1">Người bán: “{{ offer.seller_note }}”</p>
    <p v-if="deadline" class="small text-secondary mb-2" data-deadline>
      <AppIcon name="clock" :size="14" /> {{ deadline }}
    </p>
    <p v-if="offer.status === 'ORDERED' && offer.order_id && !seller" class="small mb-2">
      <RouterLink :to="`/orders/${offer.order_id}`">Xem đơn hàng</RouterLink>
    </p>

    <p v-if="error" class="alert alert-danger py-2 small" role="alert">{{ error }}</p>
    <div class="offer-actions">
      <button
        v-if="!seller && offer.status === 'ACCEPTED' && offer.actions.length"
        type="button"
        class="btn btn-primary btn-sm btn-icon"
        data-buy-agreed
        :disabled="busy || cart.writing"
        @click="buy"
      >
        <AppIcon name="cart" :size="16" />Mua với giá đã chốt
      </button>
      <button
        v-for="action in offer.actions"
        :key="action"
        type="button"
        class="btn btn-sm"
        :class="
          open === action
            ? 'btn-secondary'
            : danger(action)
              ? 'btn-outline-danger'
              : action === 'accept'
                ? 'btn-success'
                : 'btn-outline-primary'
        "
        :data-action="action"
        :disabled="busy"
        @click="choose(action)"
      >
        {{ labels[action] }}
      </button>
    </div>
    <form v-if="open" class="offer-form" @submit.prevent="submit">
      <template v-if="open === 'counter'">
        <label class="form-label small" :for="`offer-price-${offer.id}`">
          {{ seller ? 'Giá bạn muốn bán (₫)' : 'Giá bạn muốn trả (₫)' }}
        </label>
        <input
          :id="`offer-price-${offer.id}`"
          v-model="form.price"
          type="number"
          min="1"
          step="1"
          required
          class="form-control form-control-sm"
          data-counter-price
        />
        <p v-for="message in errors.price || []" :key="message" class="text-danger small mb-0">
          {{ message }}
        </p>
      </template>
      <label class="form-label small mt-2" :for="`offer-reason-${offer.id}`">
        Lời nhắn (không bắt buộc)
      </label>
      <input
        :id="`offer-reason-${offer.id}`"
        v-model="form.reason"
        maxlength="500"
        class="form-control form-control-sm"
      />
      <div class="d-flex gap-2 mt-2">
        <button type="submit" class="btn btn-primary btn-sm" :disabled="busy" data-confirm>
          Xác nhận
        </button>
        <button type="button" class="btn btn-link btn-sm" @click="open = ''">Đóng</button>
      </div>
    </form>
  </article>
</template>
<style scoped>
.offer-card {
  display: grid;
  gap: 0.5rem;
}
.offer-head {
  display: flex;
  align-items: center;
  gap: var(--space-3);
}
.offer-photo {
  width: 56px;
  height: 56px;
  flex: none;
}
.offer-title {
  display: grid;
  gap: 0.15rem;
  min-width: 0;
}
.offer-chip {
  display: inline-flex;
  align-items: center;
  gap: 0.2rem;
  margin-left: 0.35rem;
  padding: 0 0.4rem;
  border-radius: 999px;
  background: var(--bs-danger-bg-subtle, #fde8e8);
  color: var(--bs-danger-text-emphasis, #a12626);
  font-size: 0.75rem;
}
.offer-prices {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
  gap: 0.25rem var(--space-3);
  margin: 0;
}
.offer-prices dt {
  font-size: 0.75rem;
  font-weight: 400;
  color: var(--bs-secondary-color);
}
.offer-prices dd {
  margin: 0;
  font-family: var(--font-money);
}
.offer-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
}
.offer-form {
  max-width: 360px;
}
</style>
