import { mount, flushPromises } from '@vue/test-utils'
import { createPinia } from 'pinia'
import { createRouter, createMemoryHistory } from 'vue-router'
import api from '../api/axios'
import { domainError } from '../api/domain.api'
import SellerFinanceView from '../views/SellerFinanceView.vue'
import DepositRefunds from '../components/admin/DepositRefunds.vue'
import ProductCard from '../components/ProductCard.vue'

const router = () =>
  createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/:p(.*)*', component: { template: '<div />' } }],
  })
const shop = (over = {}) => ({
  id: '7',
  status: 'ACTIVE',
  fee_locked: false,
  is_trusted: false,
  official: true,
  official_at: '2026-10-05T00:00:00Z',
  taking_orders: true,
  closed_at: null,
  deposit_refund_due_at: null,
  ...over,
})
const deposit = (over = {}) => ({
  balance: '200000.00',
  minimum: '200000.00',
  low: '50000.00',
  shortfall: '0.00',
  due_at: null,
  fees_taken: '0.00',
  entries: [],
  ...over,
})
const finance = (over = {}) => ({
  balance: '0.00',
  payout_owed: '0.00',
  shop: shop(),
  month_revenue: '500000.00',
  deposit: deposit(),
  unfinished: { orders: 0, returns: 0, auctions: 0 },
  policy: {
    official_threshold: '2000000.00',
    deposit_minimum: '200000.00',
    deposit_low: '50000.00',
    deposit_grace_days: 7,
    refund_hold_days: 15,
    trusted_months: 3,
  },
  commission_rate: '0.0300',
  return_window_days: 3,
  entries: [],
  ...over,
})
const view = async (data, path = '/seller/finance') => {
  api.get.mockResolvedValue({ data: { data } })
  const r = router()
  await r.push(path)
  const w = mount(SellerFinanceView, { global: { plugins: [r] } })
  await flushPromises()
  return { w, r }
}

beforeEach(() => {
  vi.restoreAllMocks()
  vi.spyOn(api, 'get')
  vi.spyOn(api, 'request')
})

it('tells an official shop each fee comes out of the deposit, with no due date and no debt', async () => {
  const { w } = await view(finance())
  expect(w.get('[data-tier="official"]').text()).toContain('được trừ dần vào ký quỹ')
  expect(w.get('[data-fee-policy]').text()).toContain('phí trừ ngay vào ký quỹ')
  expect(w.text()).not.toContain('quá hạn thanh toán')
  expect(w.text()).not.toContain('miễn phí')
  expect(w.find('[data-tier-limits]').exists()).toBe(false)
  expect(w.find('[data-deposit-shortfall]').exists()).toBe(false)
  expect(w.find('[data-finance-trusted]').exists()).toBe(false)
})

it('shows a personal seller the way to the official threshold, with no fee and no deposit', async () => {
  const { w } = await view(
    finance({
      shop: shop({ official: false, official_at: null }),
      month_revenue: '1600000.00',
      deposit: deposit({ balance: '0.00' }),
    }),
  )
  expect(w.get('[data-tier="personal"]').text()).toContain('không mất phí sàn')
  const progress = w.get('[data-tier-progress]').text()
  expect(progress).toContain('1.600.000 ₫ / 2.000.000 ₫')
  expect(progress).toContain('nộp 200.000 ₫ ký quỹ trong 7 ngày')
  expect(progress).toContain('trừ dần vào ký quỹ')
  expect(progress).not.toContain('miễn phí')
  expect(w.get('[role="progressbar"]').attributes('aria-valuenow')).toBe('80')
  expect(w.find('[data-deposit]').exists()).toBe(false)
})

it('asks for the deposit back up to the minimum once it is low, and sends the seller to ZaloPay', async () => {
  const assign = vi.fn()
  vi.stubGlobal('location', { ...window.location, assign })
  const { w } = await view(
    finance({
      shop: shop({ taking_orders: false }),
      deposit: deposit({
        balance: '20000.00',
        shortfall: '180000.00',
        due_at: '2026-12-24T03:00:00Z',
      }),
    }),
  )
  expect(w.get('[data-deposit]').text()).toContain('dưới 50.000 ₫ phải nạp thêm')
  expect(w.get('[data-deposit-shortfall]').text()).toContain('Cần nộp thêm 180.000 ₫')
  expect(w.get('[data-deposit-shortfall]').text()).toContain('tạm ngưng nhận đơn mới')
  expect(w.get('[data-tier-limits]').text()).toContain('tạm ngưng nhận đơn mới')
  expect(w.get('#deposit-amount').element.value).toBe('180000')
  api.request.mockResolvedValue({
    data: { data: { id: '4', status: 'PENDING', order_url: 'https://zalopay.test/pay/4' } },
  })
  await w.get('[data-deposit-pay]').trigger('submit')
  await flushPromises()
  const call = api.request.mock.calls.find(([c]) => c.url === '/api/v1/seller/deposits')[0]
  expect(call.data).toEqual({ amount: '180000' })
  expect(assign).toHaveBeenCalledWith('https://zalopay.test/pay/4')
  vi.unstubAllGlobals()
})

it('asks ZaloPay once on the way back from paying the deposit and drops the query', async () => {
  api.request.mockResolvedValue({ data: { data: { id: '4', status: 'PAID' } } })
  const { w, r } = await view(finance(), '/seller/finance?deposit=4')
  expect(api.request.mock.calls.some(([c]) => c.url === '/api/v1/seller/deposits/4/query')).toBe(
    true,
  )
  expect(w.get('[data-seller-tier]').text()).toContain('Sàn đã nhận tiền ký quỹ')
  expect(r.currentRoute.value.query.deposit).toBeUndefined()
})

