import { mount, flushPromises } from '@vue/test-utils'
import { createMemoryHistory, createRouter } from 'vue-router'
import { createPinia } from 'pinia'
import api from '../api/axios'
import ProShopBadge from '../components/ui/ProShopBadge.vue'
import ProShopPanel from '../components/seller/ProShopPanel.vue'
import ProductFilters from '../components/ProductFilters.vue'
import ShopsView from '../views/ShopsView.vue'
import AdminContentView from '../views/AdminContentView.vue'
import { mallTierLabel, serviceLabel } from '../composables/servicePresentation'

const mall = (code, tier, days, price) => ({
  id: code,
  code,
  name: `${mallTierLabel(tier)} ${days} ngày`,
  type: 'PRO_SHOP',
  mall_tier: tier,
  price,
  duration_days: days,
  bump_count: null,
  free_bumps_per_month: { BRONZE: 5, SILVER: 15, GOLD: 30 }[tier],
  benefits: '',
  is_active: true,
  sort_order: 60,
  updated_at: new Date().toISOString(),
})
const packages = [
  mall('PRO_30', 'BRONZE', 30, '199000.00'),
  mall('MALL_SILVER_30', 'SILVER', 30, '399000.00'),
  mall('MALL_GOLD_30', 'GOLD', 30, '699000.00'),
]
async function open(component, path = '/', props = {}) {
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:p(.*)*', component: { template: '<div />' } }] })
  await router.push(path)
  const wrapper = mount(component, { props, global: { plugins: [router, createPinia()] } })
  await flushPromises()
  return wrapper
}
beforeEach(() => vi.restoreAllMocks())

it('names each Mall tier on its badge, a shop with no tier being Mall Đồng', () => {
  expect(mount(ProShopBadge, { props: { tier: 'GOLD' } }).text()).toBe('Mall Vàng')
  expect(mount(ProShopBadge, { props: { tier: 'SILVER' } }).attributes('data-mall-tier')).toBe('SILVER')
  expect(mount(ProShopBadge).text()).toBe('Mall Đồng')
  // On a product card only "Mall" shows; the tier is in the colour and read to screen readers.
  const compact = mount(ProShopBadge, { props: { tier: 'GOLD', compact: true } })
  expect(compact.classes()).toContain('tier-gold')
  expect(compact.get('.visually-hidden').text().trim()).toBe('Vàng')
  expect(serviceLabel({ type: 'PRO_SHOP', mall_tier: 'SILVER' })).toBe('Mall Bạc')
  expect(serviceLabel({ type: 'BUMP' })).toBe('Đẩy tin')
})

it('groups the Mall packages by tier and offers renewing the running tier or moving up', async () => {
  const shop = { id: '1', is_pro: true, mall_tier: 'SILVER', cover_url: null, introduction: '' }
  const wrapper = await open(ProShopPanel, '/', { shop, packages })
  expect(wrapper.findAll('[data-mall-group]').map((group) => group.attributes('data-mall-group'))).toEqual(['BRONZE', 'SILVER', 'GOLD'])
  expect(wrapper.get('.workspace-panel-heading [data-pro-shop]').text()).toBe('Mall Bạc')
  expect(wrapper.get('[data-package="MALL_SILVER_30"] [data-pay-pro]').text()).toContain('Gia hạn 30 ngày:')
  expect(wrapper.get('[data-package="MALL_GOLD_30"] [data-pay-pro]').text()).toContain('Nâng hạng:')
  expect(wrapper.get('[data-package="PRO_30"] [data-pay-pro]').text()).not.toContain('Gia hạn')
  expect(wrapper.get('[data-package="MALL_GOLD_30"] [data-package-free-bumps]').text()).toContain('30 lượt')
  expect(wrapper.get('[data-mall-rules]').text()).toContain('chạy tiếp phần ngày còn lại')
  await wrapper.get('[data-package="MALL_GOLD_30"] [data-pay-pro]').trigger('click')
  expect(wrapper.emitted('buy')[0][0].item.code).toBe('MALL_GOLD_30')
})

it('filters the listings by Mall shops and by trusted shops', async () => {
  const filters = { category: '', condition: '', shop: '', min_price: '', max_price: '', has_video: '', mall: '', trusted: '', sale_type: '' }
  const wrapper = mount(ProductFilters, { props: { modelValue: filters, categories: [], shops: [], errors: {} } })
  await wrapper.get('select[name="mall"]').setValue('1')
  expect(wrapper.emitted('update:modelValue').at(-1)[0]).toMatchObject({ mall: '1' })
  await wrapper.get('select[name="trusted"]').setValue('1')
  expect(wrapper.emitted('update:modelValue').at(-1)[0]).toMatchObject({ trusted: '1' })
})

it('filters the shop list by Mall and trusted, and shows both badges', async () => {
  const get = vi.spyOn(api, 'get').mockResolvedValue({
    data: { data: [{ id: '1', name: 'Tiệm', slug: 'tiem', is_pro: true, mall_tier: 'GOLD', is_trusted: true }], meta: { total: 1, last_page: 1 } },
  })
  const wrapper = await open(ShopsView, '/shops')
  expect(wrapper.get('[data-pro-shop]').text()).toBe('Mall Vàng')
  expect(wrapper.find('[data-trusted-shop]').exists()).toBe(true)
  await wrapper.get('[data-filter-mall]').setValue(true)
  await flushPromises()
  expect(get.mock.calls.at(-1)[1].params).toMatchObject({ mall: 1 })
  expect(get.mock.calls.at(-1)[1].params.trusted).toBeUndefined()
  await wrapper.get('[data-filter-trusted]').setValue(true)
  await flushPromises()
  expect(get.mock.calls.at(-1)[1].params).toMatchObject({ mall: 1, trusted: 1 })
})

it('lets the admin set the Mall tier of a Mall package', async () => {
  const sent = []
  vi.spyOn(api, 'get').mockImplementation(async (url) => ({ data: { data: url.endsWith('admin/content/packages') ? packages : [] } }))
  vi.spyOn(api, 'request').mockImplementation(async (config) => {
    sent.push(config)
    return { data: { data: {} } }
  })
  const wrapper = await open(AdminContentView, '/admin/content')
  expect(wrapper.get('[data-package="MALL_GOLD_30"]').text()).toContain('Mall Vàng')
  await wrapper.get('[data-package="MALL_SILVER_30"] button').trigger('click')
  expect(wrapper.get('[data-package-tier]').element.value).toBe('SILVER')
  await wrapper.get('[data-package-tier]').setValue('GOLD')
  await wrapper.get('[data-package-form]').trigger('submit')
  await flushPromises()
  const call = sent.find((config) => config.url.endsWith('admin/content/packages/MALL_SILVER_30'))
  expect(call.data).toMatchObject({ mall_tier: 'GOLD', free_bumps_per_month: 15 })
})
