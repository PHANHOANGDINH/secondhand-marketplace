<!-- Menu trượt: danh mục và trang chính. -->
<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import AccessibleDialog from '../ui/AccessibleDialog.vue'
import AppIcon from '../ui/AppIcon.vue'
import { categoryOptions } from '../../api/catalogOptions'
// Side drawer behind the menu button: every category plus the main destinations. Each top category folds
// its subcategories away behind a chevron; the one being browsed starts open.
defineEmits(['dismiss'])
const route = useRoute()
const categories = ref([]),
  busy = ref(true),
  failed = ref(false),
  open = ref(new Set())
// categoryOptions() lists parents first with their children after them, marked by leading "— ".
const groups = computed(() => {
  const result = []
  for (const category of categories.value) {
    const depth = (category.label.match(/— /g) || []).length
    const item = {
      value: String(category.value),
      label: category.label.replace(/^(— )+/, ''),
      depth,
    }
    if (!depth || !result.length) result.push({ ...item, children: [] })
    else result.at(-1).children.push(item)
  }
  return result
})
const folding = computed(() => groups.value.filter((group) => group.children.length))
const allOpen = computed(
  () => folding.value.length > 0 && folding.value.every((group) => open.value.has(group.value)),
)
function toggle(value) {
  const next = new Set(open.value)
  if (next.has(value)) next.delete(value)
  else next.add(value)
  open.value = next
}
function toggleAll() {
  open.value = allOpen.value ? new Set() : new Set(folding.value.map((group) => group.value))
}
async function load() {
  busy.value = true
  failed.value = false
  try {
    categories.value = await categoryOptions()
    const current = String(route.query.category ?? '')
    const holder = groups.value.find(
      (group) => group.value === current || group.children.some((child) => child.value === current),
    )
    if (holder?.children.length) open.value = new Set([holder.value])
  } catch {
    categories.value = []
    failed.value = true
  } finally {
    busy.value = false
  }
}
onMounted(load)
</script>
<template>
  <AccessibleDialog
    id="nav-drawer"
    class="ui-drawer"
    title="Danh mục"
    description="Tất cả danh mục và các trang chính."
    @dismiss="$emit('dismiss')"
  >
    <nav class="nav-drawer-section" aria-label="Trang chính" @click="$emit('dismiss')">
      <RouterLink to="/"><AppIcon name="home" :size="18" />Trang chủ</RouterLink>
      <RouterLink to="/products"><AppIcon name="tag" :size="18" />Tất cả tin đăng</RouterLink>
      <RouterLink to="/shops"><AppIcon name="store" :size="18" />Gian hàng</RouterLink>
      <RouterLink to="/auctions"><AppIcon name="gavel" :size="18" />Sàn đấu giá</RouterLink>
      <RouterLink to="/?discovery=video#home-discovery"
        ><AppIcon name="play" :size="18" />Video đánh giá</RouterLink
      >
      <RouterLink to="/passi"><AppIcon name="bot" :size="18" />Hỏi Passi</RouterLink>
    </nav>
    <div class="nav-drawer-heading">
      <h3 class="nav-drawer-title">Tất cả danh mục</h3>
      <button
        v-if="folding.length"
        type="button"
        class="nav-drawer-fold-all"
        :aria-expanded="allOpen"
        data-fold-all
        @click="toggleAll"
      >
        {{ allOpen ? 'Thu gọn hết' : 'Mở hết' }}
        <AppIcon :name="allOpen ? 'chevronUp' : 'chevronDown'" :size="14" />
      </button>
    </div>
    <p v-if="busy" role="status" class="text-muted">Đang tải danh mục…</p>
    <template v-else-if="failed">
      <p class="text-muted">Chưa tải được danh mục.</p>
      <button type="button" class="btn btn-outline-secondary" data-retry @click="load">
        <AppIcon name="refresh" :size="18" />Tải lại
      </button>
    </template>
    <p v-else-if="!categories.length" class="text-muted">Chưa có danh mục.</p>
    <nav v-else class="nav-drawer-section" aria-label="Tất cả danh mục" @click="$emit('dismiss')">
      <div
        v-for="group in groups"
        :key="group.value"
        class="nav-drawer-group"
        :class="{ 'is-open': open.has(group.value) }"
      >
        <div class="nav-drawer-row">
          <RouterLink :to="{ path: '/products', query: { category: group.value } }">{{
            group.label
          }}</RouterLink>
          <!-- .stop: the nav closes the drawer on any click, but folding must keep it open. -->
          <button
            v-if="group.children.length"
            type="button"
            class="nav-drawer-fold"
            :aria-expanded="open.has(group.value)"
            :aria-controls="`nav-drawer-group-${group.value}`"
            :aria-label="`${open.has(group.value) ? 'Thu gọn' : 'Mở'} ${group.label}`"
            :data-fold="group.value"
            @click.stop="toggle(group.value)"
          >
            <AppIcon name="chevronDown" :size="18" />
          </button>
        </div>
        <div
          v-if="group.children.length"
          v-show="open.has(group.value)"
          :id="`nav-drawer-group-${group.value}`"
          class="nav-drawer-children"
        >
          <RouterLink
            v-for="child in group.children"
            :key="child.value"
            :to="{ path: '/products', query: { category: child.value } }"
            class="is-child"
            :class="{ 'is-deep': child.depth > 1 }"
            >{{ child.label }}</RouterLink
          >
        </div>
      </div>
    </nav>
  </AccessibleDialog>
