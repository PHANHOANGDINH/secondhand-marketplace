<!-- Biểu mẫu tạo và sửa tin đăng. -->
<script setup>
import { useSellerIdentity } from './useSellerIdentity'
import PageHeader from '../ui/PageHeader.vue'
import StatusBadge from '../ui/StatusBadge.vue'

import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import * as productsApi from '../../api/product.api'
import { getSellerShop } from '../../api/shop.api'
import { categoryOptions } from '../../api/catalogOptions'
import {
  conditions,
  sellerActions,
  actionLabels,
  actionIcons,
  formatPrice,
} from '../../composables/productPresentation'
import IconButton from '../ui/IconButton.vue'
import { useFeedback } from '../../composables/useFeedback'
import DomainField from '../DomainField.vue'
import CategoryPicker from './CategoryPicker.vue'
import DomainFeedback from '../DomainFeedback.vue'
import ProductImagesEditor from '../ProductImagesEditor.vue'
import ProductVideosEditor from '../ProductVideosEditor.vue'
import ProductPhoto from '../ProductPhoto.vue'
import AuctionLockNotice from './AuctionLockNotice.vue'
import PriceSuggestion from './PriceSuggestion.vue'
import { useAssistantNudges } from '../../composables/useAssistantNudges'
const props = defineProps({ embedded: Boolean })
const emit = defineEmits(['busy-change'])
const internalId = ref(null),
  stagedPreviews = ref([]),
  imageBusy = ref(false),
  videoBusy = ref(false),
  videoDirty = ref(false),
  baseline = ref('')
const route = useRoute(),
  router = useRouter(),
  product = ref(null),
  shop = ref(null),
  loaded = ref(false),
  categories = ref([])
const productId = computed(() => (props.embedded ? internalId.value : route.params.id))
const creating = computed(() => !productId.value)
const blank = () => ({
  name: '',
  description: '',
  category_id: '',
  price: '',
  compare_at_price: '',
  stock_quantity: '1',
  condition: 'GOOD',
})
const form = reactive(blank())
// The category name the seller wants, only for an item filed under "Khác" (sent only then).
const suggestion = ref('')
const isOther = computed(
  () => categories.value.find((row) => String(row.value) === String(form.category_id))?.other === true,
)
const snapshot = () => JSON.stringify({ ...form, suggestion: suggestion.value })
// A price the seller paused on: Passi may compare it with similar items (a bubble).
const nudges = useAssistantNudges()
watch(
  () => form.price,
  (price) => {
    // Loading a listing fills in its saved price: only a price the seller types counts.
    const typed = String(price) !== String(product.value?.price ?? '')
    if (editable.value && !auctionLocked.value && typed)
      nudges.priceEntered({
        category_id: form.category_id,
        price,
        name: form.name,
        ...(form.condition ? { condition: form.condition } : {}),
        ...(productId.value ? { exclude_id: productId.value } : {}),
      })
  },
)
const { busy, error, errors, success, run } = useFeedback()
const editable = computed(() =>
  creating.value ? ['PENDING', 'ACTIVE'].includes(shop.value?.status) : product.value?.can_edit,
)
// Videos stay editable during an auction; content, stock and images do not.
const auctionLocked = computed(() => !!product.value?.auction_locked)
const categoryChoices = computed(() => {
  const choices = [...categories.value]
  if (product.value?.category && !choices.some((row) => row.value === product.value.category.id))
    choices.push({
      value: product.value.category.id,
      label: `${product.value.category.name} (không còn khả dụng)`,
    })
  return [{ value: '', label: 'Chọn danh mục' }, ...choices]
})
function fill(value) {
  product.value = value
  Object.assign(form, {
    name: value.name,
    description: value.description,
    category_id: value.category.id,
    price: value.price,
    compare_at_price: value.compare_at_price ?? '',
    stock_quantity: String(value.stock_quantity),
    condition: value.condition,
  })
  suggestion.value = value.category_suggestion ?? ''
  baseline.value = snapshot()
}
const load = () =>
  run(async () => {
    loaded.value = false
    if (creating.value) {
      product.value = null
      Object.assign(form, blank())
      suggestion.value = ''
      shop.value = await getSellerShop()
    } else fill(await productsApi.getSellerProduct(productId.value))
    categories.value = await categoryOptions()
    baseline.value = snapshot()
    loaded.value = true
  })
