import { mount, flushPromises } from '@vue/test-utils'
import { createRouter, createMemoryHistory } from 'vue-router'
import { createPinia } from 'pinia'
import api from '../api/axios'
import { domainError } from '../api/domain.api'
import ProductCard from '../components/ProductCard.vue'
import SellerFinanceView from '../views/SellerFinanceView.vue'
import AdminFinanceView from '../views/AdminFinanceView.vue'
import { formatSignedPrice, subtractPrice } from '../composables/productPresentation'

// The revenue charts draw on a canvas jsdom does not have.
vi.mock('chart.js', () => ({
  Chart: class {
    static register = vi.fn()
    constructor(canvas, config) {
      this.config = config
      this.data = config.data
      this.update = vi.fn()
      this.destroy = vi.fn()
    }
  },
  BarController: {},
  BarElement: {},
  CategoryScale: {},
  LinearScale: {},
  Tooltip: {},
}))

const router = () =>
  createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/:p(.*)*', component: { template: '<div />' } }],
  })
const month = (period, revenue, completed_orders) => ({ period, revenue, completed_orders })
const sellerData = (over = {}) => ({
  income: {
    month: month('2026-12', '750000.00', 5),
    months: [month('2026-11', '0.00', 0), month('2026-12', '750000.00', 5)],
    total: { revenue: '1250000.00', completed_orders: 7 },
  },
  purchases: [
    {
      id: '3',
      status: 'PAID',
      amount: '20000.00',
      package: { name: 'Đẩy tin 1 lần', type: 'BUMP' },
      product: { id: '5', name: 'Máy ảnh phim', slug: 'may-anh-phim' },
      order_url: null,
      created_at: '2026-12-02T03:00:00Z',
      refund: null,
    },
  ],
  shop: { id: '7', status: 'ACTIVE', is_trusted: false, closed_at: null },
  trusted_criteria: { orders: 5, rating: '4.5', reviews: 2, open_days: 30, clean_days: 90 },
  unfinished: { orders: 0, returns: 0, auctions: 0 },
  ...over,
})
const sellerView = async (data) => {
  api.get.mockResolvedValue({ data: { data } })
  const w = mount(SellerFinanceView, { global: { plugins: [router()] } })
  await flushPromises()
  return w
}

beforeEach(() => {
  vi.restoreAllMocks()
  vi.spyOn(api, 'get')
  vi.spyOn(api, 'request')
})

it('tells an account without a shop to open one instead of showing an error', async () => {
  api.get.mockRejectedValue({ response: { status: 404, data: {} } })
  const w = mount(SellerFinanceView, { global: { plugins: [router()] } })
  await flushPromises()
  expect(w.get('[data-no-shop]').text()).toContain('Bạn chưa có gian hàng')
  expect(w.get('[data-no-shop] a').attributes('href')).toBe('/seller/shop')
  expect(w.find('[role="alert"]').exists()).toBe(false)
})

it('shows a seller the revenue of completed orders and the packages bought, never money held by the platform', async () => {
  const w = await sellerView(sellerData())
  expect(w.get('[data-income-month]').text()).toContain('750.000 ₫')
  expect(w.get('[data-income-month]').text()).toContain('5 đơn hoàn tất')
  expect(w.get('[data-income-total]').text()).toContain('1.250.000 ₫')
  expect(w.get('[data-income-policy]').text()).toContain('ghi nhận khi đơn hoàn tất')
  expect(w.get('[data-income-policy]').text()).toContain('trừ phần đã hoàn do trả hàng')
  expect(w.get('[data-platform-voucher]').text()).toContain('do gian hàng chịu')
  expect(w.get('[data-purchase="3"]').text()).toContain('Đẩy tin 1 lần')
  expect(w.get('[data-purchase="3"]').text()).toContain('20.000 ₫')
  expect(w.get('[data-trusted-status]').text()).toContain('từ 5 đơn hoàn tất')
  expect(w.get('[data-trusted-status]').text()).toContain('từ 4,5 với ít nhất 2 đánh giá')
  expect(w.find('[data-trusted-shop]').exists()).toBe(false)
  const text = w.text().toLowerCase()
  for (const gone of ['sàn cần chuyển', 'giữ hộ', 'chờ chuyển', 'ký quỹ', 'phí sàn', 'ghi sổ'])
    expect(text).not.toContain(gone)
})

