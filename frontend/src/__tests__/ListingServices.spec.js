import { mount, flushPromises } from '@vue/test-utils'
import { createMemoryHistory, createRouter } from 'vue-router'
import { createPinia } from 'pinia'
import api from '../api/axios'
import ProductCard from '../components/ProductCard.vue'
import ProductsView from '../views/ProductsView.vue'
import SellerServicesView from '../views/SellerServicesView.vue'
import ShopView from '../views/ShopView.vue'
import { boostSchedule, boostState, packageLength } from '../composables/servicePresentation'
import { safeNotificationTarget } from '../composables/useNotifications'

const product = (id, over = {}) => ({
  id: String(id),
  name: `Món ${id}`,
  slug: `mon-${id}`,
  price: '100000.00',
  condition: 'GOOD',
  status: 'ACTIVE',
  stock_quantity: 1,
  images: [],
  shop: { id: '1', name: 'Tiệm', slug: 'tiem', is_trusted: false, is_pro: false },
  ...over,
})
const packages = [
  { id: '1', code: 'BUMP_3', name: 'Gói đẩy 3 lần', type: 'BUMP', price: '25000.00', duration_days: 3, bump_count: 3, benefits: 'Lên đầu danh mục\nTự đẩy lại' },
  { id: '2', code: 'PRO_30', name: 'Cửa hàng Pro 30 ngày', type: 'PRO_SHOP', price: '199000.00', duration_days: 30, bump_count: null, free_bumps_per_month: 5, benefits: 'Ảnh bìa' },
  { id: '3', code: 'AUCTION_1', name: 'Thêm 1 phiên đấu giá', type: 'AUCTION', price: '20000.00', duration_days: 30, bump_count: null, benefits: 'Mở thêm 1 phiên' },
]
const overview = (over = {}) => ({
  refusal: null,
  shop: { id: '1', name: 'Tiệm', slug: 'tiem', is_pro: false, cover_url: null, introduction: null },
  boosts: [],
  purchases: [],
  ...over,
})
let services, posted
const respond = (url) => {
  if (url.endsWith('seller/services/packages')) return packages
  if (url.endsWith('seller/services/report')) return { days: 30, listings: [{ id: '5', name: 'Món 5', status: 'ACTIVE', views: 12, clicks: 4 }, { id: '6', name: 'Món 6', status: 'HIDDEN', views: 0, clicks: 0 }] }
  if (url.endsWith('seller/services')) return services
  if (url.endsWith('seller/products')) return [product(5), product(6)]
  return []
}
async function view(component, path = '/seller/services') {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/shops/:slug', component },
      { path: '/:p(.*)*', component: { template: '<div />' } },
    ],
  })
  await router.push(path)
  const wrapper = mount(component, { global: { plugins: [router, createPinia()] } })
  await flushPromises()
  return { wrapper, router }
}
beforeEach(() => {
  vi.restoreAllMocks()
  services = overview()
  posted = []
  vi.spyOn(api, 'get').mockImplementation(async (url) => ({ data: { data: respond(url), meta: { total: 2, last_page: 1, current_page: 1 } } }))
  vi.spyOn(api, 'post').mockResolvedValue({ data: {} })
  vi.spyOn(api, 'request').mockImplementation(async (request) => {
    posted.push(request)
    return { data: { data: { id: '9', status: 'PENDING', package: packages[0], order_url: 'https://sbgateway.zalopay.vn/pay' } } }
  })
})

it('labels paid listings on the card and frames a highlighted one', async () => {
  const card = async (over) => {
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:p(.*)*', component: { template: '<div />' } }] })
    return mount(ProductCard, { props: { product: product(1, over) }, global: { plugins: [router, createPinia()] } })
  }
  const plain = await card({ is_priority: false, is_highlighted: false })
  expect(plain.find('.product-card-paid').exists()).toBe(false)
  expect(plain.classes()).not.toContain('is-highlighted')
  const priority = await card({ is_priority: true })
  expect(priority.get('[data-priority]').text()).toBe('Ưu tiên')
  const highlighted = await card({ is_highlighted: true, shop: { ...product(1).shop, is_pro: true } })
  expect(highlighted.get('[data-highlighted]').text()).toBe('Nổi bật')
  expect(highlighted.classes()).toContain('is-highlighted')
  expect(highlighted.get('[data-pro-shop]').text()).toContain('Mall')
})

it('counts a press on the card without waiting for the answer', async () => {
  api.post.mockRejectedValue(new Error('offline'))
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:p(.*)*', component: { template: '<div />' } }] })
  const wrapper = mount(ProductCard, { props: { product: product(7) }, global: { plugins: [router, createPinia()] } })
  await wrapper.get('h2 a').trigger('click')
  await flushPromises()
  expect(api.post).toHaveBeenCalledWith('/api/v1/products/7/click')
})

