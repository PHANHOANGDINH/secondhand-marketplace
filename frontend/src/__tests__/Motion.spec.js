import { mount, flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createRouter, createMemoryHistory } from 'vue-router'
import { defineComponent, h, withDirectives, nextTick } from 'vue'
import { readFileSync } from 'node:fs'
import AnimatedNumber from '../components/ui/AnimatedNumber.vue'
import LteSmallBox from '../components/lte/LteSmallBox.vue'
import CartLink from '../components/CartLink.vue'
import { useCartStore } from '../stores/cart'
import { vReveal } from '../directives/reveal'

const money = (v) => `${new Intl.NumberFormat('vi-VN').format(Number(v))} ₫`
const motion = (allowed) =>
  vi.fn((query) => ({ matches: query.includes('no-preference') ? allowed : !allowed }))

let frames
function fakeFrames() {
  frames = []
  vi.stubGlobal('requestAnimationFrame', (cb) => frames.push(cb))
  vi.stubGlobal('cancelAnimationFrame', () => {})
}
const runFrame = (at) => frames.splice(0).forEach((cb) => cb(at))

afterEach(() => {
  vi.unstubAllGlobals()
  vi.restoreAllMocks()
})

describe('AnimatedNumber', () => {
  it('shows the final figure at once when motion is reduced', () => {
    vi.stubGlobal('matchMedia', motion(false))
    fakeFrames()
    const w = mount(AnimatedNumber, { props: { value: '155000.00', format: money } })
    expect(w.text()).toBe('155.000 ₫')
    expect(frames).toHaveLength(0)
  })

  it('counts up from zero, tells screen readers only the final figure, and lands on it', async () => {
    vi.stubGlobal('matchMedia', motion(true))
    fakeFrames()
    vi.spyOn(performance, 'now').mockReturnValue(0)
    const w = mount(AnimatedNumber, { props: { value: '200000.00', format: money, duration: 100 } })
    runFrame(50)
    await nextTick()
    expect(w.get('[aria-hidden="true"]').text()).not.toBe('200.000 ₫')
    expect(w.get('.visually-hidden').text()).toBe('200.000 ₫')
    runFrame(100)
    await nextTick()
    expect(w.text()).toBe('200.000 ₫')
    expect(w.find('[aria-hidden="true"]').exists()).toBe(false)
  })

  it('lets a stat box count up only when it is given a format', () => {
    const w = mount(LteSmallBox, {
      props: {
        value: '-51500.00',
        format: (v) => `${Number(v) < 0 ? '−' : ''}${money(Math.abs(v))}`,
        label: 'Ký quỹ còn',
        icon: 'wallet',
      },
      global: { stubs: { RouterLink: true } },
    })
    expect(w.get('.lte-small-box-value').text()).toBe('−51.500 ₫')
    const plain = mount(LteSmallBox, {
      props: { value: '12 đơn', label: 'Đơn', icon: 'receipt' },
      global: { stubs: { RouterLink: true } },
    })
    expect(plain.get('.lte-small-box-value').text()).toBe('12 đơn')
  })
})

describe('v-reveal', () => {
  const Card = defineComponent({ render: () => withDirectives(h('article', 'Thẻ'), [[vReveal]]) })

  it('never hides anything without IntersectionObserver or with reduced motion', () => {
    vi.stubGlobal('matchMedia', motion(true))
    expect(mount(Card).classes()).not.toContain('reveal-pending')
    vi.stubGlobal('IntersectionObserver', class {})
    vi.stubGlobal('matchMedia', motion(false))
    expect(mount(Card).classes()).not.toContain('reveal-pending')
  })

  it('reveals cards one after another as they scroll into view', () => {
    let callback
    const observed = []
    vi.stubGlobal('matchMedia', motion(true))
    vi.stubGlobal(
      'IntersectionObserver',
      class {
        constructor(cb) {
          callback = cb
        }
        observe(el) {
          observed.push(el)
        }
        unobserve() {}
      },
    )
    const a = mount(Card),
      b = mount(Card)
    expect(a.classes()).toContain('reveal-pending')
    const entry = (w, top) => ({
      target: w.element,
      isIntersecting: true,
      boundingClientRect: { top, left: 0 },
    })
    callback([entry(b, 300), entry(a, 10)])
    expect(a.classes()).toContain('reveal-in')
    expect(a.element.style.getPropertyValue('--reveal-delay')).toBe('0ms')
    expect(b.element.style.getPropertyValue('--reveal-delay')).toBe('60ms')
    a.element.dispatchEvent(new Event('animationend'))
    expect(a.classes()).not.toContain('reveal-in')
    expect(a.element.style.getPropertyValue('--reveal-delay')).toBe('')
  })
})

it('bumps the cart count when an item is added, not when it first loads or goes down', async () => {
  fakeFrames()
  const pinia = createPinia()
  setActivePinia(pinia)
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/:p(.*)*', component: { template: '<div />' } }],
  })
  const w = mount(CartLink, { global: { plugins: [pinia, router] } })
  await flushPromises()
  const cart = useCartStore()
  // First figure (signed out here, so set by hand): no bump.
  cart.data = { total_quantity: 1, items: [] }
  await nextTick()
  runFrame(0)
  await nextTick()
  expect(w.get('[data-cart-count]').classes()).not.toContain('motion-bump')
  cart.data = { total_quantity: 2, items: [] }
  await nextTick()
  runFrame(0)
  await nextTick()
  expect(w.get('[data-cart-count]').classes()).toContain('motion-bump')
  await w.get('[data-cart-count]').trigger('animationend')
  cart.data = { total_quantity: 1, items: [] }
  await nextTick()
  runFrame(0)
  await nextTick()
  expect(w.get('[data-cart-count]').classes()).not.toContain('motion-bump')
})

it('keeps the new effects behind prefers-reduced-motion and leaves no transform behind', () => {
  const css = readFileSync('src/styles/motion.css', 'utf8')
  const inside = css.split('@media (prefers-reduced-motion: no-preference)')[1]
  for (const name of [
    '.reveal-pending',
    '.reveal-in',
    '.motion-enter',
    '.motion-bump',
    '.motion-pop',
    '.motion-list-enter-active',
  ]) {
    expect(inside).toContain(name)
  }
  expect(css).toMatch(/\.motion-enter \{\s*animation: [^;]+ backwards;/)
})
