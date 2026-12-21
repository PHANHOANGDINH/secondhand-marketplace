<!-- Trang giỏ hàng. -->
<script setup>
import IconButton from '../components/ui/IconButton.vue'
import AppIcon from '../components/ui/AppIcon.vue'
import { computed, onMounted, reactive, watch } from 'vue'
import { useCartStore } from '../stores/cart'
import { useFeedback } from '../composables/useFeedback'
import { formatPrice } from '../composables/productPresentation'
import ProductPhoto from '../components/ProductPhoto.vue'
import DomainFeedback from '../components/DomainFeedback.vue'
import PageHeader from '../components/ui/PageHeader.vue'
import EmptyState from '../components/ui/EmptyState.vue'
const cart = useCartStore(),
  quantities = reactive({})
const { busy, error, errors, success, run } = useFeedback()
const disabled = computed(() => busy.value || cart.busy)
const groups = computed(() => {
  const grouped = new Map()
  for (const item of cart.data?.items || []) {
    const id = item.shop?.id ?? 'unavailable'
    if (!grouped.has(id)) grouped.set(id, { id, shop: item.shop, items: [] })
    grouped.get(id).items.push(item)
  }
  return Array.from(grouped.values())
})
const reasons = {
  AUCTION_RESERVED:
    'Sản phẩm đang được giữ cho đấu giá. Bạn có thể mua lại khi quyền mua hết hiệu lực.',
  OFFER_RESERVED:
    'Sản phẩm đang được giữ cho một người mua đang thỏa thuận giá. Bạn có thể mua lại khi hết thời gian giữ.',
  PRODUCT_UNAVAILABLE: 'Sản phẩm hiện không còn khả dụng. Bạn có thể xóa khỏi giỏ.',
  INSUFFICIENT_STOCK: 'Tồn kho hiện tại không đủ. Hãy giảm số lượng hoặc xóa sản phẩm.',
  OWN_SHOP: 'Bạn không thể mua sản phẩm của gian hàng mình.',
}
watch(
  () => cart.data,
  (value) => {
    for (const key of Object.keys(quantities)) delete quantities[key]
    for (const item of value?.items || []) quantities[item.id] = item.quantity
  },
  { immediate: true },
)
const update = (item) =>
  run(() => cart.update(item.id, quantities[item.id]), 'Đã cập nhật số lượng.')