it('shows priority listings in their own area, before the others', async () => {
  api.get.mockImplementation(async (url) => ({
    data: { data: url.endsWith('/products') ? [product(3, { is_priority: true }), product(1), product(2)] : [], meta: { total: 3, last_page: 1, current_page: 1 } },
  }))
  const { wrapper } = await view(ProductsView, '/products')
  const area = wrapper.get('.products-priority')
  expect(area.get('h2').text()).toBe('Tin ưu tiên')
  expect(area.text()).toContain('trả phí')
  expect(area.findAll('[data-product]').map((row) => row.attributes('data-product'))).toEqual(['3'])
  expect(wrapper.findAll('[data-product]').map((row) => row.attributes('data-product'))).toEqual(['3', '1', '2'])
  expect(wrapper.get('.products-rest').text()).toBe('Tất cả tin')
})

it('buys a package for a listing at the price shown and opens ZaloPay', async () => {
  const open = vi.spyOn(window, 'open').mockReturnValue(null)
  const assign = vi.fn()
  vi.stubGlobal('location', { ...window.location, assign })
  const { wrapper } = await view(SellerServicesView)
  expect(wrapper.get('[data-pay]').attributes('disabled')).toBeDefined()
  await wrapper.get('[data-listing="6"] input').setValue(true)
  await wrapper.get('[data-package="BUMP_3"] input').setValue(true)
  expect(wrapper.get('[data-pay]').text()).toContain('25.000')
  await wrapper.get('[data-service-picker]').trigger('submit')
  await flushPromises()
  expect(posted[0]).toMatchObject({ method: 'post', url: '/api/v1/seller/services/purchases', data: { service_package_id: '1', product_id: '6', expected_price: '25000.00' } })
  expect(open).toHaveBeenCalled()
  expect(assign).toHaveBeenCalledWith('https://sbgateway.zalopay.vn/pay')
  vi.unstubAllGlobals()
})

it('chooses the listing named in the address and keeps the Pro package apart', async () => {
  const { wrapper } = await view(SellerServicesView, '/seller/services?product=5')
  expect(wrapper.get('[data-listing="5"] input').element.checked).toBe(true)
  expect(wrapper.find('[data-service-picker] [data-package="PRO_30"]').exists()).toBe(false)
  // The Pro shop has a tab of its own.
  expect(wrapper.find('[data-pro-panel]').exists()).toBe(false)
  const pro = (await view(SellerServicesView, '/seller/services/pro')).wrapper
  await pro.get('[data-pro-panel] [data-pay-pro]').trigger('click')
  await flushPromises()
  expect(posted[0].data).toMatchObject({ service_package_id: '2', product_id: null })
})

it('says why a sanctioned shop cannot buy, and shows the reason the server gives', async () => {
  services = overview({ refusal: 'Gian hàng đang bị chế tài nên chưa mua được dịch vụ.' })
  const { wrapper } = await view(SellerServicesView, '/seller/services/pro')
  expect(wrapper.get('[data-refusal]').text()).toContain('chế tài')
  expect(wrapper.get('[data-pay-pro]').attributes('disabled')).toBeDefined()
  services = overview()
  const other = (await view(SellerServicesView, '/seller/services?product=5')).wrapper
  api.request.mockRejectedValue({ response: { status: 409, data: { message: 'Giá gói dịch vụ vừa thay đổi. Vui lòng tải lại.' } } })
  await other.get('[data-package="BUMP_3"] input').setValue(true)
  await other.get('[data-service-picker]').trigger('submit')
  await flushPromises()
  expect(other.text()).toContain('Giá gói dịch vụ vừa thay đổi')
})

it('asks for the result after coming back from ZaloPay and tells it', async () => {
  api.request.mockResolvedValue({ data: { data: { id: '9', status: 'PAID', package: packages[0] } } })
  const { wrapper, router } = await view(SellerServicesView, '/seller/services?purchase=9?amount=25000')
  expect(api.request).toHaveBeenCalledWith(expect.objectContaining({ url: '/api/v1/seller/services/purchases/9/query' }))
  expect(wrapper.text()).toContain('Đã thanh toán “Gói đẩy 3 lần”')
  expect(router.currentRoute.value.query.purchase).toBeUndefined()
})

