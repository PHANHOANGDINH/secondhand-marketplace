<!-- Banner tin nổi bật: thông điệp của sàn xen kẽ quảng cáo tin mới lên sàn. -->
<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref } from 'vue'
import { useAuthStore } from '../../stores/auth'
import AppIcon from '../ui/AppIcon.vue'
import ProductPhoto from '../ProductPhoto.vue'
import { conditionLabel, formatPrice } from '../../composables/productPresentation'
// A small rotating banner under the home search. GSAP animates it in, floats the icon and slides between
// messages; with "reduce motion", or where matchMedia is missing, it is a plain banner with dots and no autoplay.
// Real listings (newest with a photo, passed in by the hero so they never repeat its fan) are advertised between
// the marketplace's own messages: message, two listings, message, two listings, message. The first message stays
// first, so the banner does not jump when the listings arrive.
const props = defineProps({ products: { type: Array, default: () => [] } })
const auth = useAuthStore()
const messages = computed(() => [
  {
    key: 'post',
    tone: 'band',
    icon: 'upload',
    eyebrow: 'Đăng tin miễn phí',
    title: 'Đăng là hiện ngay, không chờ duyệt',
    text: 'Chụp ảnh, đặt giá, bấm Đăng bán: người mua gần bạn thấy liền.',
    points: [
      { icon: 'image', text: 'Chụp ảnh món đồ' },
      { icon: 'tag', text: 'Đặt giá bạn muốn' },
      { icon: 'bolt', text: 'Bấm Đăng bán là hiện ngay' },
    ],
    cta: 'Đăng tin',
    to: auth.isAuthenticated
      ? { path: '/', query: { 'quick-listing': '1' } }
      : { path: '/login', query: { redirect: '/?quick-listing=1' } },
  },
  {
    key: 'auction',
    tone: 'auction',
    icon: 'gavel',
    eyebrow: 'Sàn đấu giá',
    title: 'Phiên đấu giá đang chạy, trả giá trực tiếp',
    text: 'Giá cập nhật theo thời gian thực; thắng phiên là thanh toán ngay.',
    points: [
      { icon: 'clock', text: 'Giá cập nhật theo thời gian thực' },
      { icon: 'gavel', text: 'Trả giá trực tiếp trong phiên' },
      { icon: 'wallet', text: 'Thắng phiên là thanh toán ngay' },
    ],
    cta: 'Vào sàn đấu giá',
    to: '/auctions',
  },
  {
    key: 'safe',
    tone: 'primary',
    icon: 'shield',
    eyebrow: 'Mua bán an toàn',
    title: 'Thanh toán qua giỏ hàng: ZaloPay hoặc COD',
    text: 'Không chuyển khoản riêng cho người bán; thấy tin đáng ngờ, báo cáo một chạm.',
    points: [
      { icon: 'cart', text: 'Thanh toán qua giỏ hàng' },
      { icon: 'wallet', text: 'ZaloPay hoặc COD' },
      { icon: 'flag', text: 'Báo cáo tin đáng ngờ một chạm' },
    ],
    cta: 'Xem tin mới',
    to: { path: '/products', query: { sort: 'newest' } },
  },
])
const advert = (product) => {
  const discount = Number(product.discount_percent)
  return {
    key: `product-${product.slug}`,
    kind: 'product',
    tone: 'product',
    eyebrow: 'Vừa lên sàn',
    label: product.name,
    title: product.name,
    condition: product.condition ? conditionLabel(product.condition) : '',
    photo: product.primary_image.url,
    price: formatPrice(product.auction?.current_price || product.price),
    compare: product.compare_at_price && discount > 0 ? formatPrice(product.compare_at_price) : '',
    discount: discount > 0 ? Math.round(discount) : 0,
    place: [product.shop?.name, product.shop?.province_name].filter(Boolean).join(' · '),
    cta: 'Xem ngay',
    to: `/products/${product.slug}`,
  }
}
const slides = computed(() => {
  const ads = props.products.filter((product) => product?.slug && product.primary_image?.url).map(advert)
  const [first, ...rest] = messages.value
  const out = [first]
  while (ads.length || rest.length) {
    out.push(...ads.splice(0, 2))
    if (rest.length) out.push(rest.shift())
  }
  return out
})
const index = ref(0),
  root = ref(null),
  content = ref(null),
  extra = ref(null),
  icon = ref(null)
const current = computed(() => slides.value[index.value])
// The middle of a wide banner: beside a listing, the next few new listings (each opens its own page); beside a
// message, its three points. Narrower screens have no room for it and leave it out.
const more = computed(() => {
  if (current.value.kind !== 'product') return []
  const ads = slides.value.filter((slide) => slide.kind === 'product')
  const at = ads.findIndex((slide) => slide.key === current.value.key)
  return [...ads.slice(at + 1), ...ads.slice(0, at)].slice(0, 3)
})
// What slides in and out: the words and the middle of the banner.
const parts = () => [...(content.value?.children || []), ...(extra.value?.children || [])]
let gsap = null,
  context = null,
  timer = null,
  animate = false,
  paused = false,
  switching = false

