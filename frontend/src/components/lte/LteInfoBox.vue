<!-- Ô thông tin kiểu AdminLTE: ô biểu tượng màu bên trái, nhãn và số bên phải. -->
<script setup>
import '../../styles/lte.css'
import { RouterLink } from 'vue-router'
import AppIcon from '../ui/AppIcon.vue'
defineProps({
  label: { type: String, required: true },
  value: { type: [String, Number], required: true },
  icon: { type: String, required: true },
  tone: { type: String, default: 'primary' },
  to: { type: [String, Object], default: null },
  valueAttrs: { type: Object, default: () => ({}) },
})
</script>
<template>
  <component :is="to ? RouterLink : 'div'" :to="to || undefined" class="lte-info-box">
    <span class="lte-info-box-icon" :class="`lte-tone-${tone}`"
      ><AppIcon :name="icon" :size="22"
    /></span>
    <span class="lte-info-box-content">
      <span class="lte-info-box-text">{{ label }}</span>
      <strong class="lte-info-box-number" v-bind="valueAttrs">{{ value }}</strong>
      <slot />
    </span>
  </component>
</template>
<style scoped>
.lte-info-box {
  display: flex;
  align-items: center;
  gap: var(--space-3);
  min-width: 0;
  min-height: 4.75rem;
  padding: 0.6rem;
  color: var(--text);
  text-decoration: none;
  background: var(--surface);
  border-radius: var(--radius-md, 0.5rem);
  box-shadow:
    0 0 1px rgb(var(--shadow-rgb) / 22%),
    0 1px 3px rgb(var(--shadow-rgb) / 16%);
}
a.lte-info-box:hover {
  box-shadow:
    0 0 1px rgb(var(--shadow-rgb) / 30%),
    0 3px 8px rgb(var(--shadow-rgb) / 18%);
}
a.lte-info-box:focus-visible {
  outline: none;
  box-shadow: var(--focus-ring);
}
.lte-info-box-icon {
  display: grid;
  flex: none;
  place-items: center;
  width: 3.5rem;
  height: 3.5rem;
  color: var(--lte-on);
  background: var(--lte-solid);
  border-radius: var(--radius-sm, 0.375rem);
}
.lte-info-box-content {
  display: grid;
  min-width: 0;
  line-height: 1.3;
}
.lte-info-box-text {
  overflow: hidden;
  font-size: 0.92rem;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.lte-info-box-number {
  font-family: var(--font-money);
  font-size: 1.15rem;
  font-weight: 700;
}
@media (max-width: 575px) {
  .lte-info-box {
    gap: var(--space-2);
    min-height: 4rem;
    padding: 0.5rem;
  }
  .lte-info-box-icon {
    width: 2.75rem;
    height: 2.75rem;
  }
  .lte-info-box-text {
    font-size: 0.85rem;
    white-space: normal;
  }
}
</style>