it('lists running services with their bumps and figures, and the purchases as they were bought', async () => {
  const boost = { id: '3', type: 'BUMP', name: 'Gói đẩy 3 lần', status: 'ACTIVE', product: { id: '5', name: 'Món 5', slug: 'mon-5' }, starts_at: '2026-01-01T00:00:00Z', ends_at: null, bump_count: 3, remaining_bumps: 2, next_bump_at: '2099-01-01T00:00:00Z', effect: { before: { views: 2.5, clicks: 1 }, during: null } }
  services = overview({
    boosts: [boost, { ...boost, id: '4', status: 'EXPIRED', remaining_bumps: 0, next_bump_at: null }],
    purchases: [{ id: '8', status: 'PAID', amount: '25000.00', package: { name: 'Tên lúc mua' }, product: { name: 'Món 5' }, order_url: null, created_at: '2026-01-01T00:00:00Z' }],
  })
  const { wrapper } = await view(SellerServicesView)
  const row = wrapper.get('.service-rows [data-boost="3"]').text()
  expect(row).toContain('Đã đẩy 1/3 lần, lần kế tiếp')
  expect(row).toContain('2,5 lượt xem, 1 lượt nhấp mỗi ngày')
  expect(row).toContain('Chưa có số liệu')
  expect(wrapper.get('[data-ended]').text()).toContain('Đã đẩy 3/3 lần')
  expect(wrapper.find('[data-purchases]').exists()).toBe(false)
  const history = (await view(SellerServicesView, '/seller/services/history')).wrapper
  expect(history.get('[data-purchase="8"]').text()).toContain('Tên lúc mua')
  expect(history.find('[data-service-picker]').exists()).toBe(false)
})

it('lets a Pro shop edit its page and see the figures of each listing', async () => {
  services = overview({ shop: { ...overview().shop, is_pro: true, introduction: 'Cũ', cover_url: 'http://x/a.jpg' } })
  const report = (await view(SellerServicesView, '/seller/services/report')).wrapper
  expect(report.get('[data-report]').text()).toContain('12')
  const { wrapper } = await view(SellerServicesView, '/seller/services/pro')
  expect(wrapper.find('[data-report]').exists()).toBe(false)
  api.request.mockResolvedValue({ data: { data: { introduction: 'Mới', cover_url: null } } })
  await wrapper.get('#pro-introduction').setValue('Mới')
  await wrapper.get('[data-pro-panel] form').trigger('submit')
  await flushPromises()
  expect(api.request).toHaveBeenCalledWith(expect.objectContaining({ method: 'patch', url: '/api/v1/seller/services/introduction', data: { introduction: 'Mới' } }))
  await wrapper.get('[data-cover-remove]').trigger('click')
  await flushPromises()
  expect(wrapper.find('.pro-cover').exists()).toBe(false)
})

it('shows the cover, the label and the introduction on a Pro shop page', async () => {
  api.get.mockImplementation(async (url) => ({
    data: { data: url.endsWith('/shops/tiem') ? { id: '1', name: 'Tiệm', slug: 'tiem', is_pro: true, cover_url: 'http://x/a.jpg', introduction: 'Giao trong ngày' } : [], meta: { total: 0, last_page: 1 }, summary: null },
  }))
  const { wrapper } = await view(ShopView, '/shops/tiem')
  expect(wrapper.get('[data-shop-cover]').attributes('src')).toBe('http://x/a.jpg')
  expect(wrapper.get('[data-pro-shop]').text()).toBe('Mall Đồng')
  expect(wrapper.get('[data-shop-introduction]').text()).toBe('Giao trong ngày')
})

it('gives a Pro shop its free bumps of the month, one listing at a time', async () => {
  services = overview({ shop: { ...overview().shop, is_pro: true, free_bumps: { month: '2026-12', allowance: 5, used: 3, left: 2 } } })
  const pro = (await view(SellerServicesView, '/seller/services/pro')).wrapper
  expect(pro.get('[data-package="PRO_30"] [data-package-free-bumps]').text()).toBe('Kèm 5 lượt đẩy tin miễn phí mỗi tháng')
  const { wrapper } = await view(SellerServicesView, '/seller/services/report')
  expect(wrapper.get('[data-free-bumps]').text()).toContain('còn 2/5')
  expect(wrapper.get('[data-free-bumps]').text()).toContain('không cộng dồn')
  // Only a listing on sale can be bumped.
  expect(wrapper.find('[data-free-bump="6"]').exists()).toBe(false)
  api.request.mockResolvedValue({ data: { data: { free_bumps: { month: '2026-12', allowance: 5, used: 4, left: 1 } } } })
  await wrapper.get('[data-free-bump="5"]').trigger('click')
  await flushPromises()
  expect(api.request).toHaveBeenCalledWith(expect.objectContaining({ method: 'post', url: '/api/v1/seller/services/free-bump', data: { product_id: 5 } }))
  expect(wrapper.get('[data-free-bumps]').text()).toContain('còn 1/5')
  expect(wrapper.text()).toContain('Đã đẩy tin “Món 5” lên đầu.')
})

