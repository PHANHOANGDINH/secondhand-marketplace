<!-- Khung trang quản trị. -->
<script setup>
import DesignCredit from '../layout/DesignCredit.vue'
import { brand } from '../../config/brand'
import BrandLogo from '../ui/BrandLogo.vue'
import ThemeToggle from '../ui/ThemeToggle.vue'
import ModeSwitcher from '../layout/ModeSwitcher.vue'
import NotificationBell from '../notifications/NotificationBell.vue'
import { provide, ref, watch } from 'vue'
import { workspaceKey } from '../lte/workspace'
import { useRoute } from 'vue-router'
import { useAuthStore } from '../../stores/auth'
import LogoutButton from '../LogoutButton.vue'
import ChatLauncher from '../chat/ChatLauncher.vue'
import AppIcon from '../ui/AppIcon.vue'
const route = useRoute(),
  auth = useAuthStore(),
  open = ref(false),
  toggle = ref(null)
const links = [
  ['/admin/dashboard', 'Tổng quan', 'dashboard'],
  ['/admin/finance', 'Doanh thu và chuyển tiền', 'wallet'],
  ['/admin/content', 'Quản lý nội dung', 'edit'],
  ['/admin/users', 'Người dùng', 'users'],
  ['/admin/shops', 'Gian hàng', 'store'],
  ['/admin/shop-appeals', 'Kháng nghị gian hàng', 'unlock'],
  ['/admin/products', 'Tin đăng', 'box'],
  ['/admin/categories', 'Danh mục', 'grid'],
  ['/admin/orders', 'Đơn hàng', 'receipt'],
  ['/admin/returns', 'Trả hàng', 'refresh'],
  ['/admin/auctions', 'Phiên đấu giá', 'gavel'],
  ['/admin/reviews', 'Đánh giá', 'star'],
  ['/admin/reports', 'Báo cáo vi phạm', 'flag'],
  ['/admin/vouchers', 'Mã giảm giá', 'ticket'],
  ['/admin/assistant', 'Lời mời của trợ lý', 'bot'],
]
provide(workspaceKey, 'Quản trị')
const active = (path) => route.path === path || route.path.startsWith(`${path}/`)
watch(
  () => route.fullPath,
  () => {
    open.value = false
  },
)
function close() {
  if (!open.value) return
  open.value = false
  toggle.value?.focus()
}
</script>
<template>
  <div class="admin-shell" @keydown.esc="close">
    <header class="admin-topbar">
      <RouterLink class="admin-brand" to="/"
        ><BrandLogo compact /> <span>{{ brand.adminArea }}</span></RouterLink
      >
      <ModeSwitcher />
      <ThemeToggle class="admin-theme" />
      <div class="admin-topbar-actions">
        <span class="admin-identity">Quản trị</span
        ><RouterLink to="/products">← Sàn mua bán</RouterLink
        ><RouterLink to="/account/profile" class="admin-user">{{
          auth.user?.name || 'Tài khoản'
        }}</RouterLink
        ><NotificationBell /><ChatLauncher /><LogoutButton />
      </div>
      <button
        ref="toggle"
        class="btn btn-outline-secondary admin-menu-toggle"
        :aria-expanded="open"
        aria-controls="admin-navigation"
        :aria-label="open ? 'Đóng điều hướng' : 'Điều hướng quản trị'"
        @click="open = !open"
      >
        <AppIcon :name="open ? 'close' : 'menu'" /><span class="admin-menu-toggle-label">{{
          open ? 'Đóng điều hướng' : 'Điều hướng quản trị'
        }}</span>
      </button>
    </header>
    <div class="admin-workspace">
      <aside id="admin-navigation" class="admin-sidebar" :class="{ 'is-open': open }">
        <p class="admin-sidebar-caption">Quản trị sàn mua bán</p>
        <nav aria-label="Điều hướng quản trị">
          <RouterLink
            v-for="[path, label, icon] in links"
            :key="path"
            :to="path"
            :class="{ active: active(path) }"
            :aria-current="active(path) ? 'page' : undefined"
            ><AppIcon :name="icon" :size="18" />{{ label }}</RouterLink
          >
        </nav>
        <div class="admin-sidebar-note">
          <strong>Không gian quản trị</strong>
          <p>Người dùng, danh mục và nội dung sàn mua bán.</p>
          <RouterLink to="/account">Tài khoản của tôi →</RouterLink>
        </div>
      </aside>
      <main class="admin-content">
        <slot />
        <DesignCredit class="workspace-credit" />
      </main>
    </div>
  </div>
</template>
