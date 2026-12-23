import { mount, flushPromises } from '@vue/test-utils'
import { createPinia } from 'pinia'
import { createRouter, createMemoryHistory } from 'vue-router'
import api from '../api/axios'
import { useAuthStore } from '../stores/auth'
import { refreshSiteContent } from '../composables/useSiteContent'
import HomePromoBanner from '../components/home/HomePromoBanner.vue'

const motion = vi.hoisted(() => ({ from: vi.fn(), fromTo: vi.fn(), to: vi.fn(() => Promise.resolve()), revert: vi.fn(), reduced: false, cleanup: null }))
vi.mock('gsap', () => ({
  gsap: {
    context: (build) => {
      build()
      return { revert: motion.revert }
    },
    // Like the real gsap.matchMedia: the callback runs only when the query matches.
    matchMedia: () => ({
      add: (query, build) => {
        if (!motion.reduced) motion.cleanup = build()
      },
    }),
    from: motion.from,
    fromTo: motion.fromTo,
    to: motion.to,
  },
}))

// The three slides home_slides starts with (administrators edit them at /admin/content).
const point = (icon, text) => ({ icon, text })
const SLIDES = [
  { id: '1', eyebrow: 'Đăng tin miễn phí', title: 'Đăng là hiện ngay, không chờ duyệt', text: 'Chụp ảnh, đặt giá, bấm Đăng bán: người mua gần bạn thấy liền.', icon: 'upload', tone: 'band',
    points: [point('image', 'Chụp ảnh món đồ'), point('tag', 'Đặt giá bạn muốn'), point('bolt', 'Bấm Đăng bán là hiện ngay')], cta: 'Đăng tin', link: '/?quick-listing=1' },
  { id: '2', eyebrow: 'Sàn đấu giá', title: 'Phiên đấu giá đang chạy, trả giá trực tiếp', text: 'Giá cập nhật theo thời gian thực; thắng phiên thì đặt hàng, trả tiền khi nhận.', icon: 'gavel', tone: 'auction',
    points: [point('clock', 'Giá cập nhật theo thời gian thực')], cta: 'Vào sàn đấu giá', link: '/auctions' },
  { id: '3', eyebrow: 'Mua bán an toàn', title: 'Đặt hàng qua giỏ, trả tiền khi nhận hàng', text: 'Không chuyển khoản trước cho người bán.', icon: 'shield', tone: 'primary',
    points: [], cta: 'Xem tin mới', link: '/products?sort=newest' },
]
let slides = SLIDES
const wrappers = []
async function setup({ user = null, products = [] } = {}) {
  vi.spyOn(api, 'get').mockImplementation(async (url) => (url === '/api/v1/content/site' ? { data: { data: { announcement: null, slides, passi: [] } } } : { data: {} }))
  refreshSiteContent()
  const pinia = createPinia(),
    auth = useAuthStore(pinia)
  auth.user = user
  auth.initialized = true
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:any(.*)', component: { template: '<div />' } }] })
  await router.push('/')
  const wrapper = mount(HomePromoBanner, { props: { products }, global: { plugins: [pinia, router] }, attachTo: document.body })
  wrappers.push(wrapper)
  await flushPromises()
  return wrapper
}
beforeEach(() => {
  for (const spy of [motion.from, motion.fromTo, motion.to, motion.revert]) spy.mockClear()
  motion.reduced = false
  slides = SLIDES
})
afterEach(() => {
  for (const wrapper of wrappers.splice(0)) wrapper.unmount()
  vi.unstubAllGlobals()
  vi.useRealTimers()
  api.get.mockRestore?.()
})