async function show(target) {
  const next = (target + slides.value.length) % slides.value.length
  if (next === index.value || switching) return
  if (!animate || !gsap) {
    index.value = next
    return
  }
  if (!content.value) return
  switching = true
  const direction = target > index.value ? 1 : -1
  await gsap.to(parts(), { x: -24 * direction, autoAlpha: 0, duration: 0.25, stagger: 0.04, ease: 'power2.in' })
  index.value = next
  await nextTick()
  // The page may have been left while the old message was sliding out.
  if (!content.value) {
    switching = false
    return
  }
  gsap.fromTo(
    parts(),
    { x: 24 * direction, autoAlpha: 0 },
    { x: 0, autoAlpha: 1, duration: 0.45, stagger: 0.06, ease: 'power3.out' },
  )
  gsap.fromTo(icon.value, { scale: 0.6, rotate: -12 }, { scale: 1, rotate: 0, duration: 0.5, ease: 'back.out(2)' })
  switching = false
}
function startAutoplay() {
  stopAutoplay()
  timer = window.setInterval(() => {
    if (!paused) show(index.value + 1)
  }, 5000)
}
function stopAutoplay() {
  if (timer) window.clearInterval(timer)
  timer = null
}
// A chosen message stays for a full interval before the banner moves on again.
function select(position) {
  show(position)
  if (timer) startAutoplay()
}
const pause = () => (paused = true)
const resume = () => (paused = false)

onMounted(async () => {
  if (typeof window.matchMedia !== 'function') return
  try {
    ;({ gsap } = await import('gsap'))
  } catch {
    return
  }
  if (!root.value) return
  context = gsap.context(() => {
    gsap.matchMedia().add('(prefers-reduced-motion: no-preference)', () => {
      animate = true
      gsap.from(root.value, { y: 18, autoAlpha: 0, duration: 0.6, ease: 'power3.out' })
      gsap.from(parts(), { y: 12, autoAlpha: 0, duration: 0.5, stagger: 0.08, delay: 0.15, ease: 'power3.out' })
      gsap.to(icon.value, { y: -5, duration: 1.6, repeat: -1, yoyo: true, ease: 'sine.inOut' })
      gsap.to('.promo-blob', { scale: 1.12, rotate: 25, duration: 6, repeat: -1, yoyo: true, ease: 'sine.inOut', stagger: 1.2 })
      startAutoplay()
      return () => {
        animate = false
        stopAutoplay()
      }
    })
  }, root.value)
})
onUnmounted(() => {
  stopAutoplay()
  context?.revert()
})
</script>
<template>
  <section
    ref="root"
    class="home-promo"
    :class="`is-${current.tone}`"
    aria-roledescription="carousel"
    aria-label="Tin nổi bật của sàn"
    data-promo
    @mouseenter="pause"
    @mouseleave="resume"
    @focusin="pause"
    @focusout="resume"
  >
    <span class="promo-blob is-one" aria-hidden="true"></span>
    <span class="promo-blob is-two" aria-hidden="true"></span>
    <span ref="icon" class="promo-icon" :class="{ 'is-photo': current.photo }" aria-hidden="true"
      ><ProductPhoto v-if="current.photo" :src="current.photo" alt="" fit="cover" /><AppIcon
        v-else
        :name="current.icon"
        :size="28"
      /><span v-if="current.discount" class="promo-sticker">-{{ current.discount }}%</span></span
    >
    <div
      ref="content"
      class="promo-content"
      role="group"
      aria-roledescription="slide"
      :aria-label="`${index + 1} / ${slides.length}`"
      :data-slide="current.key"
    >
      <template v-if="current.kind === 'product'">
        <p class="promo-eyebrow">
          <span class="promo-chip">{{ current.eyebrow }}</span
          ><span v-if="current.condition">{{ current.condition }}</span>
        </p>
        <p class="promo-title is-product">{{ current.title }}</p>
        <p class="promo-deal">
          <strong class="promo-price">{{ current.price }}</strong
          ><s v-if="current.compare" class="promo-compare">{{ current.compare }}</s
          ><span v-if="current.place" class="promo-place">{{ current.place }}</span>
        </p>
      </template>
      <template v-else>
        <p class="promo-title">{{ current.title }}</p>
        <p class="promo-text">{{ current.text }}</p>
      </template>
    </div>
    <div ref="extra" class="promo-extra" data-promo-extra>
      <template v-if="more.length">
        <p class="promo-extra-label">Cũng vừa lên sàn</p>
        <RouterLink v-for="item in more" :key="item.key" :to="item.to" class="promo-more" data-promo-more
          ><ProductPhoto :src="item.photo" alt="" fit="cover" /><span class="promo-more-body"
            ><span class="promo-more-name">{{ item.title }}</span
            ><strong class="promo-more-price">{{ item.price }}</strong></span
          ></RouterLink
        >
      </template>
      <template v-else-if="current.points">
        <p v-for="point in current.points" :key="point.text" class="promo-point" data-promo-point>
          <span class="promo-point-icon" aria-hidden="true"><AppIcon :name="point.icon" :size="18" /></span
          >{{ point.text }}
        </p>
      </template>
    </div>
    <RouterLink :to="current.to" class="promo-cta" data-promo-cta
      >{{ current.cta }}<AppIcon name="arrowRight" :size="16"
    /></RouterLink>
    <div class="promo-dots" role="group" aria-label="Chọn tin nổi bật">
      <button
        v-for="(slide, position) in slides"
        :key="slide.key"
        type="button"
        class="promo-dot"
        :class="{ 'is-active': position === index }"
        :aria-label="`Tin nổi bật ${position + 1}: ${slide.label || slide.eyebrow}`"
        :aria-current="position === index ? 'true' : undefined"
        @click="select(position)"
      ></button>
    </div>
  </section>
