<!-- Hàng banner giới thiệu dưới banner xoay ở trang chủ: mỗi ô giới thiệu một tính năng của sàn. -->
<script setup>
import { computed } from 'vue'
import { useAuthStore } from '../../stores/auth'
import AppIcon from '../ui/AppIcon.vue'
// Four small feature banners, each pointing at something the marketplace really does, each with its own
// drawing (a coupon, a film strip, a hanging price tag, a shop awning). Pages that need an account send
// guests to sign in first and bring them back. On phones the row scrolls sideways.
const auth = useAuthStore()
const signedIn = (path) =>
  auth.isAuthenticated ? path : { path: '/login', query: { redirect: path } }
const banners = computed(() => [
  {
    key: 'vouchers',
    tone: 'gold',
    icon: 'ticket',
    eyebrow: 'Ưu đãi',
    title: 'Kho voucher',
    text: 'Lưu mã giảm giá của gian hàng, dùng ngay khi thanh toán.',
    cta: 'Mở kho',
    to: signedIn('/my-vouchers'),
  },
  {
    key: 'videos',
    tone: 'field',
    icon: 'play',
    eyebrow: 'Video thật',
    title: 'Xem video sản phẩm',
    text: 'Thấy món đồ chạy thật trước khi xuống tiền.',
    cta: 'Xem video',
    to: '/?discovery=video#home-discovery',
  },
  {
    key: 'offers',
    tone: 'rose',
    icon: 'tag',
    eyebrow: 'Thương lượng',
    title: 'Trả giá với người bán',
    text: 'Gửi đề nghị giá ngay trên tin đăng, người bán trả lời bạn.',
    cta: 'Tìm món ưng',
    to: { path: '/products', query: { sort: 'newest' } },
  },
  {
    key: 'shops',
    tone: 'cream',
    icon: 'store',
    eyebrow: 'Người bán',
    title: 'Gian hàng',
    text: 'Xem đánh giá, video và voucher của từng người bán.',
    cta: 'Dạo gian hàng',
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
      <span class="mini-body">
        <span class="mini-eyebrow"
          ><AppIcon :name="banner.icon" :size="13" />{{ banner.eyebrow }}</span
        >
        <strong>{{ banner.title }}</strong>
        <span class="mini-text">{{ banner.text }}</span>
        <span class="mini-cta">{{ banner.cta }}<AppIcon name="arrowRight" :size="15" /></span>
      </span>
      <!-- Decoration only; the text above says everything. -->
      <span v-if="banner.key === 'vouchers'" class="mini-art art-coupon" aria-hidden="true"
        ><AppIcon name="ticket" :size="18" /><b>%</b></span
      >
      <span v-else-if="banner.key === 'videos'" class="mini-art art-play" aria-hidden="true"
        ><AppIcon name="play" :size="26"
      /></span>
      <span v-else-if="banner.key === 'offers'" class="mini-art art-hang" aria-hidden="true"
        ><span class="art-tag"><b>₫</b></span></span
      >
      <span v-else class="mini-art art-shop" aria-hidden="true"
        ><span class="art-sign">Mở cửa</span><AppIcon name="store" :size="30"
      /></span>
    </RouterLink>
  </nav>
</template>
<style scoped>
.home-mini-banners {
  /* As wide as the rotating banner and the category row; stretched, so on phones the scrolling row is as wide
     as the screen. */
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: var(--space-3);
  min-width: 0;
  /* Pulled up so the gap under the rotating banner equals the gap above it (--space-4). */
  margin: calc(var(--space-4) - var(--space-6)) 0 var(--space-6);
}
.home-mini-banner {
  --tile-bg: var(--surface-2);
  --tile-ink: var(--text);
  --tile-muted: var(--muted);
  --tile-chip: color-mix(in srgb, var(--surface) 70%, transparent);
  position: relative;
  display: flex;
  min-height: 10rem;
  padding: var(--space-4) 6.75rem var(--space-4) var(--space-4);
  overflow: hidden;
  isolation: isolate;
  border-radius: var(--radius-lg);
  background: var(--tile-bg);
  color: var(--tile-ink);
  text-decoration: none;
  transition:
    transform 0.25s var(--ease-out),
    box-shadow 0.25s var(--ease-out);
}
.home-mini-banner:hover {
  color: var(--tile-ink);
  transform: translateY(-4px);
  box-shadow: 0 14px 30px rgb(var(--shadow-rgb) / 14%);
}
.home-mini-banner:focus-visible {
  outline: var(--focus-ring);
  outline-offset: 3px;
}
.home-mini-banner.is-gold {
  --tile-bg: var(--warning-soft);
  --tile-ink: var(--warning-ink);
  --tile-muted: var(--warning-ink);
}
.home-mini-banner.is-field {
  --tile-bg: var(--field);
  --tile-ink: var(--on-field);
  --tile-muted: var(--on-field-muted);
  --tile-chip: rgb(255 255 255 / 13%);
}
.home-mini-banner.is-rose {
  --tile-bg: var(--primary-soft);
  --tile-ink: var(--primary-ink);
  --tile-muted: var(--primary-ink);
}

/* Text column: label chip, title, one line, then the call to action pinned to the bottom. */
.mini-body {
  position: relative;
  z-index: 1;
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 0.2rem;
  min-width: 0;
}
.mini-eyebrow {
  display: inline-flex;
  align-items: center;
  gap: 0.3rem;
  margin-bottom: 0.3rem;
  padding: 0.15rem 0.55rem;
  border-radius: var(--radius-pill);
  background: var(--tile-chip);
  font-size: 0.72rem;
  font-weight: 800;
}
.mini-body strong {
  font-size: 1.05rem;
  font-weight: 800;
  line-height: 1.25;
}
.mini-text {
  color: var(--tile-muted);
  font-size: var(--font-size-small);
  line-height: 1.4;
}
.mini-cta {
  display: inline-flex;
  align-items: center;
  gap: 0.3rem;
  margin-top: auto;
  padding-top: var(--space-2);
  font-size: 0.85rem;
  font-weight: 800;
}
.mini-cta :deep(svg) {
  transition: transform 0.25s var(--ease-out);
}
.home-mini-banner:hover .mini-cta :deep(svg) {
  transform: translateX(4px);
}
.mini-art {
  position: absolute;
  transition: transform 0.35s var(--ease-out);
}

/* Voucher: a coupon with a notch on each side and a dashed tear line. */
.art-coupon {
  top: 50%;
  right: -0.9rem;
  display: grid;
  grid-template-columns: 2.1rem 1fr;
  align-items: center;
  justify-items: center;
  width: 7rem;
  height: 4.75rem;
  border-radius: 10px;
  background: var(--surface);
  color: var(--warning-ink);
  transform: translateY(-50%) rotate(-12deg);
  mask:
    radial-gradient(circle 9px at left center, transparent 98%, #000) left / 51% 100% no-repeat,
    radial-gradient(circle 9px at right center, transparent 98%, #000) right / 51% 100% no-repeat;
}
.art-coupon::after {
  content: '';
  position: absolute;
  top: 0.55rem;
  bottom: 0.55rem;
  left: 2.1rem;
  border-left: 2px dashed currentColor;
  opacity: 0.35;
}
.art-coupon b {
  font-size: 2.4rem;
  font-weight: 900;
  line-height: 1;
}
.home-mini-banner:hover .art-coupon {
  transform: translate(-0.4rem, -50%) rotate(-4deg);
}

/* Video: film perforations along both edges and a play disc with a pulsing ring. */
.home-mini-banner.is-field::before,
.home-mini-banner.is-field::after {
  content: '';
  position: absolute;
  left: 0;
  right: 0;
  height: 6px;
  background: repeating-linear-gradient(90deg, transparent 0 7px, rgb(255 255 255 / 16%) 7px 15px);
  pointer-events: none;
}
.home-mini-banner.is-field::before {
  top: 6px;
}
.home-mini-banner.is-field::after {
  bottom: 6px;
}
.art-play {
  top: 50%;
  right: 1.25rem;
  display: grid;
  place-items: center;
  width: 4.25rem;
  height: 4.25rem;
  padding-left: 4px;
  border-radius: 50%;
  background: var(--on-field);
  color: var(--field);
  transform: translateY(-50%);
}
.art-play::before {
  content: '';
  position: absolute;
  inset: -7px;
  border: 2px solid var(--on-field);
  border-radius: 50%;
  opacity: 0.35;
}
.home-mini-banner:hover .art-play {
  transform: translateY(-50%) scale(1.08);
}

/* Offers: a price tag hanging on a string, which swings when the tile is hovered. */
.art-hang {
  top: 0;
  right: 1.6rem;
  display: flex;
  flex-direction: column;
  align-items: center;
  transform: rotate(9deg);
  transform-origin: top center;
}
.art-hang::before {
  content: '';
  width: 2px;
  height: 1.75rem;
  background: var(--primary-ink);
  opacity: 0.4;
}
.art-tag {
  position: relative;
  display: grid;
  place-items: center;
  width: 3.9rem;
  height: 5.25rem;
  padding-top: 1rem;
  border-radius: 0 0 10px 10px;
  background: var(--primary);
  color: var(--on-primary);
  clip-path: polygon(50% 0, 100% 24%, 100% 100%, 0 100%, 0 24%);
}
.art-tag::before {
  content: '';
  position: absolute;
  top: 0.75rem;
  left: 50%;
  width: 0.6rem;
  height: 0.6rem;
  border-radius: 50%;
  background: var(--primary-soft);
  transform: translateX(-50%);
}
.art-tag b {
  font-size: 1.9rem;
  font-weight: 900;
  line-height: 1;
}

/* Shops: a striped, scalloped awning across the top, a store disc and an "open" sign. */
.home-mini-banner.is-cream {
  padding-top: calc(var(--space-4) + 1.4rem);
}
.home-mini-banner.is-cream::before {
  content: '';
  position: absolute;
  top: 0;
  left: 0;
  right: 0;
  height: 1.6rem;
  background:
    radial-gradient(circle at 0.8rem 0, var(--primary) 0.8rem, transparent calc(0.8rem + 0.5px)) 0
      0.8rem / 3.2rem 0.8rem repeat-x,
    radial-gradient(circle at 2.4rem 0, var(--surface) 0.8rem, transparent calc(0.8rem + 0.5px)) 0
      0.8rem / 3.2rem 0.8rem repeat-x,
    repeating-linear-gradient(90deg, var(--primary) 0 1.6rem, var(--surface) 1.6rem 3.2rem) 0 0 /
      100% 0.8rem no-repeat;
  pointer-events: none;
}
.art-shop {
  right: 1.1rem;
  bottom: 1rem;
  display: grid;
  place-items: center;
  width: 4.5rem;
  height: 4.5rem;
  border-radius: 50%;
  background: var(--surface);
  color: var(--primary);
}
.art-sign {
  position: absolute;
  top: -1.1rem;
  right: -0.4rem;
  padding: 0.1rem 0.45rem;
  border-radius: 6px;
  background: var(--primary);
  color: var(--on-primary);
  font-size: 0.65rem;
  font-weight: 800;
  white-space: nowrap;
  transform: rotate(8deg);
}
.home-mini-banner:hover .art-shop {
  transform: translateY(-3px) rotate(-6deg);
}

@media (prefers-reduced-motion: no-preference) {
  .art-play::before {
    animation: mini-pulse 2.2s var(--ease-out) infinite;
  }
  .home-mini-banner:hover .art-hang {
    animation: mini-swing 0.9s var(--ease-out);
  }
}
@keyframes mini-pulse {
  from {
    opacity: 0.5;
    transform: scale(0.92);
  }
  to {
    opacity: 0;
    transform: scale(1.35);
  }
}
@keyframes mini-swing {
  0% {
    transform: rotate(9deg);
  }
  30% {
    transform: rotate(-8deg);
  }
  60% {
    transform: rotate(5deg);
  }
  100% {
    transform: rotate(0deg);
  }
}
@media (prefers-reduced-motion: reduce) {
  .home-mini-banner,
  .mini-art,
  .mini-cta :deep(svg) {
    transition: none;
  }
  .home-mini-banner:hover,
  .home-mini-banner:hover .mini-art,
  .home-mini-banner:hover .mini-cta :deep(svg) {
    transform: none;
  }
  /* Keep each drawing where it rests. */
  .home-mini-banner:hover .art-coupon {
    transform: translateY(-50%) rotate(-12deg);
  }
  .home-mini-banner:hover .art-play {
    transform: translateY(-50%);
  }
  .home-mini-banner:hover .art-hang {
    transform: rotate(9deg);
  }
}
/* Below a wide desktop four tiles are too narrow for the drawing and the text: two by two. */
@media (max-width: 1199px) {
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
    flex: 0 0 84%;
    scroll-snap-align: start;
  }
}
</style>