const save = () =>
  run(async () => {
    const data = { ...form }
    if (isOther.value) data.category_suggestion = suggestion.value.trim()
    // Empty means "no discount": sent as null only to clear one that was set before.
    if (form.compare_at_price === '') {
      if (product.value?.compare_at_price) data.compare_at_price = null
      else delete data.compare_at_price
    }
    if (creating.value) {
      fill(await productsApi.createProduct(data))
      if (props.embedded) internalId.value = product.value.id
      else await router.replace(`/seller/products/${product.value.id}/edit`)
    } else {
      data.expected_updated_at = product.value.updated_at
      fill(await productsApi.updateProduct(product.value.id, data))
    }
  }, 'Đã lưu sản phẩm. Bạn có thể quản lý ảnh bên dưới.')
const action = (target) =>
  run(async () => {
    if (target === 'delete') {
      await productsApi.deleteProduct(product.value.id)
      await router.push('/my-ads')
    } else fill(await productsApi.productAction(product.value.id, target))
  }, 'Đã cập nhật trạng thái.')
const refreshImages = () =>
  run(async () => fill(await productsApi.getSellerProduct(product.value.id)))
watch(
  () => productId.value,
  () => {
    if (!busy.value && !props.embedded) load()
  },
)
onMounted(load)
useSellerIdentity(() =>
  creating.value
    ? shop.value
    : product.value
      ? { ...product.value.shop, status: product.value.shop_status }
      : null,
)
const imageProduct = computed(
  () => product.value || { id: null, images: [], can_edit: editable.value },
)
const hasUnsavedChanges = computed(
  () =>
    loaded.value &&
    (snapshot() !== baseline.value ||
      stagedPreviews.value.length > 0 ||
      videoDirty.value),
)
const reviewImage = computed(
  () =>
    stagedPreviews.value[0]?.url || product.value?.images?.find((image) => image.is_primary)?.url,
)
const reviewCategory = computed(
  () =>
    (categoryChoices.value.find((row) => row.value === form.category_id)?.label ||
      'Chưa chọn danh mục') + (isOther.value && suggestion.value ? ` (đề xuất: ${suggestion.value})` : ''),
)
const combinedBusy = computed(() => busy.value || imageBusy.value || videoBusy.value)
watch(combinedBusy, (value) => emit('busy-change', value), { immediate: true, flush: 'sync' })
defineExpose({ hasUnsavedChanges })
</script>
<template>
  <section class="seller-editor">
    <RouterLink v-if="!embedded" to="/my-ads">← Quản lý tin</RouterLink>
    <PageHeader
      v-if="!embedded"
      :title="creating ? 'Đăng bán sản phẩm' : 'Chi tiết / sửa sản phẩm'"
      eyebrow="Không gian người bán"
      description="Mô tả chính xác và hình ảnh rõ ràng giúp món đồ tìm được chủ mới."
    />
    <DomainFeedback
      :busy="busy"
      :loading-layout="loaded ? undefined : 'form'"
      :error="error"
      :success="success"
    />
    <div v-for="key in ['product', 'images', 'expected_updated_at']" :key="key" class="text-danger">
      <div v-for="message in errors[key] || []" :key="message">{{ message }}</div>
    </div>
    <p v-if="embedded && error && !loaded" class="alert alert-info">
      Nếu chưa có gian hàng, hãy
      <RouterLink to="/seller/shop">tạo hoặc kiểm tra gian hàng của bạn</RouterLink> trước khi đăng
      bán.
    </p>
    <IconButton
      v-if="error || !loaded"
      class="btn btn-outline-secondary mb-3"
      icon="refresh"
      label="Tải lại dữ liệu"
      :disabled="combinedBusy"
      @click="load"
    />
    <template v-if="loaded">
      <p v-if="product" class="seller-status-line">
        Trạng thái: <StatusBadge :status="product.status" domain="product" />
        <RouterLink v-if="embedded" :to="`/seller/products/${product.id}/edit`" class="ms-2"
          >Mở trang sản phẩm</RouterLink
        >
      </p>
      <p v-if="product?.moderation_reason" class="alert alert-info">
        Quản trị viên: {{ product.moderation_reason }}
      </p>
      <p v-if="!editable" class="alert alert-warning">Gian hàng hiện chỉ được xem sản phẩm.</p>
      <AuctionLockNotice v-if="product" :product="product" />
      <p v-if="product?.status === 'ACTIVE' && !auctionLocked" class="alert alert-info">
        Tin đang hiển thị; sửa nội dung, hình ảnh hay tồn kho đều có hiệu lực ngay. Đặt tồn kho bằng
        0 chuyển tin sang trạng thái đã bán.
      </p>
      <div class="listing-layout" :class="{ 'is-new': !product }">
        <div class="listing-main">
          <ProductImagesEditor
            :product="imageProduct"
            :disabled="busy || videoBusy || !editable || auctionLocked"
            :input-id="embedded ? 'quick-product-images' : 'product_images'"
            :heading-level="embedded ? 3 : 2"
            @changed="refreshImages"
            @previews-change="stagedPreviews = $event"
            @busy-change="imageBusy = $event"
          />
          <form
            :id="embedded ? 'quick-product-form' : 'seller-product-form'"
            class="seller-form"
            @submit.prevent="save"
          >
            <fieldset :disabled="combinedBusy || !editable || auctionLocked">
              <section class="workspace-panel">
                <div class="workspace-panel-heading">
                  <span class="workspace-step">02</span
                  ><component :is="embedded ? 'h3' : 'h2'">Thông tin cơ bản</component>
                </div>
                <DomainField
                  v-model="form.name"
                  :id-prefix="embedded ? 'quick-' : ''"
                  name="name"
                  label="Tên sản phẩm"
                  required
                  :maxlength="200"
                  :errors="errors.name"
                />
                <CategoryPicker
                  v-model="form.category_id"
                  :id-prefix="embedded ? 'quick-' : ''"
                  required
                  :options="categoryChoices"
                  :errors="errors.category_id"
                  @suggest="suggestion = $event"
                />
                <DomainField
                  v-if="isOther"
                  v-model="suggestion"
                  :id-prefix="embedded ? 'quick-' : ''"
                  name="category_suggestion"
                  label="Tên danh mục bạn muốn"
                  required
                  :maxlength="80"
                  placeholder="Ví dụ: Đồ cổ, Đồ câu cá…"
                  :errors="errors.category_suggestion"
                />
                <p v-if="isOther" class="form-text mt-n2 mb-3" data-category-other-note>
                  Sản phẩm vẫn được đăng trong mục “Khác”. Quản trị viên sẽ tạo danh mục phù hợp
                  và chuyển sản phẩm sang, bạn sẽ nhận được thông báo.
                </p>
                <DomainField
                  v-model="form.description"
                  :id-prefix="embedded ? 'quick-' : ''"
                  name="description"
                  label="Mô tả tình trạng thực tế"
                  type="textarea"
                  required
                  :maxlength="10000"
                  :errors="errors.description"
                />
                <p class="form-text mb-0">
                  Nêu tình trạng, thời gian sử dụng và phụ kiện đi kèm nếu có.
                </p>
              </section>
              <section class="workspace-panel">
                <div class="workspace-panel-heading">
                  <span class="workspace-step">03</span
                  ><component :is="embedded ? 'h3' : 'h2'">Giá &amp; số lượng</component>
                </div>
                <div class="row">
                  <div class="col-md-6">
                    <DomainField
                      v-model="form.price"
                      :id-prefix="embedded ? 'quick-' : ''"
                      name="price"
                      label="Giá bán (₫)"
                      type="money"
                      required
                      :errors="errors.price"
                    />
                    <p v-if="!errors.price?.length" class="form-text">Tối thiểu 1 ₫. Ví dụ: 1.500.000</p>
                    <PriceSuggestion
                      v-if="editable && !auctionLocked"
                      :category-id="form.category_id"
                      :condition="form.condition"
                      :name="form.name"
                      :product-id="productId || ''"
                      @use="form.price = $event"
                    />
                  </div>
                  <div class="col-md-6">
                    <DomainField
                      v-model="form.compare_at_price"
                      :id-prefix="embedded ? 'quick-' : ''"
                      name="compare_at_price"
                      label="Giá trước khi giảm (₫, không bắt buộc)"
                      type="money"
                      :errors="errors.compare_at_price"
                    />
                    <p class="form-text">Để trống nếu không giảm giá. Phải cao hơn giá bán.</p>
                  </div>
                  <div class="col-md-6">
                    <DomainField
                      v-model="form.stock_quantity"
                      :id-prefix="embedded ? 'quick-' : ''"
                      name="stock_quantity"
                      label="Số lượng tồn"
                      type="number"
                      required
                      :errors="errors.stock_quantity"
                    />
                  </div>
                  <div class="col-12">
                    <DomainField
                      v-model="form.condition"
                      :id-prefix="embedded ? 'quick-' : ''"
                      name="condition"
                      label="Tình trạng"
                      type="select"
                      required
                      :options="conditions"
                      :errors="errors.condition"
                    />
                  </div>
                </div>
              </section>
              <div class="seller-submit-bar">
                <button v-if="editable && !auctionLocked" type="submit" class="btn btn-primary">
                  {{ creating ? 'Tạo bản nháp' : 'Lưu thay đổi' }}</button
                ><span class="text-secondary"
                  >Lưu bản nháp trước khi tải ảnh lên. Đăng bán là bước riêng.</span
                >
              </div>
            </fieldset>
          </form>
          <ProductVideosEditor
            :product="imageProduct"
            :disabled="busy || imageBusy || !editable"
            :input-id="embedded ? 'quick-product-video' : 'product-video'"
            :heading-level="embedded ? 3 : 2"
            @changed="refreshImages"
            @busy-change="videoBusy = $event"
            @dirty-change="videoDirty = $event"
          />
        </div>
        <aside class="listing-review">
          <section class="workspace-panel">
            <div class="workspace-panel-heading">
              <span class="workspace-step">04</span
              ><component :is="embedded ? 'h3' : 'h2'">Xem trước</component>
            </div>
            <ProductPhoto
              :src="reviewImage"
              :alt="form.name || 'Xem trước sản phẩm'"
              class="listing-preview-photo"
            />
            <p v-if="stagedPreviews.length" class="form-text">Ảnh đã chọn chưa được tải lên.</p>
            <p class="listing-preview-title">{{ form.name || 'Tên sản phẩm của bạn' }}</p>
            <p class="money-value listing-preview-price">
              {{ formatPrice(form.price)
              }}<s
                v-if="Number(form.compare_at_price) > Number(form.price)"
                class="listing-preview-compare"
                >{{ formatPrice(form.compare_at_price) }}</s
              >
            </p>
            <p class="text-muted small mb-0">{{ reviewCategory }}</p>
          </section>
          <section class="workspace-panel">
            <div class="workspace-panel-heading">
              <span class="workspace-step">05</span
              ><component :is="embedded ? 'h3' : 'h2'">Lưu &amp; đăng bán</component>
            </div>
            <p v-if="!product" class="text-secondary mb-0">
              Lưu thông tin để tạo bản nháp, tải ảnh rồi bấm Đăng bán: tin hiện ngay.
            </p>
            <template v-else
              ><p class="text-secondary">
                Trạng thái hiện tại: <StatusBadge :status="product.status" domain="product" />
              </p>
              <p v-if="!sellerActions(product).length" class="text-secondary mb-0">
                Hiện không có thao tác chuyển trạng thái khả dụng.
              </p>
              <div class="d-flex flex-wrap gap-2">
                <IconButton
                  v-for="target in sellerActions(product)"
                  :key="target"
                  :data-action="target"
                  :class="[
                    'btn',
                    target === 'submit'
                      ? 'btn-primary'
                      : target === 'delete'
                        ? 'btn-outline-danger'
                        : 'btn-outline-secondary',
                  ]"
                  :icon="actionIcons[target]"
                  :label="actionLabels[target]"
                  show-label
                  :disabled="combinedBusy"
                  @click="action(target)"
                />
              </div>
            </template>
          </section>
        </aside>
      </div>
    </template>
  </section>