it('marks a trusted shop and says when no package was bought yet', async () => {
  const w = await sellerView(
    sellerData({ shop: { ...sellerData().shop, is_trusted: true }, purchases: [] }),
  )
  expect(w.find('[data-trusted-shop]').exists()).toBe(true)
  expect(w.text()).toContain('Bạn chưa mua gói dịch vụ nào')
})

it('lets the seller close the shop with a reason once nothing is left open, and reopen it free', async () => {
  const busy = await sellerView(sellerData({ unfinished: { orders: 1, returns: 0, auctions: 2 } }))
  expect(busy.get('[data-shop-open-work]').text()).toContain('còn 1 đơn')
  expect(busy.get('[data-shop-close]').attributes('disabled')).toBeDefined()
  busy.unmount()
  const w = await sellerView(sellerData())
  await w.get('[data-shop-close]').trigger('click')
  await w.get('#close-reason').setValue('Tạm nghỉ bán một thời gian')
  api.request.mockResolvedValue({ data: { data: { id: '7', status: 'CLOSED' } } })
  await w.get('[data-shop-close-form]').trigger('submit')
  await flushPromises()
  const sent = (path) => api.request.mock.calls.find(([c]) => c.url === `/api/v1/${path}`)[0].data
  expect(sent('seller/shop/close')).toEqual({
    expected_status: 'ACTIVE',
    reason: 'Tạm nghỉ bán một thời gian',
  })
  w.unmount()
  const closed = await sellerView(
    sellerData({
      shop: { ...sellerData().shop, status: 'CLOSED', closed_at: '2026-12-01T03:00:00Z' },
    }),
  )
  expect(closed.get('[data-shop-closed]').text()).toContain('không mất phí')
  await closed.get('[data-shop-reopen]').trigger('click')
  await flushPromises()
  expect(sent('seller/shop/reopen')).toEqual({ expected_status: 'CLOSED' })
})

const report = (over = {}) => ({
  month: '2026-12',
  revenue: '120000.00',
  purchases: 3,
  bumped_listings: 1,
  buyers: 2,
  sellers: 10,
  buyer_share: '20.0',
  types: [
    { type: 'BUMP', count: 1, revenue: '20000.00' },
    { type: 'PRIORITY', count: 0, revenue: '0.00' },
    { type: 'HIGHLIGHT', count: 1, revenue: '40000.00' },
    { type: 'PRO_SHOP', count: 1, revenue: '60000.00' },
    { type: 'AUCTION', count: 0, revenue: '0.00' },
  ],
  packages: [],
  days: [],
  months: [],
  ...over,
})

it('shows an administrator the platform revenue from packages only, by type, with no payout to shops', async () => {
  api.get.mockImplementation(async (url) =>
    url.endsWith('/admin/service-purchases')
      ? { data: { data: [], meta: { current_page: 1, last_page: 1, total: 0, open_refunds: 0 } } }
      : { data: { data: { month: '2026-12', services: report() } } },
  )
  const w = mount(AdminFinanceView, { global: { plugins: [router()] } })
  await flushPromises()
  expect(w.text()).toContain('Doanh thu sàn tháng 12/2026')
  expect(w.get('[data-service-total]').text()).toContain('120.000 ₫')
  const types = w.findAll('[data-revenue-types] tbody tr').map((row) => row.text())
  expect(types[0]).toContain('Đẩy tin')
  expect(types[0]).toContain('20.000 ₫')
  expect(types[3]).toContain('Gian hàng Mall')
  expect(types[3]).toContain('60.000 ₫')
  expect(w.get('[data-revenue-rule]').text()).toContain('không tính gói đã hoàn tiền')
  expect(w.text()).toContain('2 trên 10 gian hàng')
  const text = w.text().toLowerCase()
  for (const gone of ['sàn cần chuyển', 'giữ hộ', 'chuyển tiền', 'ký quỹ'])
    expect(text).not.toContain(gone)
  expect(w.find('[data-shop-balance]').exists()).toBe(false)
  expect(api.get.mock.calls.some(([url]) => url.includes('/finance/shops'))).toBe(false)
})