it('shows a refund on the service and in the purchases', async () => {
  services = overview({
    boosts: [{ id: '3', type: 'PRIORITY', name: 'Tin Ưu Tiên 3 ngày', status: 'EXPIRED', refund_status: 'DONE', product: product(5), starts_at: '2026-01-10T00:00:00Z', ends_at: '2026-01-10T00:00:00Z' }],
    purchases: [
      { id: '7', status: 'REFUNDED', amount: '30000.00', package: packages[0], product: product(5), created_at: '2026-01-10T00:00:00Z', refund: { status: 'DONE' } },
      { id: '8', status: 'PAID', amount: '60000.00', package: packages[0], product: product(5), created_at: '2026-01-10T00:00:00Z', refund: { status: 'FAILED' } },
    ],
  })
  const { wrapper } = await view(SellerServicesView)
  expect(wrapper.get('[data-ended]').text()).toContain('hoàn tiền')
  const history = (await view(SellerServicesView, '/seller/services/history')).wrapper
  expect(history.get('[data-purchase="7"]').text()).toContain('Đã hoàn tiền')
  expect(history.get('[data-purchase="8"]').text()).toContain('Đang hoàn tiền')
  expect(boostState({ refund_status: 'PENDING', status: 'EXPIRED' }).label).toBe('Đang hoàn tiền')
})

it('splits the services into four tabs, each at its own address, and keeps the report for Pro shops', async () => {
  const { wrapper, router } = await view(SellerServicesView)
  const links = wrapper.findAll('[data-service-tabs] a')
  expect(links.map((link) => [link.text(), link.attributes('href')])).toEqual([
    ['Mua dịch vụ', '/seller/services'],
    ['Gian hàng Mall', '/seller/services/pro'],
    ['Hiệu quả tin', '/seller/services/report'],
    ['Lịch sử mua', '/seller/services/history'],
  ])
  expect(wrapper.get('[data-service-tab="buy"]').attributes('aria-current')).toBe('page')
  expect(wrapper.find('[data-service-picker]').exists()).toBe(true)
  // The same page goes on: a payment being followed is not lost when the tab changes.
  await router.push('/seller/services/report')
  await flushPromises()
  expect(wrapper.get('[data-service-tab="report"]').attributes('aria-current')).toBe('page')
  expect(wrapper.find('[data-service-picker]').exists()).toBe(false)
  expect(wrapper.get('[data-pro-report-locked]').text()).toContain('Dành cho Gian hàng Mall')
  expect(wrapper.get('[data-pro-report-locked] a').attributes('href')).toBe('/seller/services/pro')
  expect(api.get.mock.calls.some(([url]) => url.endsWith('seller/services/report'))).toBe(false)
})

it('shows the credits to open an auction and buys one more, apart from the listing services', async () => {
  services = overview({ shop: { ...overview().shop, auction_credits: { month: '2026-12', free_left: 0, paid_left: 1, paid_expires_at: '2027-01-09T03:00:00Z' } } })
  const { wrapper } = await view(SellerServicesView, '/seller/services?package=AUCTION_1')
  expect(wrapper.get('[data-auction-credits]').text()).toContain('Tháng này đã dùng lượt miễn phí')
  expect(wrapper.get('[data-auction-credits]').text()).toContain('còn 1 lượt đã mua')
  expect(wrapper.get('[data-auction-credits-panel] [data-package="AUCTION_1"]').classes()).toContain('is-wanted')
  // Not among the packages bought for a listing.
  expect(wrapper.findAll('[data-auction-credits-panel] [data-package]')).toHaveLength(1)
  await wrapper.get('[data-pay-auction-credit]').trigger('click')
  await flushPromises()
  expect(posted[0]).toMatchObject({ method: 'post', url: '/api/v1/seller/services/purchases', data: { service_package_id: '3', product_id: null, expected_price: '20000.00' } })
  expect(packageLength(packages[2])).toBe('1 phiên, dùng trong 30 ngày')
})

it('words the state of a service', () => {
  const now = Date.parse('2026-01-10T00:00:00Z')
  const timed = { type: 'PRIORITY', status: 'ACTIVE', starts_at: '2026-01-11T00:00:00Z', ends_at: '2026-01-14T00:00:00Z' }
  expect(boostState(timed, now).label).toBe('Chờ tới lượt')
  expect(boostState({ ...timed, starts_at: '2026-01-09T00:00:00Z' }, now).label).toBe('Đang chạy')
  expect(boostState({ ...timed, status: 'PAUSED' }, now).label).toBe('Tạm dừng')
  expect(boostSchedule({ ...timed, status: 'PAUSED' }, now)).toContain('thời gian còn lại')
  expect(packageLength(packages[0])).toBe('3 lần trong 3 ngày')
  expect(packageLength(packages[1])).toBe('30 ngày')
  expect(safeNotificationTarget('/seller/services')).toBe('/seller/services')
})
