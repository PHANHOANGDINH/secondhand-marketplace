<!-- Hàng banner nhỏ dưới banner xoay ở trang chủ: lối tắt tới các tính năng của sàn. -->
<script setup>
import { computed } from 'vue'
import { useAuthStore } from '../../stores/auth'
import AppIcon from '../ui/AppIcon.vue'
// Four small banners, each pointing at something the marketplace really does. Pages that need an account
// send guests to sign in first and bring them back. On phones the row scrolls sideways.
const auth = useAuthStore()
const signedIn = (path) =>
  auth.isAuthenticated ? path : { path: '/login', query: { redirect: path } }
const banners = computed(() => [
  {
    key: 'vouchers',
    tone: 'gold',
    icon: 'ticket',
    title: 'Kho voucher',
    text: 'Lưu mã của gian hàng, dùng khi thanh toán.',
    to: signedIn('/my-vouchers'),
  },
  {
    key: 'videos',
    tone: 'field',
    icon: 'play',
    title: 'Xem video sản phẩm',
    text: 'Thấy món đồ chạy thật trước khi mua.',
    to: '/?discovery=video#home-discovery',
  },
  {
    key: 'offers',
    tone: 'rose',
    icon: 'tag',
    title: 'Trả giá với người bán',
    text: 'Đề nghị giá ngay trên tin đăng.',
    to: { path: '/products', query: { sort: 'newest' } },
  },
  {
    key: 'shops',
    tone: 'cream',
    icon: 'store',
    title: 'Gian hàng',
    text: 'Xem đánh giá, video và voucher của người bán.',
    to: '/shops',
  },
])
</script>
<template>
  <nav class="home-mini-banners" aria-label="Lối tắt nổi bật" data-mini-banners>
    <RouterLink
      v-for="banner in banners"
      :key="banner.key"
      :to="banner.to"
      class="home-mini-banner"
      :class="`is-${banner.tone}`"
      :data-mini-banner="banner.key"
    >
      <span class="home-mini-banner-text">
        <strong>{{ banner.title }}</strong>
        <span>{{ banner.text }}</span>
      </span>
      <span class="home-mini-banner-art" aria-hidden="true"
        ><AppIcon :name="banner.icon" :size="26"
      /></span>
    </RouterLink>
  </nav>
</template>
<style scoped>
.home-mini-banners {
  /* As wide as the category row below; stretched, so on phones the scrolling row is as wide as the screen. */
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: var(--space-3);
  min-width: 0;
  margin: calc(-1 * var(--space-3)) 0 var(--space-6);
}
/* Each tile: a title and one line on the left, a big icon in a half-hidden disc on the right. */
.home-mini-banner {
  --tile-bg: var(--surface-2);
  --tile-ink: var(--text);
  --tile-muted: var(--muted);
  --tile-disc: var(--surface);
  --tile-icon: var(--primary);
  position: relative;
  display: flex;
  align-items: center;
  min-height: 88px;
  padding: var(--space-3) 4.5rem var(--space-3) var(--space-4);
  overflow: hidden;
  border-radius: var(--radius-lg);
  background: var(--tile-bg);
  color: var(--tile-ink);
  text-decoration: none;
  transition:
    transform 0.2s var(--ease-out),
    box-shadow 0.2s var(--ease-out);
}
.home-mini-banner:hover {
  transform: translateY(-3px);
  box-shadow: 0 10px 24px rgb(var(--shadow-rgb) / 12%);
}
.home-mini-banner:focus-visible {
  outline: var(--focus-ring);
  outline-offset: 3px;
}
.home-mini-banner.is-gold {
  --tile-bg: var(--warning-soft);
  --tile-ink: var(--warning-ink);
  --tile-muted: var(--warning-ink);
  --tile-icon: var(--warning-ink);
}
.home-mini-banner.is-field {
  --tile-bg: var(--field);
  --tile-ink: var(--on-field);
  --tile-muted: var(--on-field-muted);
  --tile-disc: rgb(255 255 255 / 12%);
  --tile-icon: var(--on-field);
}
.home-mini-banner.is-rose {
  --tile-bg: var(--primary-soft);
  --tile-ink: var(--primary-ink);
  --tile-muted: var(--primary-ink);
  --tile-icon: var(--primary);
}
.home-mini-banner-text {
  position: relative;
  z-index: 1;
  display: grid;
  gap: 0.15rem;
  min-width: 0;
}
.home-mini-banner-text strong {
  font-size: 0.95rem;
  font-weight: 700;
  line-height: 1.25;
}
.home-mini-banner-text span {
  color: var(--tile-muted);
  font-size: var(--font-size-small);
  line-height: 1.4;
}
.home-mini-banner-art {
  position: absolute;
  top: 50%;
  right: -1.1rem;
  display: grid;
  place-items: center start;
  width: 5.25rem;
  height: 5.25rem;
  padding-left: 1.1rem;
  border-radius: 50%;
  background: var(--tile-disc);
  color: var(--tile-icon);
  transform: translateY(-50%) rotate(-8deg);
  transition: transform 0.3s var(--ease-out);
}
.home-mini-banner:hover .home-mini-banner-art {
  transform: translateY(-50%) rotate(0deg) scale(1.06);
}
@media (prefers-reduced-motion: reduce) {
  .home-mini-banner,
  .home-mini-banner-art {
    transition: none;
  }
  .home-mini-banner:hover {
    transform: none;
  }
}
/* Tablets: two by two. */
@media (max-width: 991px) {
  .home-mini-banners {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}
/* Phones: one row that scrolls sideways, a tile and a bit visible so it reads as scrollable. */
@media (max-width: 767px) {
  .home-mini-banners {
    display: flex;
    gap: var(--space-2);
    margin: 0 calc(-1 * var(--space-3)) var(--space-4);
    padding: 0 var(--space-3) var(--space-1);
    overflow-x: auto;
    scroll-padding-inline: var(--space-3);
    scroll-snap-type: x mandatory;
    scrollbar-width: none;
  }
  .home-mini-banners::-webkit-scrollbar {
    display: none;
  }
  .home-mini-banner {
    flex: 0 0 78%;
    scroll-snap-align: start;
  }
}
</style>
