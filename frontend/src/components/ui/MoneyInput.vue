<!-- Ô nhập số tiền. -->
<script setup>
import { ref, useAttrs, watch } from 'vue'
import { formatMoneyInput, parseMoneyInput } from '../../utils/moneyInput'
import AppIcon from './AppIcon.vue'
// A text input for amounts in đồng: shows "1.500.000" while the model holds "1500000". The arrows beside it
// and the ↑/↓ keys add or take away `step` (1.000 ₫ by default), never below zero. Attributes such as id,
// class and disabled go to the input itself.
defineOptions({ inheritAttrs: false })
const props = defineProps({
  modelValue: { type: [String, Number], default: '' },
  step: { type: Number, default: 1000 },
})
const emit = defineEmits(['update:modelValue'])
const attrs = useAttrs()
const element = ref(null)
const shown = ref(formatMoneyInput(props.modelValue))
let last = String(props.modelValue ?? '')
watch(
  () => props.modelValue,
  (value) => {
    // Only a change from outside (load, reset, quick-bid chips) rewrites what is shown.
    if (String(value ?? '') === last) return
    last = String(value ?? '')
    shown.value = formatMoneyInput(value)
  },
)
function onInput(event) {
  const input = event.target
  const caret = input.selectionStart ?? input.value.length
  // Digits (and the comma) left of the caret: the caret goes back after the same ones once regrouped.
  const before = input.value.slice(0, caret).replace(/[^\d,]/g, '').length
  const { value, text } = parseMoneyInput(input.value)
  shown.value = text
  input.value = text
  let position = 0
  for (let seen = 0; position < text.length && seen < before; position++)
    if (/[\d,]/.test(text[position])) seen++
  input.setSelectionRange?.(position, position)
  last = value
  emit('update:modelValue', value)
}
// Whole đồng are counted with BigInt so large amounts stay exact; a fraction the person typed is kept.
function stepBy(direction) {
  if (attrs.disabled || attrs.readonly) return
  const [whole = '', fraction = ''] = String(last).split('.')
  const size = BigInt(Math.max(1, Math.round(props.step)))
  let next = (whole ? BigInt(whole) : 0n) + (direction > 0 ? size : -size)
  if (next < 0n) next = 0n
  const value = fraction && next > 0n ? `${next}.${fraction}` : String(next)
  last = value
  shown.value = formatMoneyInput(value)
  emit('update:modelValue', value)
}
function onKeydown(event) {
  if (event.key !== 'ArrowUp' && event.key !== 'ArrowDown') return
  event.preventDefault()
  stepBy(event.key === 'ArrowUp' ? 1 : -1)
}
const stepLabel = () => formatMoneyInput(String(props.step))
defineExpose({ focus: () => element.value?.focus() })
</script>
<template>
  <span class="money-input">
    <input
      ref="element"
      v-bind="attrs"
      :value="shown"
      type="text"
      inputmode="decimal"
      autocomplete="off"
      @input="onInput"
      @keydown="onKeydown"
    />
    <!-- Mouse shortcut only; the keyboard has ↑/↓ in the field, so the buttons stay out of the tab order. -->
    <span class="money-input-steps">
      <button
        type="button"
        tabindex="-1"
        :disabled="!!attrs.disabled"
        :aria-label="`Tăng ${stepLabel()}`"
        data-money-up
        @click="stepBy(1)"
      >
        <AppIcon name="chevronUp" :size="14" />
      </button>
      <button
        type="button"
        tabindex="-1"
        :disabled="!!attrs.disabled"
        :aria-label="`Giảm ${stepLabel()}`"
        data-money-down
        @click="stepBy(-1)"
      >
        <AppIcon name="chevronDown" :size="14" />
      </button>
    </span>
  </span>
</template>
<style scoped>
.money-input {
  position: relative;
  display: block;
}
.money-input > input {
  padding-right: 2.5rem;
}
.money-input-steps {
  position: absolute;
  top: 4px;
  right: 4px;
  bottom: 4px;
  display: grid;
  grid-template-rows: 1fr 1fr;
  width: 1.9rem;
  overflow: hidden;
  border-radius: 8px;
}
.money-input-steps button {
  display: grid;
  place-items: center;
  padding: 0;
  border: 0;
  background: transparent;
  color: var(--muted);
}
.money-input-steps button:hover:not(:disabled) {
  background: var(--surface-2);
  color: var(--text);
}
.money-input-steps button:disabled {
  opacity: 0.4;
}
</style>
