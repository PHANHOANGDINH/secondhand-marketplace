<!-- Khung trả giá trên trang sản phẩm. -->
<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import AppIcon from '../ui/AppIcon.vue'
import OfferCard from './OfferCard.vue'
import { formatPrice } from '../../composables/productPresentation'
import { useFeedback } from '../../composables/useFeedback'
import { useAuthStore } from '../../stores/auth'
import { makeOffer, productOffer } from '../../api/offer.api'

// "Trả giá" on a product page: the buyer offers a price and negotiates with the seller. Once the seller
// answers, the product is held for that buyer so nobody else buys it during the negotiation.
const props = defineProps({ product: { type: Object, required: true } })
const auth = useAuthStore()
const router = useRouter()
const state = ref(null)
const open = ref(false)
const form = reactive({ price: '', quantity: 1, message: '' })
const { busy, error, errors, run } = useFeedback()
const heldForOthers = computed(() => state.value && state.value.held_for_others > 0)
const soldOutByHolds = computed(
  () => heldForOthers.value && state.value.available < 1 && props.product.stock_quantity > 0,
)

async function load() {
  try {
    state.value = await productOffer(props.product.id)
  } catch {
    // The panel is an extra: the page works without it.
    state.value = null
  }
}
async function start() {
  if (!auth.isAuthenticated) {
    await router.push({ name: 'login', query: { redirect: `/products/${props.product.slug}` } })
    return
  }
  open.value = !open.value
}
async function submit() {
  const ok = await run(async () => {
    const offer = await makeOffer(props.product.id, {
      price: String(Math.round(Number(form.price))),
      quantity: Number(form.quantity),
      ...(form.message.trim() ? { message: form.message.trim() } : {}),
    })
    state.value = { ...state.value, offer }
  })
  if (ok) open.value = false
}
function updated(offer) {
  state.value = { ...state.value, offer: offer.actions.length ? offer : null }
  if (!offer.actions.length) load()
}
onMounted(load)
</script>
<template>
  <section class="offer-panel" data-offer-panel>
    <p v-if="soldOutByHolds" class="offer-held" role="status" data-offer-held>
      <AppIcon name="lock" :size="16" /> Sản phẩm đang được giữ cho một người mua đang thỏa thuận
      giá với người bán. Bạn có thể quay lại sau.
    </p>
    <template v-if="state?.offer">
      <h2 class="h6 mb-2">Thỏa thuận giá của bạn</h2>
      <OfferCard :offer="state.offer" role="buyer" compact @updated="updated" />
    </template>
    <template v-else-if="product.stock_quantity > 0 && !soldOutByHolds">
      <button
        type="button"
        class="btn btn-outline-secondary btn-icon"
        data-offer-start
        :aria-expanded="open"
        @click="start"
      >
        <AppIcon name="tag" :size="18" />Trả giá
      </button>
      <form v-if="open" class="offer-new workspace-panel" @submit.prevent="submit">
        <p class="small text-secondary mb-2">
          Đề nghị một mức giá thấp hơn {{ formatPrice(product.price) }}. Khi người bán trả lời, sản
          phẩm được giữ riêng cho bạn trong lúc hai bên thỏa thuận. Giá đã chốt vẫn dùng được mã
          giảm giá.
        </p>
        <div class="offer-new-row">
          <div>
            <label class="form-label small" for="offer-new-price">Giá bạn muốn trả (₫)</label>
            <input
              id="offer-new-price"
              v-model="form.price"
              type="number"
              min="1"
              step="1"
              required
              class="form-control"
              data-offer-price
            />
          </div>
          <div>
            <label class="form-label small" for="offer-new-quantity">Số lượng</label>
            <input
              id="offer-new-quantity"
              v-model.number="form.quantity"
              type="number"
              min="1"
              :max="Math.min(99, product.stock_quantity)"
              step="1"
              required
              class="form-control"
            />
          </div>
        </div>
        <p v-for="message in errors.price || []" :key="message" class="text-danger small mb-0">
          {{ message }}
        </p>
        <label class="form-label small mt-2" for="offer-new-message">
          Lời nhắn cho người bán (không bắt buộc)
        </label>
        <textarea
          id="offer-new-message"
          v-model="form.message"
          maxlength="500"
          rows="2"
          class="form-control"
        />
        <p v-if="error" class="alert alert-danger py-2 small mt-2 mb-0" role="alert">{{ error }}</p>
        <button type="submit" class="btn btn-primary btn-sm mt-2" :disabled="busy" data-offer-send>
          Gửi đề nghị
        </button>
      </form>
    </template>
  </section>
</template>
<style scoped>
.offer-panel {
  display: grid;
  gap: 0.5rem;
  margin-top: var(--space-3);
}
.offer-panel > .btn {
  justify-self: start;
}
.offer-held {
  display: flex;
  gap: 0.4rem;
  align-items: flex-start;
  margin: 0;
  padding: 0.6rem 0.75rem;
  border-radius: var(--radius-md, 0.5rem);
  background: var(--bs-warning-bg-subtle, #fff4d6);
  color: var(--bs-warning-text-emphasis, #6b4e00);
}
.offer-new-row {
  display: grid;
  grid-template-columns: 1fr 110px;
  gap: var(--space-3);
}
</style>
