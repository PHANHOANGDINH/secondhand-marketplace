<!-- Người bán: mua dịch vụ cho một tin (chọn tin, chọn gói, thanh toán). -->
<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { getSellerProduct, listSellerProducts } from '../../api/product.api'
import { domainError } from '../../api/domain.api'
import { formatPrice } from '../../composables/productPresentation'
import { benefitLines, packageLength, payLabel, serviceTypeIcons } from '../../composables/servicePresentation'
import AppIcon from '../ui/AppIcon.vue'
import ProductPhoto from '../ProductPhoto.vue'

const props = defineProps({
  packages: { type: Array, required: true },
  // The listing chosen beforehand ("Đẩy tin" in the listing manager, Passi's invitation).
  productId: { type: String, default: '' },
  busy: Boolean,
  disabled: Boolean,
})
const emit = defineEmits(['buy'])
const listings = ref([]),
  listing = ref(props.productId),
  packageId = ref(''),
  search = ref(''),
  loading = ref(false),
  error = ref('')
const chosen = computed(() => props.packages.find((row) => row.id === packageId.value))
const chosenListing = computed(() => listings.value.find((row) => row.id === listing.value))
let sequence = 0
async function load() {
  const current = ++sequence
  loading.value = true
  error.value = ''
  try {
    const rows = (
      await listSellerProducts({ status: 'ACTIVE', search: search.value.trim() || undefined, per_page: 20 })
    ).data
    // Keep the chosen listing in sight, even when it is not among the first ones.
    if (listing.value && !rows.some((row) => row.id === listing.value)) {
      const kept = chosenListing.value || (await getSellerProduct(listing.value).catch(() => null))
      if (kept?.status === 'ACTIVE') rows.unshift(kept)
      else listing.value = ''
    }
    if (current === sequence) listings.value = rows
  } catch (failure) {
    if (current === sequence) error.value = domainError(failure)
  } finally {
    if (current === sequence) loading.value = false
  }
}
watch(
  () => props.productId,
  (id) => {
    if (id) {
      listing.value = id
      load()
    }
  },
)
onMounted(load)
const pay = () => {
  if (chosen.value && chosenListing.value)
    emit('buy', { item: chosen.value, listing: chosenListing.value })
}
</script>
<template>
  <form class="workspace-panel service-picker" data-service-picker @submit.prevent="pay">
    <fieldset :disabled="disabled">
      <legend>1. Chọn tin</legend>
      <div class="service-search">
        <label class="visually-hidden" for="service-search">Tìm tin đăng của bạn</label>
        <input
          id="service-search"
          v-model="search"
          type="search"
          class="form-control"
          maxlength="100"
          placeholder="Tìm tin đăng của bạn…"
          @keydown.enter.prevent="load"
        />
        <button type="button" class="btn btn-outline-secondary" :disabled="loading" @click="load">
          Tìm
        </button>
      </div>
      <p v-if="error" role="alert" class="text-danger mb-0">{{ error }}</p>
      <p v-else-if="!loading && !listings.length" class="mb-0" data-no-listing>
        Không có tin nào đang hiển thị.
        <RouterLink to="/seller/products/create">Đăng tin</RouterLink>
      </p>
      <div class="service-listings">
        <label
          v-for="row in listings"
          :key="row.id"
          class="service-choice"
          :class="{ 'is-chosen': listing === row.id }"
          :data-listing="row.id"
        >
          <input v-model="listing" type="radio" name="service-listing" :value="row.id" />
          <ProductPhoto :src="row.primary_image?.url" alt="" class="service-photo" />
          <span class="service-choice-text"
            ><strong>{{ row.name }}</strong
            ><small>{{ formatPrice(row.price) }}</small></span
          >
        </label>
      </div>
    </fieldset>
    <fieldset :disabled="disabled">
      <legend>2. Chọn gói</legend>
      <p v-if="!packages.length" class="mb-0">Hiện chưa có gói nào đang bán.</p>
      <div class="service-packages">
        <label
          v-for="row in packages"
          :key="row.id"
          class="service-choice service-package"
          :class="{ 'is-chosen': packageId === row.id }"
          :data-package="row.code"
        >
          <input v-model="packageId" type="radio" name="service-package" :value="row.id" />
          <span class="service-choice-text">
            <strong><AppIcon :name="serviceTypeIcons[row.type]" :size="16" /> {{ row.name }}</strong>
            <span class="service-price"
              >{{ formatPrice(row.price) }} <small>/ {{ packageLength(row) }}</small></span
            >
            <span v-for="line in benefitLines(row.benefits)" :key="line" class="service-benefit"
              ><AppIcon name="check" :size="14" />{{ line }}</span
            >
          </span>
        </label>
      </div>
    </fieldset>
    <div class="service-pay">
      <p class="mb-0" aria-live="polite">
        <template v-if="chosen && chosenListing"
          >{{ chosen.name }} cho tin <strong>{{ chosenListing.name }}</strong></template
        >
        <template v-else>Chọn một tin và một gói để tiếp tục.</template>
      </p>
      <button
        type="submit"
        class="btn btn-primary"
        :disabled="disabled || busy || !chosen || !chosenListing"
        data-pay
      >
        {{ busy ? 'Đang mở ZaloPay…' : chosen ? `${payLabel(chosen)} qua ZaloPay` : 'Thanh toán' }}
      </button>
    </div>
  </form>
</template>
<style scoped>
.service-picker {
  display: grid;
  gap: var(--space-6);
}
.service-picker fieldset {
  display: grid;
  gap: var(--space-3);
  min-width: 0;
}
.service-picker legend {
  margin-bottom: var(--space-3);
  font-size: 1.05rem;
  font-weight: 650;
}
.service-search {
  display: flex;
  gap: var(--space-2);
  max-width: 28rem;
}
.service-listings {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 17rem), 1fr));
  /* Rows as tall as their text: in a box of limited height the grid would squeeze them. */
  grid-auto-rows: max-content;
  align-content: start;
  gap: var(--space-2);
  max-height: 21rem;
  overflow-y: auto;
}
.service-packages {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 16rem), 1fr));
  gap: var(--space-3);
}
.service-choice {
  display: flex;
  align-items: center;
  gap: var(--space-3);
  min-width: 0;
  min-height: var(--control-height);
  padding: var(--space-3);
  border: 1px solid var(--border);
  border-radius: var(--radius-md);
  background: var(--surface);
  cursor: pointer;
  transition: border-color var(--transition-fast);
}
.service-choice:hover,
.service-choice.is-chosen {
  border-color: var(--primary);
}
.service-choice.is-chosen {
  background: var(--primary-soft);
}
.service-choice:focus-within {
  outline: var(--focus-ring);
  outline-offset: 2px;
}
.service-choice input {
  flex: none;
  accent-color: var(--primary);
}
.service-package {
  align-items: flex-start;
}
.service-package input {
  margin-top: 0.3rem;
}
.service-choice-text {
  display: grid;
  gap: var(--space-1);
  min-width: 0;
  overflow-wrap: anywhere;
}
.service-photo {
  flex: none;
  width: 48px;
  height: 48px;
  border-radius: var(--radius-sm);
  object-fit: cover;
}
.service-price {
  font-weight: 700;
}
.service-price small {
  font-weight: 400;
}
.service-benefit {
  display: flex;
  align-items: flex-start;
  gap: var(--space-1);
  font-size: var(--font-size-small);
}
.service-benefit :deep(svg) {
  flex: none;
  margin-top: 0.15rem;
}
.service-pay {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: var(--space-3);
  padding-top: var(--space-4);
  border-top: 1px solid var(--border);
}
</style>
