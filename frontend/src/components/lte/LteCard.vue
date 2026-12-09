<!-- Card kiểu AdminLTE: viền màu trên đầu, tiêu đề, công cụ và nút thu gọn. -->
<script setup>
import '../../styles/lte.css'
import { ref, useId } from 'vue'
import AppIcon from '../ui/AppIcon.vue'
const props = defineProps({
  title: { type: String, required: true },
  subtitle: { type: String, default: '' },
  tone: { type: String, default: 'primary' },
  collapsible: { type: Boolean, default: true },
  flush: { type: Boolean, default: false },
})
const open = ref(true),
  uid = useId()
</script>
<template>
  <section class="lte-card" :class="`lte-tone-${props.tone}`" :aria-labelledby="`${uid}-title`">
    <header class="lte-card-header">
      <div class="lte-card-heading">
        <h2 :id="`${uid}-title`" class="lte-card-title">{{ title }}</h2>
        <p v-if="subtitle" class="lte-card-subtitle">{{ subtitle }}</p>
      </div>
      <div class="lte-card-tools">
        <slot name="tools" />
        <button
          v-if="collapsible"
          type="button"
          class="lte-btn-tool"
          :aria-expanded="open"
          :aria-controls="`${uid}-body`"
          :aria-label="open ? `Thu gọn: ${title}` : `Mở: ${title}`"
          @click="open = !open"
        >
          <AppIcon :name="open ? 'minus' : 'plus'" :size="16" />
        </button>
      </div>
    </header>
    <div v-show="open" :id="`${uid}-body`">
      <div class="lte-card-body" :class="{ 'is-flush': flush }"><slot /></div>
      <footer v-if="$slots.footer" class="lte-card-footer"><slot name="footer" /></footer>
    </div>
  </section>
</template>
<style scoped>
.lte-card {
  min-width: 0;
  background: var(--surface);
  border-top: 3px solid var(--lte-solid);
  border-radius: var(--radius-md, 0.5rem);
  box-shadow:
    0 0 1px rgb(var(--shadow-rgb) / 22%),
    0 1px 3px rgb(var(--shadow-rgb) / 16%);
}
.lte-tone-muted {
  border-top-color: var(--border);
}
.lte-card-header {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: var(--space-2) var(--space-3);
  padding: 0.75rem var(--space-4);
  border-bottom: 1px solid var(--border);
}
.lte-card-heading {
  flex: 1 1 0;
  min-width: min(12rem, 100%);
}
.lte-card-title {
  margin: 0;
  font-size: 1.08rem;
  font-weight: 600;
}
.lte-card-subtitle {
  margin: 0.15rem 0 0;
  font-size: var(--font-size-small);
  color: var(--muted);
}
.lte-card-tools {
  display: flex;
  flex: none;
  align-items: center;
  gap: var(--space-1);
  margin-left: auto;
}
.lte-btn-tool {
  display: grid;
  place-items: center;
  width: 2rem;
  height: 2rem;
  padding: 0;
  color: var(--muted);
  background: none;
  border: 0;
  border-radius: var(--radius-sm, 0.375rem);
}
.lte-btn-tool:hover {
  color: var(--text);
  background: var(--surface-2);
}
.lte-btn-tool:focus-visible {
  outline: none;
  box-shadow: var(--focus-ring);
}
.lte-card-body {
  padding: var(--space-4);
}
.lte-card-body.is-flush {
  padding: 0;
}
.lte-card-footer {
  padding: 0.7rem var(--space-4);
  background: var(--surface-2);
  border-top: 1px solid var(--border);
  border-radius: 0 0 var(--radius-md, 0.5rem) var(--radius-md, 0.5rem);
}
@media (max-width: 575px) {
  .lte-card-header,
  .lte-card-body,
  .lte-card-footer {
    padding-inline: var(--space-3);
  }
  .lte-card-body.is-flush {
    padding: 0;
  }
}
</style>