it('lets the seller close the shop with a reason once nothing is left open', async () => {
  const busy = await view(finance({ unfinished: { orders: 1, returns: 0, auctions: 2 } }))
  expect(busy.w.get('[data-shop-open-work]').text()).toContain('còn 1 đơn')
  expect(busy.w.get('[data-shop-close]').attributes('disabled')).toBeDefined()
  busy.w.unmount()
  const { w } = await view(finance())
  await w.get('[data-shop-close]').trigger('click')
  await w.get('#close-reason').setValue('Tạm nghỉ bán một thời gian')
  api.request.mockResolvedValue({ data: { data: shop({ status: 'CLOSED' }) } })
  await w.get('[data-shop-close-form]').trigger('submit')
  await flushPromises()
  const call = api.request.mock.calls.find(([c]) => c.url === '/api/v1/seller/shop/close')[0]
  expect(call.data).toEqual({ expected_status: 'ACTIVE', reason: 'Tạm nghỉ bán một thời gian' })
})

it('tells the owner of a closed shop when the deposit comes back and what reopening takes', async () => {
  const { w } = await view(
    finance({
      shop: shop({
        status: 'CLOSED',
        closed_at: '2026-12-01T03:00:00Z',
        deposit_refund_due_at: '2026-12-16T03:00:00Z',
      }),
    }),
  )
  const text = w.get('[data-shop-closed]').text()
  expect(text).toContain('Ký quỹ được giữ đến')
  expect(text).toContain('hoàn lại phần còn lại')
  expect(text).toContain('Mở lại cần nộp đủ ký quỹ')
  expect(text).not.toContain('nợ')
  api.request.mockRejectedValue({ response: { status: 409, data: { code: 'DEPOSIT_REQUIRED' } } })
  await w.get('[data-shop-reopen]').trigger('click')
  await flushPromises()
  const call = api.request.mock.calls.find(([c]) => c.url === '/api/v1/seller/shop/reopen')[0]
  expect(call.data).toEqual({ expected_status: 'CLOSED' })
  expect(w.get('[data-seller-tier] [role="alert"]').text()).toContain('nộp đủ ký quỹ')
})

it('shows the trusted badge to a seller who keeps the deposit topped up', async () => {
  const { w } = await view(finance({ shop: shop({ is_trusted: true }) }))
  expect(w.get('[data-finance-trusted]').text()).toContain('Gian hàng uy tín')
  expect(w.get('[data-finance-trusted]').text()).toContain('nạp đúng hạn trong 3 tháng')
})

it('lets an administrator record the deposit refunded to a closed shop', async () => {
  const row = {
    shop: { id: '9', name: 'Shop Đóng', slug: 'shop-dong' },
    balance: '170000.00',
    closed_at: '2026-11-01T03:00:00Z',
    refund_due_at: '2026-11-16T03:00:00Z',
  }
  api.get.mockResolvedValueOnce({ data: { data: [row] } }).mockResolvedValue({ data: { data: [] } })
  api.request.mockResolvedValue({ data: { data: { id: '1' } } })
  const w = mount(DepositRefunds)
  await flushPromises()
  expect(w.get('[data-deposit-refund="9"]').text()).toContain('cần hoàn 170.000 ₫')
  await w.get('[data-deposit-refund-open]').trigger('click')
  await w.get('#refund-ref-9').setValue('CK-HOAN-1')
  await w.get('#refund-note-9').setValue('Chuyển khoản hoàn ký quỹ')
  await w.get('form').trigger('submit')
  await flushPromises()
  const call = api.request.mock.calls.find(([c]) => c.url === '/api/v1/admin/deposits/9/refund')[0]
  expect(call.data).toEqual({
    amount: '170000.00',
    reference: 'CK-HOAN-1',
    note: 'Chuyển khoản hoàn ký quỹ',
  })
  expect(w.text()).toContain('Đã ghi nhận hoàn 170.000 ₫')
  expect(w.find('[data-no-deposit-refunds]').exists()).toBe(true)
})

it('marks the product card of a trusted shop, with the name for screen readers', async () => {
  const product = {
    id: '5',
    name: 'Máy ảnh phim',
    slug: 'may-anh-phim',
    price: '1500000.00',
    condition: 'GOOD',
    is_wishlisted: false,
    published_at: '2026-10-13T09:00:00Z',
  }
  const mountCard = async (shop) => {
    const r = router()
    await r.push('/')
    return mount(ProductCard, {
      props: { product: { ...product, shop } },
      global: { plugins: [createPinia(), r] },
    })
  }
  const trusted = await mountCard({ id: '2', name: 'Tiệm Cũ', slug: 'tiem-cu', is_trusted: true })
  expect(trusted.get('[data-trusted-shop]').text()).toBe('Gian hàng uy tín')
  expect(trusted.get('[data-trusted-shop] .visually-hidden').exists()).toBe(true)
  const plain = await mountCard({ id: '2', name: 'Tiệm Cũ', slug: 'tiem-cu', is_trusted: false })
  expect(plain.find('[data-trusted-shop]').exists()).toBe(false)
})

it('explains the refusals of the new process in Vietnamese', () => {
  const said = (code) => domainError({ response: { status: 409, data: { code } } })
  expect(said('COD_UNAVAILABLE')).toContain('chỉ nhận thanh toán ZaloPay')
  expect(said('SHOP_HAS_OPEN_WORK')).toContain('chưa xong')
  expect(said('SHOP_NOT_TAKING_ORDERS')).toContain('tạm ngưng nhận đơn mới')
  expect(said('DEPOSIT_REQUIRED')).toContain('ký quỹ')
  expect(domainError({ response: { status: 403, data: {} } })).toContain('Bạn không có quyền')
})