const remove = (item) => run(() => cart.remove(item.id), 'Đã xóa sản phẩm khỏi giỏ.')
const clear = () => run(() => cart.clear(), 'Đã xóa toàn bộ sản phẩm trong giỏ.')
onMounted(() => cart.load())
</script>
<template>
  <section class="buyer-flow">
    <PageHeader title="Giỏ hàng" description="Kiểm tra món đồ và số lượng trước khi đặt hàng."
      ><RouterLink to="/products" class="btn btn-outline-secondary"
        >Tiếp tục xem sản phẩm</RouterLink
      ></PageHeader
    >
    <DomainFeedback
      :loading-layout="cart.data ? undefined : 'cart'"
      :busy="disabled"
      :error="error || cart.error"
      :success="success"
    />
    <div v-for="(messages, key) in errors" :key="key" class="text-danger">
      {{ messages.join(' ') }}
    </div>
    <button class="btn btn-outline-secondary mb-3 btn-icon" :disabled="disabled" @click="cart.load">
      <AppIcon name="refresh" :size="18" />
      Tải lại giỏ hàng
    </button>
    <template v-if="cart.data">
      <EmptyState
        v-if="!cart.data.items.length"
        title="Giỏ hàng đang trống."
        description="Một món đồ phù hợp đang chờ bạn khám phá."
        ><RouterLink to="/products" class="btn btn-primary"
          >Khám phá sản phẩm</RouterLink
        ></EmptyState
      >
      <template v-else>
        <p v-if="cart.data.has_unavailable_items" class="alert alert-warning">
          Một số sản phẩm chưa thể mua. Giỏ hàng vẫn giữ các sản phẩm này để bạn kiểm tra hoặc xóa.
        </p>
        <div class="buyer-two-column motion-enter">
          <div>
            <section
              v-for="group in groups"
              :key="group.id"
              :data-shop="group.id"
              class="card mb-3"
            >
              <h2 class="h5 card-header">
                {{ group.shop?.name || 'Gian hàng không còn khả dụng' }}
              </h2>
              <TransitionGroup name="motion-list">
                <article
                  v-for="item in group.items"
                  :key="item.id"
                  :data-cart-item="item.id"
                  class="card-body border-bottom buyer-cart-item"
                  :class="{ 'is-unavailable': !item.available }"
                >
                  <div class="row g-3 align-items-center">
                    <div class="col-3 col-md-2">
                      <ProductPhoto
                        :src="item.primary_image?.url"
                        :alt="item.product?.name || 'Sản phẩm'"
                        style="height: 100px"
                      />
                    </div>
                    <div class="col-9 col-md-4">
                      <RouterLink
                        v-if="item.product?.is_public"
                        :to="`/products/${item.product.slug}`"
                        >{{ item.product.name }}</RouterLink
                      ><strong v-else>{{
                        item.product?.name || 'Sản phẩm không còn khả dụng'
                      }}</strong>
                      <p class="mb-1">Đơn giá hiện tại: {{ formatPrice(item.unit_price) }}</p>
                      <p v-if="item.agreed_offer" class="mb-1 small text-success" data-agreed-price>
                        Giá đã thỏa thuận (giá niêm yết {{ formatPrice(item.list_price) }}), áp dụng
                        cho tối đa {{ item.agreed_offer.quantity }} sản phẩm.
                      </p>
                      <p v-if="!item.available" class="text-danger mb-1" role="alert">
                        {{ reasons[item.unavailable_reason] || 'Sản phẩm không còn khả dụng.' }}
                      </p>
                    </div>
                    <form class="col-md-3" @submit.prevent="update(item)">
                      <label :for="`quantity-${item.id}`" class="form-label cart-line-caption"
                        >Số lượng (tối đa {{ item.max_quantity }})</label
                      >
                      <div class="d-flex gap-2">
                        <input
                          :id="`quantity-${item.id}`"
                          v-model.number="quantities[item.id]"
                          type="number"
                          name="quantity"
                          min="1"
                          :max="item.max_quantity"
                          step="1"
                          required
                          class="form-control"
                          :disabled="disabled || !item.max_quantity"
                        /><button
                          type="submit"
                          class="btn btn-outline-primary"
                          :disabled="disabled || !item.max_quantity"
                        >
                          Cập nhật
                        </button>
                      </div>
                    </form>
                    <div class="col-md-3">
                      <p class="fw-bold mb-2 cart-line-caption">{{ formatPrice(item.subtotal) }}</p>
                      <IconButton
                        class="btn btn-outline-danger"
                        icon="trash"
                        label="Xóa"
                        :disabled="disabled"
                        @click="remove(item)"
                      />
                    </div>
                  </div>
                </article>
              </TransitionGroup>
            </section>
            <button
              class="btn btn-outline-danger align-self-start btn-icon"
              :disabled="disabled"
              @click="clear"
            >
              <AppIcon name="trash" :size="18" />Xóa toàn bộ giỏ
            </button>
          </div>
          <aside class="buyer-panel buyer-sticky-summary" aria-label="Tóm tắt giỏ hàng">
            <h2>Tóm tắt giỏ hàng</h2>
            <p class="buyer-summary-total" data-cart-total>
              Tổng tạm tính: {{ formatPrice(cart.data.subtotal) }}
            </p>
            <p v-if="cart.data.has_unavailable_items" data-available-total>
              Phần hiện khả dụng: {{ formatPrice(cart.data.available_subtotal) }}
            </p>
            <RouterLink
              v-if="!disabled && !cart.error && !cart.data.has_unavailable_items"
              to="/checkout"
              class="btn btn-primary mt-3 w-100"
              >Đặt hàng</RouterLink
            >
            <p class="buyer-summary-note">
              Tạm tính theo giá hiện tại, gồm cả sản phẩm chưa khả dụng. Giỏ hàng không giữ tồn kho;
              giá và tồn kho sẽ được kiểm tra lại khi đặt hàng.
            </p>
          </aside>
        </div>
      </template>
    </template>
  </section>
</template>
<style scoped>
/* Same line box above both controls, so the quantity row and the delete button line up. */
.cart-line-caption {
  display: block;
  line-height: 1.25rem;
}
</style>