</template>
<style scoped>
.home-promo {
  --promo-bg: var(--band-soft);
  --promo-ink: var(--band-ink);
  --promo-accent: var(--brand);
  position: relative;
  display: grid;
  grid-template-columns: auto minmax(0, 1fr) auto;
  align-items: center;
  gap: var(--space-4);
  /* As wide as the shortcut banners and categories below it. */
  width: 100%;
  min-height: 104px;
  margin: 0 0 var(--space-6);
  padding: var(--space-4) var(--space-5) var(--space-5);
  overflow: hidden;
  border-radius: var(--radius-lg);
  background: var(--promo-bg);
  color: var(--promo-ink);
  transition: background-color 0.4s ease;
}
.home-promo.is-auction {
  --promo-bg: var(--auction-accent-soft);
  --promo-ink: var(--auction-accent-ink);
  --promo-accent: var(--auction-accent);
}
.home-promo.is-product {
  --promo-bg: var(--surface-2);
  --promo-ink: var(--text);
  --promo-accent: var(--primary);
}
.home-promo.is-primary {
  --promo-bg: var(--primary-soft);
  --promo-ink: var(--primary-ink);
  --promo-accent: var(--primary);
}
.promo-blob {
  position: absolute;
  border-radius: 50%;
  background: var(--promo-accent);
  opacity: 0.16;
  pointer-events: none;
}
.promo-blob.is-one {
  width: 160px;
  height: 160px;
  right: -40px;
  top: -70px;
}
.promo-blob.is-two {
  width: 90px;
  height: 90px;
  left: 38%;
  bottom: -55px;
}
.promo-icon {
  position: relative;
  display: grid;
  place-items: center;
  width: 60px;
  height: 60px;
  border-radius: 18px;
  background: var(--surface);
  color: var(--promo-ink);
  box-shadow: 0 6px 16px rgb(var(--shadow-rgb) / 8%);
}
.promo-content {
  position: relative;
  min-width: 0;
}
/* A listing: its photo takes the place of the icon tile, tilted like a card pinned to the banner. */
.promo-icon.is-photo {
  width: 84px;
  height: 84px;
  margin-block: -0.35rem;
  border: 3px solid var(--surface);
  border-radius: 16px;
  rotate: -4deg;
}
.promo-icon.is-photo :deep(img) {
  width: 100%;
  height: 100%;
  border-radius: 13px;
  object-fit: cover;
}
.promo-sticker {
  position: absolute;
  top: -0.55rem;
  right: -0.7rem;
  padding: 0.1rem 0.4rem;
  border-radius: var(--radius-pill);
  background: var(--primary);
  color: var(--on-primary);
  font-size: 0.72rem;
  font-weight: 800;
  rotate: 8deg;
}
.promo-eyebrow {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  margin-bottom: 0.2rem !important;
  color: var(--muted);
  font-size: 0.78rem;
  font-weight: 700;
}
.promo-chip {
  padding: 0.1rem 0.5rem;
  border-radius: var(--radius-pill);
  background: var(--primary);
  color: var(--on-primary);
  font-size: 0.72rem;
  font-weight: 800;
}
.promo-title.is-product {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.promo-deal {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 0.15rem 0.6rem;
  margin-top: 0.15rem !important;
}
.promo-price {
  color: var(--price);
  font-size: 1.2rem;
  font-weight: 800;
}
.promo-compare {
  color: var(--muted);
  font-size: 0.85rem;
}
.promo-place {
  color: var(--muted);
  font-size: 0.85rem;
}
.promo-content p {
  margin: 0;
}
.promo-title {
  font-size: 1.05rem;
  font-weight: 800;
  line-height: 1.3;
}
.promo-text {
  margin-top: 0.15rem !important;
  font-size: 0.85rem;
  opacity: 0.85;
}
.promo-cta {
  position: relative;
  display: inline-flex;
  align-items: center;
  gap: 0.35rem;
  min-height: 44px;
  padding: 0 1.1rem;
  border-radius: var(--radius-pill);
  background: var(--inverse);
  color: var(--on-inverse);
  font-size: 0.88rem;
  font-weight: 700;
  text-decoration: none;
  white-space: nowrap;
}
.promo-cta:hover {
  background: var(--inverse-hover);
  color: var(--on-inverse);
}
.promo-cta:focus-visible,
.promo-dot:focus-visible {
  outline: var(--focus-ring);
  outline-offset: 2px;
}
.promo-dots {
  position: absolute;
  left: 50%;
  bottom: 8px;
  display: flex;
  gap: 6px;
  transform: translateX(-50%);
}
.promo-dot {
  width: 8px;
  height: 8px;
  padding: 0;
  border: 0;
  border-radius: var(--radius-pill);
  background: var(--promo-ink);
  opacity: 0.25;
  transition:
    width 0.25s ease,
    opacity 0.25s ease;
}
/* The visible dot is small; the hit area is enlarged without moving the layout. */
.promo-dot::after {
  content: '';
  position: absolute;
  inset: -10px -6px;
}
.promo-dot {
  position: relative;
}
.promo-dot.is-active {
  width: 22px;
  opacity: 0.85;
}
/* The middle only shows where the banner is wide enough to leave a gap; items that do not fit on the one row
   wrap out of sight. */
.promo-extra {
  display: none;
}
@media (min-width: 1200px) {
  .home-promo {
    grid-template-columns: auto minmax(0, 30rem) minmax(0, 1fr) auto;
  }
  .promo-extra {
    position: relative;
    display: flex;
    flex-wrap: wrap;
    align-content: flex-start;
    align-items: center;
    align-self: center;
    justify-content: center;
    gap: 0 0.6rem;
    /* One row tall: whatever wraps is out of sight. */
    height: 58px;
    overflow: hidden;
  }
}
.promo-extra-label {
  display: grid;
  width: 4.6rem;
  height: 58px;
  align-content: center;
  margin: 0;
  color: var(--muted);
  font-size: 0.72rem;
  font-weight: 800;
  line-height: 1.25;
  text-align: right;
}
.promo-more {
  display: grid;
  grid-template-columns: 44px minmax(0, 1fr);
  align-items: center;
  gap: 0.55rem;
  width: 12.5rem;
  height: 58px;
  padding: 6px 0.7rem 6px 6px;
  border: 1px solid var(--border);
  border-radius: var(--radius-md);
  background: var(--surface);
  color: var(--text);
  text-decoration: none;
  transition:
    border-color 0.2s ease,
    transform 0.2s ease;
}
.promo-more:hover {
  border-color: var(--primary);
  color: var(--text);
  transform: translateY(-2px);
}
.promo-more:focus-visible {
  outline: var(--focus-ring);
  outline-offset: 2px;
}
.promo-more :deep(img) {
  width: 44px;
  height: 44px;
  border-radius: 9px;
  object-fit: cover;
}
.promo-more-body {
  display: grid;
  min-width: 0;
}
.promo-more-name {
  overflow: hidden;
  font-size: 0.8rem;
  font-weight: 700;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.promo-more-price {
  color: var(--price);
  font-size: 0.85rem;
  font-weight: 800;
}
.promo-point {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  width: 12.5rem;
  height: 52px;
  margin: 3px 0;
  padding: 0 0.75rem 0 0.4rem;
  border-radius: var(--radius-pill);
  background: color-mix(in srgb, var(--surface) 72%, transparent);
  color: var(--promo-ink);
  font-size: 0.8rem;
  font-weight: 700;
  line-height: 1.25;
}
.promo-point-icon {
  display: grid;
  flex: none;
  place-items: center;
  width: 36px;
  height: 36px;
  border-radius: 50%;
  background: var(--promo-accent);
  color: var(--surface);
}
@media (max-width: 767px) {
  .home-promo {
    grid-template-columns: auto minmax(0, 1fr);
    padding: var(--space-3) var(--space-4) var(--space-5);
  }
  .promo-icon {
    width: 48px;
    height: 48px;
    border-radius: 14px;
  }
  .promo-text {
    display: none;
  }
  .promo-cta {
    grid-column: 1 / -1;
    justify-self: start;
  }
}
@media (prefers-reduced-motion: reduce) {
  .home-promo,
  .promo-dot,
  .promo-more {
    transition: none;
  }
}
</style>