</template>
<style scoped>
.nav-drawer-section {
  display: grid;
}
.nav-drawer-section a {
  display: flex;
  align-items: center;
  gap: 0.6rem;
  min-height: 44px;
  padding: 0 var(--space-3);
  border-radius: var(--radius-sm);
  color: var(--text);
  font-weight: 600;
  text-decoration: none;
}
.nav-drawer-section a.is-child {
  padding-left: var(--space-8);
  color: var(--muted);
  font-weight: 500;
}
.nav-drawer-section a.is-child.is-deep {
  padding-left: calc(var(--space-8) + var(--space-4));
}
.nav-drawer-section a:hover {
  background: var(--surface-2);
  color: var(--primary);
}
.nav-drawer-row {
  display: flex;
  align-items: center;
  gap: var(--space-1);
}
.nav-drawer-row > a {
  flex: 1 1 auto;
  min-width: 0;
}
.nav-drawer-fold {
  display: grid;
  flex: 0 0 44px;
  place-items: center;
  width: 44px;
  height: 44px;
  padding: 0;
  border: 0;
  border-radius: var(--radius-sm);
  background: transparent;
  color: var(--muted);
}
.nav-drawer-fold:hover {
  background: var(--surface-2);
  color: var(--primary);
}
.nav-drawer-fold :deep(svg) {
  transition: transform 0.2s ease;
}
.nav-drawer-group.is-open .nav-drawer-fold {
  color: var(--primary);
}
.nav-drawer-group.is-open .nav-drawer-fold :deep(svg) {
  transform: rotate(180deg);
}
.nav-drawer-children {
  display: grid;
  margin: 0 0 var(--space-1) var(--space-4);
  border-left: 2px solid var(--border);
}
.nav-drawer-children a.is-child {
  padding-left: var(--space-4);
}
.nav-drawer-children a.is-child.is-deep {
  padding-left: var(--space-8);
}
@media (prefers-reduced-motion: no-preference) {
  .nav-drawer-children {
    animation: nav-drawer-unfold 0.2s ease;
  }
}
@keyframes nav-drawer-unfold {
  from {
    opacity: 0;
    transform: translateY(-4px);
  }
}
.nav-drawer-heading {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--space-2);
  margin: var(--space-5) 0 var(--space-2);
  padding: var(--space-4) var(--space-3) 0;
  border-top: 1px solid var(--border);
}
.nav-drawer-fold-all {
  display: inline-flex;
  align-items: center;
  gap: 0.25rem;
  min-height: 32px;
  padding: 0 var(--space-2);
  border: 1px solid var(--border);
  border-radius: 999px;
  background: var(--surface);
  color: var(--primary);
  font-size: 0.75rem;
  font-weight: 700;
}
.nav-drawer-fold-all:hover {
  background: var(--surface-2);
}
.nav-drawer-title {
  margin: 0;
  font-size: 0.72rem;
  font-weight: 700;
  letter-spacing: 0;
  text-transform: none;
  color: var(--muted);
}
</style>
<style>
/* A dialog given class="ui-drawer" is a panel docked to the left edge. */
.ui-dialog-backdrop.ui-drawer {
  place-items: stretch start;
  padding: 0;
}
.ui-dialog-backdrop.ui-drawer .ui-dialog {
  width: min(22rem, 100%);
  height: 100dvh;
  max-height: 100dvh;
  border: 0;
  border-right: 1px solid var(--border);
  border-radius: 0;
}
</style>