</template>
<style scoped>
.listing-layout {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(220px, 0.42fr);
  gap: var(--space-6);
  align-items: start;
}
.listing-main,
.listing-review {
  min-width: 0;
}
/* A new listing starts with its text: a draft must exist before photos can be uploaded. */
.is-new .listing-main {
  display: flex;
  flex-direction: column;
}
.is-new .listing-main .seller-form {
  order: -1;
}
.is-new :deep(.workspace-step),
.is-new .workspace-step {
  display: none;
}
/* Preview and "Đăng bán" stay in view while the long form scrolls. */
.listing-review {
  position: sticky;
  top: var(--space-4);
}
/* The save button rides along at the bottom of the form instead of waiting under the last field. */
.seller-form :deep(.seller-submit-bar) {
  position: sticky;
  bottom: 0;
  z-index: 3;
  margin-inline: calc(-1 * var(--space-2));
  padding: var(--space-3) var(--space-2);
  border-top: 1px solid var(--border);
  background: var(--surface);
  /* Paints over the scroll container's bottom padding so nothing peeks out under the bar. */
  box-shadow: 0 2rem 0 var(--surface);
}
.listing-main :deep(.seller-images) {
  margin-top: 0 !important;
}
.workspace-panel {
  border: 1px solid var(--border);
  border-radius: var(--radius-lg);
  background: var(--surface);
  padding: var(--space-5);
  margin-bottom: var(--space-3);
  box-shadow: var(--shadow-card);
}
.workspace-panel-heading {
  display: flex;
  align-items: center;
  gap: var(--space-3);
  margin-bottom: var(--space-4);
}
.workspace-panel-heading :is(h2, h3) {
  font-size: var(--font-size-section);
  font-weight: 650;
  margin: 0;
}
.workspace-step {
  color: var(--primary);
  font-weight: 700;
  font-size: var(--font-size-small);
}
.listing-preview-photo {
  aspect-ratio: 1;
  width: 100%;
}
.listing-preview-title {
  font-weight: 650;
  margin: var(--space-4) 0 var(--space-2);
  overflow-wrap: anywhere;
}
.listing-preview-compare {
  margin-left: 0.5rem;
  font-size: 0.85em;
  font-weight: 500;
  color: var(--muted);
}
.listing-preview-price {
  font-size: 1.25rem;
  color: var(--primary);
  font-weight: 700;
}
@media (max-width: 991px) {
  .listing-layout {
    grid-template-columns: minmax(0, 1fr);
  }
  .listing-review {
    position: static;
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: var(--space-4);
  }
  .listing-preview-photo {
    max-height: 180px;
  }
}
@media (max-width: 575px) {
  .listing-review {
    grid-template-columns: minmax(0, 1fr);
  }
  .workspace-panel {
    padding: var(--space-4);
  }
}
</style>
