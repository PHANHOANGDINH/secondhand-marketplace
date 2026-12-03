<!-- Chọn voucher khi đặt hàng. -->
<script setup>
import { computed } from 'vue'
import { formatPrice, voucherSummary } from '../composables/productPresentation'

// Vouchers the buyer can tap instead of typing a code. The list comes from the API with the discount each
// would give on this cart (or the reason it cannot be used); checkout still decides.
const props = defineProps({ options: { type: Array, default: () => [] }, disabled: Boolean })
const emit = defineEmits(['pick'])
const best = computed(() => props.options.find((option) => option.usable)?.code || '')
const until = (value) => new Date(value).toLocaleDateString('vi-VN')
</script>
<template>
  <ul v-if="options.length" class="voucher-picker" aria-label="Chọn mã giảm giá">
    <li v-for="option in options" :key="option.id">
      <button
        type="button"
        class="voucher-picker-item"
        :class="{ 'is-best': option.code === best }"
        :disabled="disabled || !option.usable"
        :data-pick-voucher="option.code"
        @click="emit('pick', option.code)"
      >
        <span class="voucher-picker-main"
          >{{ voucherSummary(option) }}
          <span v-if="option.code === best" class="voucher-picker-tag">Giảm nhiều nhất</span>
          <span v-if="option.private" class="voucher-picker-tag is-gift">Quà nhiệm vụ</span>
          <span v-else-if="option.saved" class="voucher-picker-tag is-saved">Đã lưu</span>
        </span>
        <small v-if="option.usable" class="voucher-picker-note"
          >Tiết kiệm {{ formatPrice(option.discount) }} · HSD {{ until(option.ends_at) }}</small
        >
        <small v-else class="voucher-picker-note is-blocked">{{ option.reason }}</small>
      </button>
    </li>
  </ul>
</template>
<style scoped>
.voucher-picker {
  display: grid;
  gap: var(--space-2);
  margin: var(--space-2) 0 0;
  padding: 0;
  list-style: none;
}
.voucher-picker-item {
  display: grid;
  gap: 0.15rem;
  width: 100%;
  padding: var(--space-2) var(--space-3);
  border: 1px dashed var(--primary);
  border-radius: var(--radius-sm);
  background: var(--surface);
  color: var(--text);
  text-align: left;
}
.voucher-picker-item:hover:not(:disabled) {
  background: var(--surface-2);
}
.voucher-picker-item.is-best {
  border-style: solid;
}
.voucher-picker-item:disabled {
  opacity: 0.6;
  cursor: not-allowed;
  border-color: var(--border);
}
.voucher-picker-main {
  font-weight: 600;
}
.voucher-picker-tag {
  margin-left: 0.35rem;
  padding: 0 0.4rem;
  border-radius: var(--radius-pill);
  background: var(--primary);
  color: #fff;
  font-size: 0.7rem;
  font-weight: 700;
}
.voucher-picker-tag.is-gift {
  background: var(--warning, #b7791f);
}
.voucher-picker-tag.is-saved {
  background: var(--muted);
}
.voucher-picker-note {
  color: var(--muted);
}
.voucher-picker-note.is-blocked {
  color: var(--danger, #b42318);
}
</style>
