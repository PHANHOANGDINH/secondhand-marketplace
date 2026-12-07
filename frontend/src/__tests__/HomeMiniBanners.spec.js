import { expect, it } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'
import { useAuthStore } from '../stores/auth'
import HomeMiniBanners from '../components/home/HomeMiniBanners.vue'

async function open(user = null) {
  const pinia = createPinia()
  const auth = useAuthStore(pinia)
  auth.user = user ? { id: user, name: 'Người dùng', role: 'USER', status: 'ACTIVE' } : null
  auth.initialized = true
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/:pathMatch(.*)*', component: { template: '<div />' } }],
  })
  await router.push('/')
  await router.isReady()
  const wrapper = mount(HomeMiniBanners, { global: { plugins: [pinia, router] } })
  await flushPromises()
  return wrapper
}
const links = (wrapper) =>
  Object.fromEntries(
    wrapper
      .findAll('[data-mini-banner]')
      .map((a) => [a.attributes('data-mini-banner'), a.attributes('href')]),
  )

it('shows four labelled shortcuts to real features', async () => {
  const wrapper = await open()
  expect(wrapper.get('[data-mini-banners]').attributes('aria-label')).toBe('Lối tắt nổi bật')
  expect(wrapper.findAll('[data-mini-banner] strong').map((s) => s.text())).toEqual([
    'Kho voucher',
    'Xem video sản phẩm',
    'Trả giá với người bán',
    'Gian hàng',
  ])
  // Each is a small feature banner: label, title, one line, a call to action and a drawing kept from readers.
  expect(wrapper.findAll('.mini-eyebrow').map((s) => s.text())).toEqual([
    'Ưu đãi',
    'Video thật',
    'Thương lượng',
    'Người bán',
  ])
  expect(wrapper.findAll('.mini-cta')).toHaveLength(4)
  for (const art of wrapper.findAll('.mini-art')) expect(art.attributes('aria-hidden')).toBe('true')
  expect(wrapper.findAll('.mini-art')).toHaveLength(4)
  expect(links(wrapper)).toMatchObject({
    videos: '/?discovery=video#home-discovery',
    offers: '/products?sort=newest',
    shops: '/shops',
  })
})

it('the voucher wallet sends guests to sign in first and members straight there', async () => {
  expect(links(await open()).vouchers).toBe('/login?redirect=/my-vouchers')
  expect(links(await open(5)).vouchers).toBe('/my-vouchers')
})
