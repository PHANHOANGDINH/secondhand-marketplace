<!-- Ô số liệu lớn kiểu AdminLTE: số to, nhãn, biểu tượng mờ và liên kết ở chân. -->
<script setup>
import '../../styles/lte.css'
import AppIcon from '../ui/AppIcon.vue'
import AnimatedNumber from '../ui/AnimatedNumber.vue'
defineProps({
  value: { type: [String, Number], required: true },
  // Có hàm định dạng thì value là số thô và số chạy dần tới giá trị (AnimatedNumber).
  format: { type: Function, default: null },
  label: { type: String, required: true },
  icon: { type: String, required: true },
  tone: { type: String, default: 'primary' },
  to: { type: [String, Object], default: null },
  more: { type: String, default: 'Xem chi tiết' },
  valueAttrs: { type: Object, default: () => ({}) },
})
</script>
<template>
  <article class="lte-small-box" :class="`lte-tone-${tone}`">
    <div class="lte-small-box-inner">
      <strong class="lte-small-box-value" v-bind="valueAttrs"
        ><AnimatedNumber v-if="format" :value="value" :format="format" /><template v-else>{{
          value
        }}</template></strong
      >
      <span class="lte-small-box-label">{{ label }}</span>
      <div v-if="$slots.default" class="lte-small-box-extra"><slot /></div>
    </div>
    <AppIcon :name="icon" :size="64" class="lte-small-box-icon" />
    <RouterLink v-if="to" :to="to" class="lte-small-box-footer"
      >{{ more }} <AppIcon name="arrow-right" :size="14"
    /></RouterLink>
  </article>
</template>
<style scoped>
.lte-small-box {
  position: relative;
  display: flex;
  flex-direction: column;
  min-width: 0;
  overflow: hidden;
  color: var(--lte-on);
  background: var(--lte-solid);
  border-radius: var(--radius-md, 0.5rem);
  box-shadow:
    0 0 1px rgb(0 0 0 / 12%),
    0 1px 3px rgb(0 0 0 / 20%);
}
.lte-small-box-inner {
  position: relative;
  z-index: 1;
  display: grid;
  gap: 0.2rem;
  flex: 1;
  padding: var(--space-3) var(--space-4) var(--space-3);
}
.lte-small-box .lte-small-box-value {
  font-family: var(--font-money);
  letter-spacing: normal;
  color: inherit;
  font-size: clamp(1.35rem, 1.1rem + 0.9vw, 2rem);
  font-weight: 700;
  line-height: 1.15;
  overflow-wrap: anywhere;
}
.lte-small-box-label {
  font-size: 0.95rem;
}
.lte-small-box-extra {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.25rem var(--space-2);
  margin-top: 0.15rem;
  font-size: var(--font-size-small);
}
.lte-small-box-icon {
  position: absolute;
  top: 0.9rem;
  right: 0.9rem;
  opacity: 0.22;
  transition: transform 0.2s ease;
}
.lte-small-box:hover .lte-small-box-icon {
  transform: scale(1.08);
}
.lte-small-box-footer {
  position: relative;
  z-index: 1;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: var(--space-1);
  padding: 0.35rem var(--space-2);
  font-size: var(--font-size-small);
  color: inherit;
  text-decoration: none;
  background: rgb(0 0 0 / 12%);
}
.lte-small-box-footer:hover {
  background: rgb(0 0 0 / 20%);
}
.lte-small-box-footer:focus-visible {
  outline: 2px solid currentColor;
  outline-offset: -4px;
}
@media (prefers-reduced-motion: reduce) {
  .lte-small-box-icon {
    transition: none;
  }
}
@media (max-width: 575px) {
  .lte-small-box-icon {
    display: none;
  }
  .lte-small-box .lte-small-box-value {
    font-size: 1.15rem;
  }
  .lte-small-box-inner {
    padding: var(--space-3);
  }
}
</style>
