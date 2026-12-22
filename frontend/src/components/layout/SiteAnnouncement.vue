<!-- Dòng thông báo toàn trang do quản trị viên đặt; người xem đóng được trong phiên này. -->
<script setup>
import { computed, ref } from 'vue'
import { linkProps, useSiteContent } from '../../composables/useSiteContent'
import AppIcon from '../ui/AppIcon.vue'
const site = useSiteContent()
const key = 'announcement:closed'
const closed = ref(sessionStorage.getItem(key))
// An edited message is shown again to people who closed the one before.
const mark = (row) => `${row.id}:${row.message}`
const row = computed(() => {
  const current = site.value.announcement
  return current && mark(current) !== closed.value ? current : null
})
function close() {
  closed.value = mark(row.value)
  sessionStorage.setItem(key, closed.value)
}
</script>
<template>
  <aside v-if="row" class="site-announcement" aria-label="Thông báo của sàn" data-announcement>
    <p>
      {{ row.message }}
      <component :is="linkProps(row.link).to ? 'RouterLink' : 'a'" v-if="row.link" v-bind="linkProps(row.link)">Xem chi tiết</component>
    </p>
    <button type="button" aria-label="Đóng thông báo" @click="close"><AppIcon name="close" :size="18" /></button>
  </aside>
</template>
<style scoped>
.site-announcement {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: var(--space-3);
  padding: var(--space-1) var(--space-3);
  background: var(--field);
  color: var(--on-field);
  font-size: var(--font-size-small);
}
.site-announcement p {
  margin: 0;
  line-height: 1.5;
}
.site-announcement a {
  color: inherit;
  font-weight: 700;
  text-decoration: underline;
}
.site-announcement button {
  display: grid;
  flex: none;
  place-items: center;
  width: var(--control-height);
  height: var(--control-height);
  border: 0;
  background: none;
  color: inherit;
}
.site-announcement :is(a, button):focus-visible {
  outline: 2px solid var(--on-field);
  outline-offset: -4px;
}
</style>
