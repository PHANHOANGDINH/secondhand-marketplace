<!-- Dải voucher của gian hàng. -->
<script setup>
import { computed, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { saveVoucher, shopVouchers } from '../api/voucher.api'
import { useAuthStore } from '../stores/auth'
import { voucherSummary } from '../composables/productPresentation'
import { domainError } from '../api/domain.api'
import AppIcon from './ui/AppIcon.vue'

// The shop's running vouchers. "Lưu" puts one in the buyer's wallet so checkout can offer it without a code.
const props = defineProps({ slug: { type: String, required: true } })
const auth = useAuthStore()
const route = useRoute()
const rows = ref([])
const saving = ref('')
const message = ref('')
const login = computed(() => ({ path: '/login', query: { redirect: route?.fullPath || '/' } }))
const day = (value) => new Date(value).toLocaleDateString('vi-VN')
async function load() {
  try {
    rows.value = await shopVouchers(props.slug)
  } catch {
    rows.value = []
  }
}
async function save(row) {
  saving.value = row.id
  message.value = ''
  try {
    await saveVoucher(row.id)
    row.saved = true
  } catch (failure) {
    message.value =
      failure.response?.status === 409
        ? 'Không lưu được voucher này (voucher của chính gian hàng bạn, đã hết lượt hoặc đã hết hạn).'
        : domainError(failure)
  } finally {
    saving.value = ''
  }
}
watch(() => [props.slug, auth.user?.id], load, { immediate: true })
</script>
<template>
  <section v-if="rows.length" class="shop-vouchers" aria-label="Voucher của gian hàng">
    <h2 class="h6 m-0"><AppIcon name="ticket" :size="16" /> Voucher của gian hàng</h2>
    <ul>
      <li v-for="row in rows" :key="row.id" class="shop-voucher" :data-shop-voucher-id="row.id">
        <div>
          <strong>{{ voucherSummary(row) }}</strong>
          <small class="d-block text-secondary">HSD {{ day(row.ends_at) }}</small>
        </div>
        <span v-if="row.saved" class="shop-voucher-saved"
          ><AppIcon name="check" :size="14" />Đã lưu</span
        >
        <RouterLink v-else-if="!auth.user" class="btn btn-sm btn-outline-primary" :to="login"
          >Lưu</RouterLink
        >
        <button
          v-else
          type="button"
          class="btn btn-sm btn-primary"
          :disabled="saving === row.id"
          data-save-voucher
          @click="save(row)"
        >
          Lưu
        </button>
      </li>
    </ul>
    <p v-if="message" class="text-danger small mb-0" role="alert">{{ message }}</p>
  </section>
</template>
<style scoped>
.shop-vouchers {
  display: grid;
  gap: var(--space-2);
  margin-bottom: var(--space-4);
}
.shop-vouchers ul {
  display: flex;
  gap: var(--space-2);
  margin: 0;
  padding: 0 0 var(--space-1);
  overflow-x: auto;
  list-style: none;
}
.shop-voucher {
  display: flex;
  flex: 0 0 auto;
  align-items: center;
  gap: var(--space-3);
  min-width: 240px;
  padding: var(--space-2) var(--space-3);
  border: 1px dashed var(--primary);
  border-radius: var(--radius-sm);
  background: var(--surface);
}
.shop-voucher > div {
  flex: 1;
}
.shop-voucher-saved {
  display: inline-flex;
  align-items: center;
  gap: 0.25rem;
  color: var(--primary);
  font-size: 0.85rem;
  font-weight: 600;
}
</style>
