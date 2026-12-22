<!-- Quản trị: quản lý nội dung (gói dịch vụ, trang thông tin, slide trang chủ, thông báo, câu hỏi, câu chữ Passi). -->
<script setup>
import { computed } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import PageHeader from '../components/ui/PageHeader.vue'
import PackagesPanel from '../components/admin/content/PackagesPanel.vue'
import PagesPanel from '../components/admin/content/PagesPanel.vue'
import SlidesPanel from '../components/admin/content/SlidesPanel.vue'
import AnnouncementsPanel from '../components/admin/content/AnnouncementsPanel.vue'
import FaqsPanel from '../components/admin/content/FaqsPanel.vue'
import PassiPanel from '../components/admin/content/PassiPanel.vue'
// One tab at a time, kept in the address (?tab=pages) so a link or a reload opens the same one.
const tabs = [
  ['packages', 'Gói dịch vụ', PackagesPanel],
  ['pages', 'Trang thông tin', PagesPanel],
  ['banners', 'Banner trang chủ', SlidesPanel],
  ['announcements', 'Thông báo', AnnouncementsPanel],
  ['faqs', 'Câu hỏi thường gặp', FaqsPanel],
  ['passi', 'Câu chữ của Passi', PassiPanel],
]
const route = useRoute(),
  router = useRouter()
const current = computed(() => tabs.find(([key]) => key === route.query.tab) || tabs[0])
const pick = (key) => router.replace({ query: { ...route.query, tab: key === 'packages' ? undefined : key } })
function keys(event, index) {
  const step = { ArrowRight: 1, ArrowLeft: -1 }[event.key]
  if (!step) return
  const next = (index + step + tabs.length) % tabs.length
  pick(tabs[next][0])
  event.currentTarget.parentElement.children[next].focus()
}
</script>
<template>
  <section>
    <PageHeader
      title="Quản lý nội dung"
      eyebrow="Quản trị"
      description="Mọi thay đổi hiển thị ngay cho người dùng và được ghi vào nhật ký thao tác."
    />
    <div class="content-tabs" role="tablist" aria-label="Mục nội dung">
      <button
        v-for="([key, label], index) in tabs"
        :id="`content-tab-${key}`"
        :key="key"
        type="button"
        role="tab"
        class="content-tab"
        :aria-selected="current[0] === key"
        :aria-controls="`content-panel-${key}`"
        :tabindex="current[0] === key ? 0 : -1"
        :data-tab="key"
        @click="pick(key)"
        @keydown="keys($event, index)"
      >
        {{ label }}
      </button>
    </div>
    <div
      :id="`content-panel-${current[0]}`"
      role="tabpanel"
      :aria-labelledby="`content-tab-${current[0]}`"
      class="content-panel"
    >
      <component :is="current[2]" :key="current[0]" />
    </div>
  </section>
</template>
<style scoped>
.content-tabs {
  display: flex;
  gap: var(--space-1);
  overflow-x: auto;
  margin-bottom: var(--space-4);
  border-bottom: 1px solid var(--border);
  scrollbar-width: none;
}
.content-tab {
  flex: none;
  min-height: var(--control-height);
  padding: 0 var(--space-4);
  border: 0;
  border-bottom: 3px solid transparent;
  background: none;
  color: var(--muted);
  font-weight: 600;
  white-space: nowrap;
}
.content-tab[aria-selected='true'] {
  border-bottom-color: var(--primary);
  color: var(--text);
}
.content-tab:focus-visible {
  outline: var(--focus-ring);
  outline-offset: -3px;
}
</style>