it('without matchMedia it is a plain banner: the administrators\' slides, dots to switch, no animation', async () => {
  const wrapper = await setup()
  expect(wrapper.get('[data-promo]').attributes('aria-roledescription')).toBe('carousel')
  expect(wrapper.get('[data-slide]').attributes('data-slide')).toBe('slide-1')
  expect(wrapper.findAll('[data-promo-point]').map((point) => point.text())).toEqual([
    'Chụp ảnh món đồ',
    'Đặt giá bạn muốn',
    'Bấm Đăng bán là hiện ngay',
  ])
  expect(wrapper.find('[data-promo-more]').exists()).toBe(false)
  expect(wrapper.text()).toContain('Đăng là hiện ngay, không chờ duyệt')
  // A guest who wants to post signs in first and comes back to the quick listing.
  expect(wrapper.get('[data-promo-cta]').attributes('href')).toBe('/login?redirect=/?quick-listing=1')
  const dots = wrapper.findAll('.promo-dot')
  expect(dots).toHaveLength(3)
  expect(dots[0].attributes('aria-current')).toBe('true')
  await dots[1].trigger('click')
  expect(wrapper.get('[data-slide]').attributes('data-slide')).toBe('slide-2')
  expect(wrapper.get('[data-promo-cta]').attributes('href')).toBe('/auctions')
  expect(wrapper.findAll('.promo-dot')[1].attributes('aria-current')).toBe('true')
  await wrapper.findAll('.promo-dot')[2].trigger('click')
  expect(wrapper.get('[data-promo-cta]').attributes('href')).toBe('/products?sort=newest')
  expect(motion.from).not.toHaveBeenCalled()
})

it('a signed-in user posts straight from the banner', async () => {
  const wrapper = await setup({ user: { id: '1', name: 'Lan', role: 'USER', status: 'ACTIVE' } })
  expect(wrapper.get('[data-promo-cta]').attributes('href')).toBe('/?quick-listing=1')
})

it('with motion allowed GSAP animates it in and it moves on by itself, pausing on hover; reduce motion stops all that', async () => {
  vi.useFakeTimers()
  vi.stubGlobal('matchMedia', () => ({ matches: true }))
  const wrapper = await setup()
  await flushPromises()
  expect(motion.from).toHaveBeenCalled()
  expect(motion.to).toHaveBeenCalledWith(expect.anything(), expect.objectContaining({ repeat: -1, yoyo: true }))
  await vi.advanceTimersByTimeAsync(5000)
  await flushPromises()
  expect(wrapper.get('[data-slide]').attributes('data-slide')).toBe('slide-2')
  await wrapper.get('[data-promo]').trigger('mouseenter')
  await vi.advanceTimersByTimeAsync(10000)
  expect(wrapper.get('[data-slide]').attributes('data-slide')).toBe('slide-2')
  await wrapper.get('[data-promo]').trigger('mouseleave')
  await vi.advanceTimersByTimeAsync(5000)
  await flushPromises()
  expect(wrapper.get('[data-slide]').attributes('data-slide')).toBe('slide-3')
  // Choosing a message restarts the wait, so it is not replaced a moment later.
  await vi.advanceTimersByTimeAsync(4000)
  await wrapper.findAll('.promo-dot')[1].trigger('click')
  await flushPromises()
  await vi.advanceTimersByTimeAsync(4000)
  expect(wrapper.get('[data-slide]').attributes('data-slide')).toBe('slide-2')
  wrapper.unmount()
  wrappers.splice(0)
  expect(motion.revert).toHaveBeenCalled()

  motion.reduced = true
  motion.from.mockClear()
  const still = await setup()
  await vi.advanceTimersByTimeAsync(15000)
  expect(still.get('[data-slide]').attributes('data-slide')).toBe('slide-1')
  expect(motion.from).not.toHaveBeenCalled()
})

it('leaving the page while a message slides out does not throw', async () => {
  vi.stubGlobal('matchMedia', () => ({ matches: true }))
  let finish
  // Only the slide-out of the current message is left pending.
  motion.to.mockImplementation((target, vars) =>
    vars && vars.autoAlpha === 0 ? new Promise((resolve) => (finish = resolve)) : Promise.resolve(),
  )
  const wrapper = await setup()
  await flushPromises()
  motion.fromTo.mockClear()
  await wrapper.findAll('.promo-dot')[1].trigger('click')
  wrapper.unmount()
  wrappers.splice(0)
  finish()
  await flushPromises()
  expect(motion.fromTo).not.toHaveBeenCalled()
  motion.to.mockImplementation(() => Promise.resolve())
})

