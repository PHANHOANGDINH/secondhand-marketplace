<!-- Đầu trang kiểu AdminLTE: tiêu đề bên trái, đường dẫn bên phải. -->
<script setup>
import '../../styles/lte.css'
defineProps({
  title: { type: String, required: true },
  crumbs: { type: Array, default: () => [] },
})
</script>
<template>
  <header class="lte-content-header">
    <div class="lte-content-title">
      <h1>{{ title }}</h1>
      <div v-if="$slots.meta" class="lte-content-meta"><slot name="meta" /></div>
    </div>
    <div class="lte-content-side">
      <nav v-if="crumbs.length" aria-label="Vị trí trang">
        <ol class="lte-breadcrumb">
          <li
            v-for="(crumb, index) in crumbs"
            :key="crumb"
            :aria-current="index === crumbs.length - 1 ? 'page' : undefined"
          >
            {{ crumb }}
          </li>
        </ol>
      </nav>
      <div v-if="$slots.default" class="lte-content-actions"><slot /></div>
    </div>
  </header>
</template>
<style scoped>
.lte-content-header {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  justify-content: space-between;
  gap: var(--space-2) var(--space-4);
}
.lte-content-title {
  min-width: 0;
}
h1 {
  margin: 0;
  font-size: clamp(1.45rem, 1.2rem + 1vw, 1.9rem);
}
.lte-content-meta {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--space-2);
  margin-top: var(--space-1);
  color: var(--muted);
}
.lte-breadcrumb {
  display: flex;
  flex-wrap: wrap;
  margin: 0.4rem 0 0;
  padding: 0;
  font-size: var(--font-size-small);
  color: var(--muted);
  list-style: none;
}
.lte-breadcrumb li + li::before {
  padding-inline: 0.5rem;
  content: '/';
  opacity: 0.6;
}
.lte-breadcrumb [aria-current] {
  color: var(--text);
}
.lte-content-side {
  display: grid;
  justify-items: end;
  gap: var(--space-2);
}
@media (max-width: 575px) {
  .lte-content-side {
    justify-items: start;
  }
}
</style>
