import { mount, flushPromises } from '@vue/test-utils'
import { createRouter, createMemoryHistory } from 'vue-router'
import { createPinia } from 'pinia'
import api from '../api/axios'
import { domainError } from '../api/domain.api'
import ProductCard from '../components/ProductCard.vue'
import SellerFinanceView from '../views/SellerFinanceView.vue'
import AdminFinanceView from '../views/AdminFinanceView.vue'
import { formatSignedPrice, subtractPrice } from '../composables/productPresentation'

const router = () =>
  createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/:p(.*)*', component: { template: '<div />' } }],
  })
const entry = (over = {}) => ({
  id: '1',
  type: 'ORDER',
  payment_method: 'ZALOPAY',
  shop_order_id: '4',
  order_code: 'SHM-1',
  gross: '500000.00',
  refunds: '0.00',
  platform_subsidy: '0.00',
  commission_rate: '0.0000',
  commission: '0.00',
  amount: '500000.00',
  reference: null,
  note: null,
  created_at: '2026-11-25T10:00:00Z',
  ...over,
})
const sellerData = (over = {}) => ({
  payout_owed: '1000000.00',
  shop: { id: '7', status: 'ACTIVE', is_trusted: false, closed_at: null },
  trusted_criteria: { orders: 5, rating: '4.5', reviews: 2, open_days: 30, clean_days: 90 },
  unfinished: { orders: 0, returns: 0, auctions: 0 },
  return_window_days: 3,
  entries: [entry()],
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

it('shows a seller what the platform transfers, with no fee and no deposit anywhere', async () => {
  const w = await sellerView(sellerData())
  expect(w.get('[data-payout]').text()).toContain('1.000.000 ₫')
  expect(w.get('[data-payout-policy]').text()).toContain('không thu phần trăm')
  expect(w.get('[data-trusted-status]').text()).toContain('từ 5 đơn hoàn tất')
  expect(w.get('[data-trusted-status]').text()).toContain('từ 4,5 với ít nhất 2 đánh giá')
  expect(w.find('[data-trusted-shop]').exists()).toBe(false)
  expect(w.get('[data-ledger="1"] [data-ledger-amount]').text()).toBe('+500.000 ₫')
  expect(w.text().toLowerCase()).not.toContain('ký quỹ')
  expect(w.text().toLowerCase()).not.toContain('phí sàn')
})

it('keeps the fee column only for rows from before, and names the deposit given back', async () => {
  const w = await sellerView(
    sellerData({
      shop: { ...sellerData().shop, is_trusted: true },
      entries: [
        entry({ id: '4', type: 'DEPOSIT', amount: '147500.00', reference: 'TRA-KQ-7' }),
        entry({ id: '3', type: 'PAYMENT', amount: '-200000.00', reference: 'CK-1' }),
        entry({ id: '2', type: 'PAYMENT', amount: '15000.00', reference: 'PHI-4' }),
        entry({ commission: '15000.00', amount: '485000.00' }),
      ],
    }),
  )
  expect(w.find('[data-trusted-shop]').exists()).toBe(true)
  expect(w.get('thead').text()).toContain('Phí sàn cũ')
  expect(w.get('[data-ledger="1"] [data-ledger-fee]').text()).toBe('−15.000 ₫')
  expect(w.get('[data-ledger="4"]').text()).toContain('Trả lại ký quỹ')
  expect(w.get('[data-ledger="3"]').text()).toContain('Sàn chuyển tiền cho gian hàng')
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

// What the admin API returns: the platform's side only, without the shops' revenue.
const adminEntry = (over = {}) => ({
  id: '1',
  type: 'ORDER',
  payment_method: 'ZALOPAY',
  order_code: 'SHM-1',
  commission_rate: '0.0000',
  commission: '0.00',
  platform_subsidy: '0.00',
  amount: null,
  reference: null,
  note: null,
  created_at: '2026-11-25T10:00:00Z',
  ...over,
})

it('shows an administrator what to transfer and records money paid to a shop', async () => {
  api.get.mockImplementation((url) =>
    Promise.resolve({
      data: url.includes('/shops/9')
        ? {
            data: {
              shop: { id: '9' },
              payout_owed: '1000000.00',
              entries: [
                adminEntry({ id: '2', type: 'PAYMENT', amount: '-1000000.00', reference: 'CK-0' }),
                adminEntry(),
              ],
            },
          }
        : url.includes('csrf')
          ? {}
          : {
              data: {
                month: '2026-11',
                orders: 2,
                platform_subsidy: '0.00',
                shops: [{ shop: { id: '9', name: 'Shop A' }, payout_owed: '1000000.00' }],
              },
            },
    }),
  )
  api.request.mockResolvedValue({ data: { data: entry({ type: 'PAYMENT' }) } })
  const w = mount(AdminFinanceView, { global: { plugins: [router()] } })
  await flushPromises()
  expect(w.text()).not.toContain('Doanh thu gian hàng')
  expect(w.text().toLowerCase()).not.toContain('ký quỹ')
  const row = w.get('[data-shop-balance="9"]')
  expect(row.text()).toContain('Sàn cần chuyển 1.000.000 ₫')
  await row.get('button').trigger('click')
  await flushPromises()
  expect(w.get('[data-pay-hint]').text()).toContain('Sàn còn phải chuyển cho gian hàng 1.000.000 ₫')
  expect(w.get('[data-pay-preview]').text()).toBe('Sẽ ghi nhận: 1.000.000 ₫')
  expect(w.get('[data-ledger="2"] [data-ledger-amount]').text()).toBe('−1.000.000 ₫')
  expect(w.findAll('[data-ledger-amount]')).toHaveLength(1)
  expect(w.get('[data-shop-ledger] thead').text()).not.toContain('Doanh thu')
  expect(w.get('[data-shop-ledger] thead').text()).not.toContain('Phí sàn')
  // "38.100" would be 38,1 ₫: the form refuses it instead of recording a wrong amount.
  await w.get('#pay-amount').setValue('38.100')
  expect(w.get('[data-pay-preview]').text()).toContain('không dùng dấu chấm')
  expect(w.get('[data-pay-submit]').attributes('disabled')).toBeDefined()
  await w.get('#pay-amount').setValue('500000')
  await w.get('#pay-ref').setValue('CK-1')
  await w.get('[data-shop-ledger] form').trigger('submit')
  await flushPromises()
  expect(api.request.mock.calls[0][0]).toMatchObject({
    url: '/api/v1/admin/finance/shops/9/payments',
    data: { direction: 'TO_SHOP', amount: '500000.00', reference: 'CK-1' },
  })
})

it('asks for this month in local time and for the month the administrator picks', async () => {
  vi.useFakeTimers({ toFake: ['Date'] })
  // 00:30 on 1 December, local time: in UTC+7 the UTC date is still 30 November.
  vi.setSystemTime(new Date(2026, 11, 1, 0, 30))
  // The list of service purchases on the same page asks for its own address.
  api.get.mockImplementation(async (url) =>
    url.endsWith('/admin/service-purchases')
      ? { data: { data: [], meta: { current_page: 1, last_page: 1, total: 0, open_refunds: 0 } } }
      : { data: { data: { month: '2026-12', orders: 0, platform_subsidy: '0.00', shops: [] } } },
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
