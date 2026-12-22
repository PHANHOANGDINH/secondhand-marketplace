<!-- Các trang thông tin: trợ giúp, an toàn, liên hệ, giới thiệu, điều khoản, bảo mật. -->
<script setup>
import { nextTick, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { getFaqs, getPage } from '../api/content.api'
import PageHeader from '../components/ui/PageHeader.vue'
import AppIcon from '../components/ui/AppIcon.vue'
import SkeletonState from '../components/ui/SkeletonState.vue'
// Information pages linked from the footer. Their text is written by administrators (/admin/content) and cleaned by
// the server when it is saved; this page only shows it. The help page also lists the questions and answers.
const props = defineProps({ page: { type: String, required: true } })
const menu = [
  ['Hỗ trợ', [['/help', 'Trợ giúp', 'search'], ['/safety', 'An toàn mua bán', 'shield'], ['/contact', 'Liên hệ', 'message']]],
  ['Về chúng tôi', [['/about', 'Giới thiệu', 'home'], ['/terms', 'Quy chế hoạt động', 'book'], ['/privacy', 'Chính sách bảo mật', 'lock']]],
]
const router = useRouter()
// A link to a page of the site opens in the app, without reloading it.
function follow(event) {
  const link = event.target.closest?.('a[href^="/"]')
  if (!link || link.target || event.ctrlKey || event.metaKey || event.shiftKey || event.button) return
  event.preventDefault()
  router.push(link.getAttribute('href'))
}
const slugs = menu.flatMap(([, links]) => links.map(([path]) => path.slice(1)))
const content = ref(null),
  faqs = ref([]),
  state = ref('loading')
let asked = 0
async function load() {
  const ask = ++asked
  const slug = slugs.includes(props.page) ? props.page : 'help'
  state.value = 'loading'
  try {
    const [page, questions] = await Promise.all([getPage(slug), slug === 'help' ? getFaqs().catch(() => []) : []])
    if (ask !== asked) return
    content.value = page
    faqs.value = Array.isArray(questions) ? questions : []
    state.value = 'ready'
  } catch (failure) {
    if (ask === asked) state.value = failure.response?.status === 404 ? 'missing' : 'error'
  }
  revealCurrent()
}
// On phones the menu is one scrolling row: the current page is brought into it, without moving the page.
const menuRow = ref(null)
async function revealCurrent() {
  await nextTick()
  const row = menuRow.value
  const current = row?.querySelector('[aria-current="page"]')
  if (!current || row.scrollWidth <= row.clientWidth) return
  const offset = current.getBoundingClientRect().left - row.getBoundingClientRect().left
  row.scrollLeft += offset - (row.clientWidth - current.offsetWidth) / 2
}
onMounted(load)
watch(() => props.page, load)
</script>
<template>
  <div class="static-layout">
    <nav ref="menuRow" class="static-menu" aria-label="Trang thông tin">
      <div v-for="[group, links] in menu" :key="group" class="static-menu-group">
        <p>{{ group }}</p>
        <RouterLink v-for="[path, label, icon] in links" :key="path" :to="path"
          ><AppIcon :name="icon" :size="18" />{{ label }}</RouterLink
        >
      </div>
    </nav>
    <section class="buyer-flow static-page" :aria-busy="state === 'loading'">
      <SkeletonState v-if="state === 'loading'" layout="detail" label="Đang tải trang…" />
      <template v-else-if="state === 'ready'">
        <PageHeader :title="content.title" />
        <!-- Cleaned by the server when an administrator saved it (ContentHtml): only plain formatting and safe links. -->
        <!-- eslint-disable-next-line vue/no-v-html -->
        <article class="static-html" data-static-body @click="follow" v-html="content.body"></article>
        <section v-if="faqs.length" class="static-faq" aria-labelledby="faq-title" data-faq>
          <h2 id="faq-title">Câu hỏi thường gặp</h2>
          <template v-for="group in faqs" :key="group.group">
            <h3>{{ group.group }}</h3>
            <details v-for="item in group.items" :key="item.id">
              <summary>{{ item.question }}</summary>
              <p>{{ item.answer }}</p>
            </details>
          </template>
        </section>
      </template>
      <template v-else>
        <PageHeader title="Trang thông tin" />
        <p class="static-html" role="alert" data-static-missing>
          {{ state === 'missing' ? 'Trang này đang được cập nhật. Vui lòng quay lại sau.' : 'Không tải được trang. Vui lòng thử lại.' }}
        </p>
        <button v-if="state === 'error'" type="button" class="btn btn-outline-primary mt-3" @click="load">Thử lại</button>
      </template>
    </section>
  </div>
</template>
<style scoped>
.static-layout {
  display: grid;
  grid-template-columns: 15rem minmax(0, 1fr);
  align-items: start;
  gap: var(--space-8);
}
/* The six pages, always one tap apart; the current one is marked by the router. */
.static-menu {
  position: sticky;
  top: 6rem;
  display: grid;
  gap: var(--space-5);
}
.static-menu-group {
  display: grid;
  gap: var(--space-1);
}
.static-menu-group p {
  margin: 0 0 var(--space-1);
  padding-inline: var(--space-3);
  color: var(--muted);
  font-size: var(--font-size-small);
  font-weight: 600;
}
.static-menu a {
  display: flex;
  align-items: center;
  gap: var(--space-2);
  min-height: var(--control-height);
  padding-inline: var(--space-3);
  border-radius: var(--radius-sm);
  color: var(--text);
  font-size: var(--font-size-body);
  font-weight: 500;
  text-decoration: none;
  transition: background-color var(--transition-fast);
}
.static-menu a:hover {
  background: var(--surface-2);
}
.static-menu a.router-link-exact-active {
  background: var(--primary-soft);
  color: var(--primary-ink);
  font-weight: 700;
}
 .static-menu a:focus-visible {
  outline: var(--focus-ring);
  outline-offset: 2px;
}
.static-page {
  max-width: 56rem;
}
/* The page text, as the administrator wrote it (cleaned by the server). */
.static-html {
  padding: var(--space-6);
  border: 1px solid var(--border);
  border-radius: var(--radius-lg);
  background: var(--surface);
  line-height: 1.7;
  overflow-wrap: anywhere;
}
.static-html :deep(> :first-child) {
  margin-top: 0;
}
.static-html :deep(> :last-child) {
  margin-bottom: 0;
}
.static-html :deep(h2) {
  margin: var(--space-6) 0 var(--space-2);
  font-size: 1.15rem;
  font-weight: 700;
  letter-spacing: 0;
}
.static-html :deep(h3) {
  margin: var(--space-4) 0 var(--space-2);
  font-size: 1rem;
  font-weight: 700;
}
.static-html :deep(p) {
  margin: 0 0 var(--space-3);
}
.static-html :deep(a) {
  color: var(--primary);
  font-weight: 600;
}
.static-html :deep(a:focus-visible) {
  outline: var(--focus-ring);
  outline-offset: 2px;
}
.static-html :deep(blockquote) {
  margin: 0 0 var(--space-4);
  padding: var(--space-4) var(--space-5);
  border-radius: var(--radius-lg);
  background: var(--primary-soft);
  color: var(--primary-ink);
  font-weight: 500;
}
.static-html :deep(:is(ul, ol)) {
  margin: 0 0 var(--space-3);
  padding-left: 1.4rem;
}
/* Questions and answers under the help page. */
.static-faq {
  margin-top: var(--space-6);
}
.static-faq h2 {
  margin: 0 0 var(--space-3);
  font-size: 1.15rem;
  font-weight: 700;
}
.static-faq h3 {
  margin: var(--space-4) 0 var(--space-2);
  color: var(--muted);
  font-size: var(--font-size-small);
  font-weight: 700;
}
.static-faq details {
  border: 1px solid var(--border);
  border-radius: var(--radius-md);
  background: var(--surface);
}
.static-faq details + details {
  margin-top: var(--space-2);
}
.static-faq summary {
  min-height: var(--control-height);
  padding: var(--space-3) var(--space-4);
  font-weight: 600;
  cursor: pointer;
}
.static-faq summary:focus-visible {
  outline: var(--focus-ring);
  outline-offset: 2px;
}
.static-faq details p {
  margin: 0;
  padding: 0 var(--space-4) var(--space-4);
  color: var(--muted);
  line-height: 1.7;
  white-space: pre-line;
}
@media (max-width: 991px) {
  .static-layout {
    grid-template-columns: minmax(0, 1fr);
    gap: var(--space-5);
  }
  /* One scrolling row above the page instead of a side column. */
  .static-menu {
    position: static;
    display: flex;
    gap: var(--space-1);
    overflow-x: auto;
    padding-bottom: var(--space-1);
    scrollbar-width: none;
  }
  .static-menu::-webkit-scrollbar {
    display: none;
  }
  .static-menu-group {
    display: contents;
  }
  .static-menu-group p {
    display: none;
  }
  .static-menu a {
    flex: none;
    border: 1px solid var(--border);
    background: var(--surface);
    white-space: nowrap;
  }
}
@media (max-width: 575px) {
  .static-html {
    padding: var(--space-4);
  }
}
</style>