const listing = (id, extra = {}) => ({
  id: String(id),
  name: `Máy ảnh ${id}`,
  slug: `may-anh-${id}`,
  price: '2500000.00',
  condition: 'LIKE_NEW',
  primary_image: { url: `/img/${id}.jpg` },
  shop: { name: 'Góc Cũ', province_name: 'Hà Nội' },
  ...extra,
})

it('advertises the listings between the messages: message, two listings, message, two listings, message', async () => {
  const products = [
    listing(1, { compare_at_price: '3000000.00', discount_percent: 17 }),
    listing(2),
    listing(3, { primary_image: null }),
    listing(4),
    listing(5),
  ]
  const wrapper = await setup({ products })
  const dots = wrapper.findAll('.promo-dot')
  expect(dots.map((dot) => dot.attributes('aria-label'))).toEqual([
    'Tin nổi bật 1: Đăng tin miễn phí',
    'Tin nổi bật 2: Máy ảnh 1',
    'Tin nổi bật 3: Máy ảnh 2',
    'Tin nổi bật 4: Sàn đấu giá',
    'Tin nổi bật 5: Máy ảnh 4',
    'Tin nổi bật 6: Máy ảnh 5',
    'Tin nổi bật 7: Mua bán an toàn',
  ])
  await dots[1].trigger('click')
  expect(wrapper.get('[data-slide]').attributes('data-slide')).toBe('product-may-anh-1')
  expect(wrapper.get('[data-promo-cta]').attributes('href')).toBe('/products/may-anh-1')
  expect(wrapper.get('[data-promo-cta]').text()).toContain('Xem ngay')
  const text = wrapper.get('[data-slide]').text()
  for (const part of ['Vừa lên sàn', 'Máy ảnh 1', 'Góc Cũ · Hà Nội']) expect(text).toContain(part)
  expect(wrapper.get('.promo-price').text()).toMatch(/2\.500\.000/)
  expect(wrapper.get('.promo-compare').text()).toMatch(/3\.000\.000/)
  expect(wrapper.get('.promo-sticker').text()).toBe('-17%')
  expect(wrapper.get('.promo-icon img').attributes('src')).toBe('/img/1.jpg')
  // The middle of a wide banner offers the next new listings, each a link to its page.
  expect(wrapper.findAll('[data-promo-more]').map((link) => link.attributes('href'))).toEqual([
    '/products/may-anh-2',
    '/products/may-anh-4',
    '/products/may-anh-5',
  ])
  expect(wrapper.get('[data-promo-more]').text()).toContain('Máy ảnh 2')
  expect(wrapper.find('[data-promo-point]').exists()).toBe(false)
  // Without a discount there is no struck-out price and no sticker.
  await dots[2].trigger('click')
  expect(wrapper.find('.promo-compare').exists()).toBe(false)
  expect(wrapper.find('.promo-sticker').exists()).toBe(false)
})

it('a slide may open an address outside the site in a new tab, and with no slide and no listing there is no banner', async () => {
  slides = [{ ...SLIDES[1], link: 'https://example.com/tet' }]
  const wrapper = await setup()
  const cta = wrapper.get('[data-promo-cta]')
  expect(cta.element.tagName).toBe('A')
  expect(cta.attributes('href')).toBe('https://example.com/tet')
  expect(cta.attributes('target')).toBe('_blank')
  slides = []
  expect((await setup()).find('[data-promo]').exists()).toBe(false)
})

it('listings arriving later do not move the slide being read', async () => {
  const wrapper = await setup()
  await wrapper.findAll('.promo-dot')[1].trigger('click')
  expect(wrapper.get('[data-slide]').attributes('data-slide')).toBe('slide-2')
  await wrapper.setProps({ products: [listing(1), listing(2)] })
  expect(wrapper.get('[data-slide]').attributes('data-slide')).toBe('slide-2')
  expect(wrapper.findAll('.promo-dot')[3].attributes('aria-current')).toBe('true')
})