it('asks for this month in local time and for the month the administrator picks', async () => {
  vi.useFakeTimers({ toFake: ['Date'] })
  // 00:30 on 1 December, local time: in UTC+7 the UTC date is still 30 November.
  vi.setSystemTime(new Date(2026, 11, 1, 0, 30))
  // The list of service purchases on the same page asks for its own address.
  api.get.mockImplementation(async (url) =>
    url.endsWith('/admin/service-purchases')
      ? { data: { data: [], meta: { current_page: 1, last_page: 1, total: 0, open_refunds: 0 } } }
      : { data: { data: { month: '2026-12', services: report() } } },
  )
  const finance = () => api.get.mock.calls.filter(([url]) => url === '/api/v1/admin/finance').at(-1)
  const w = mount(AdminFinanceView, { global: { plugins: [router()] } })
  await flushPromises()
  vi.useRealTimers()
  expect(api.get).toHaveBeenCalledWith('/api/v1/admin/finance', { params: { month: '2026-12' } })
  await w.get('#finance-month').setValue('2026-10')
  await flushPromises()
  expect(finance()).toEqual(['/api/v1/admin/finance', { params: { month: '2026-10' } }])
  await w.get('#finance-month').setValue('')
  await flushPromises()
  expect(finance()).toEqual(['/api/v1/admin/finance', { params: {} }])
})

it('marks the product card of a trusted shop, with the name for screen readers', async () => {
  const card = async (is_trusted) => {
    const r = router()
    await r.push('/')
    return mount(ProductCard, {
      props: {
        product: {
          id: '5',
          name: 'Máy ảnh phim',
          slug: 'may-anh-phim',
          price: '1500000.00',
          condition: 'GOOD',
          is_wishlisted: false,
          published_at: '2026-10-13T09:00:00Z',
          shop: { id: '2', name: 'Tiệm Cũ', slug: 'tiem-cu', is_trusted },
        },
      },
      global: { plugins: [createPinia(), r] },
    })
  }
  const trusted = await card(true)
  expect(trusted.get('[data-trusted-shop]').text()).toBe('Gian hàng uy tín')
  expect(trusted.get('[data-trusted-shop] .visually-hidden').exists()).toBe(true)
  expect((await card(false)).find('[data-trusted-shop]').exists()).toBe(false)
})

it('explains the refusals of closing a shop in Vietnamese', () => {
  const said = (code) => domainError({ response: { status: 409, data: { code } } })
  expect(said('SHOP_HAS_OPEN_WORK')).toContain('chưa xong')
  expect(domainError({ response: { status: 403, data: {} } })).toContain('Bạn không có quyền')
})

it('formats signed balances and subtracts money without float leftovers', () => {
  expect(formatSignedPrice('-29400.00')).toBe('−29.400 ₫')
  expect(formatSignedPrice('50000.00')).toBe('+50.000 ₫')
  expect(formatSignedPrice('-1200.50', { plus: false })).toBe('−1.200,50 ₫')
  expect(formatSignedPrice('7000.00', { plus: false })).toBe('7.000 ₫')
  expect(formatSignedPrice('0.00')).toBe('0 ₫')
  expect(subtractPrice('1000.10', '0.20')).toBe('999.90')
  expect(subtractPrice('290000.00', '0.00')).toBe('290000.00')
})
