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
  demoted: false,
  cod_available: true,
  fee_cod_blocked: false,
  deposit_cod_blocked: false,
  closed_at: null,
  deposit_refund_due_at: null,
  ...over,
})
const finance = (over = {}) => ({
  balance: '-15000.00',
  fee_owed: '15000.00',
  payout_owed: '0.00',
  overdue_fee: '15000.00',
  overdue_days: 9,
  next_due: { date: '2026-12-10', amount: '15000.00' },
  due_day: 10,
  shop: shop({ demoted: true }),
  month_revenue: '500000.00',
  fee_free_until: '2027-01-05T00:00:00Z',
  deposit: { balance: '200000.00', minimum: '200000.00', shortfall: '0.00', due_at: null },
  unfinished: { orders: 0, returns: 0, auctions: 0 },
  policy: {
    official_threshold: '2000000.00',
    deposit_minimum: '200000.00',
    deposit_grace_days: 7,
    refund_hold_days: 15,
    new_shop_free_months: 3,
    overdue_steps: { remind: 0, demote: 7, zalopay_only: 15 },
  },
  payment: { qr_url: null, transfer_content: 'PASSDI PHI 7' },
  claims: [],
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

it('tells the seller how overdue the fee is, that the shop shows less and that it is never locked', async () => {
  const { w } = await view(finance({ fee_free_until: null }))
  const alert = w.get('[data-fee-overdue]').text()
  expect(alert).toContain('15.000 ₫')
  expect(alert).toContain('đã quá hạn 9 ngày')
  expect(alert).toContain('giảm hiển thị')
  expect(alert).toContain('15 ngày gian hàng chỉ nhận đơn ZaloPay')
  expect(alert).not.toContain('khóa')
  expect(w.get('[data-tier-limits]').text()).toContain('giảm hiển thị')
  expect(w.get('[data-fee-policy]').text()).toContain('cấn trừ vào ký quỹ')
  expect(w.find('[data-finance-trusted]').exists()).toBe(false)
})

it('shows a personal seller the way to the official threshold, with no fee and no deposit', async () => {
  const { w } = await view(
    finance({
      overdue_fee: '0.00',
      overdue_days: null,
      fee_owed: '0.00',
      next_due: null,
      shop: shop({ official: false, official_at: null }),
      month_revenue: '1600000.00',
      fee_free_until: null,
      deposit: { balance: '0.00', minimum: '200000.00', shortfall: '0.00', due_at: null },
    }),
  )
  expect(w.get('[data-tier="personal"]').text()).toContain('không mất phí sàn')
  const progress = w.get('[data-tier-progress]').text()
  expect(progress).toContain('1.600.000 ₫ / 2.000.000 ₫')
  expect(progress).toContain('miễn phí 3 tháng đầu')
  expect(progress).toContain('ký quỹ tối thiểu 200.000 ₫ nộp trong 7 ngày')
  expect(w.get('[role="progressbar"]').attributes('aria-valuenow')).toBe('80')
  expect(w.find('[data-deposit]').exists()).toBe(false)
})

it('asks an official shop for the missing deposit and sends it to ZaloPay', async () => {
  const assign = vi.fn()
  vi.stubGlobal('location', { ...window.location, assign })
  const { w } = await view(
    finance({
      overdue_fee: '0.00',
      overdue_days: null,
      shop: shop({ cod_available: false, deposit_cod_blocked: true }),
      deposit: {
        balance: '50000.00',
        minimum: '200000.00',
        shortfall: '150000.00',
        due_at: '2026-12-24T03:00:00Z',
      },
    }),
  )
  expect(w.get('[data-tier="official"]').text()).toContain('miễn phí đến hết ngày')
  expect(w.get('[data-deposit-shortfall]').text()).toContain('Còn thiếu 150.000 ₫')
  expect(w.get('[data-tier-limits]').text()).toContain('cho tới khi nộp đủ ký quỹ')
  expect(w.get('#deposit-amount').element.value).toBe('150000')
  api.request.mockResolvedValue({
    data: { data: { id: '4', status: 'PENDING', order_url: 'https://zalopay.test/pay/4' } },
  })
  await w.get('[data-deposit-pay]').trigger('submit')
  await flushPromises()
  const call = api.request.mock.calls.find(([c]) => c.url === '/api/v1/seller/deposits')[0]
  expect(call.data).toEqual({ amount: '150000' })
  expect(assign).toHaveBeenCalledWith('https://zalopay.test/pay/4')
  vi.unstubAllGlobals()
})

it('asks ZaloPay once on the way back from paying the deposit and drops the query', async () => {
  api.request.mockResolvedValue({ data: { data: { id: '4', status: 'PAID' } } })
  const { w, r } = await view(finance({ overdue_fee: '0.00' }), '/seller/finance?deposit=4')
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
  expect(text).toContain('thanh toán hết phí sàn còn nợ và nộp đủ ký quỹ')
  api.request.mockRejectedValue({ response: { status: 409, data: { code: 'FEE_DEBT' } } })
  await w.get('[data-shop-reopen]').trigger('click')
  await flushPromises()
  const call = api.request.mock.calls.find(([c]) => c.url === '/api/v1/seller/shop/reopen')[0]
  expect(call.data).toEqual({ expected_status: 'CLOSED' })
  expect(w.get('[data-seller-tier] [role="alert"]').text()).toContain('phí sàn còn nợ')
})

it('shows the trusted badge to a seller who pays on time', async () => {
  const { w } = await view(
    finance({ overdue_fee: '0.00', overdue_days: null, shop: shop({ is_trusted: true }) }),
  )
  expect(w.find('[data-fee-overdue]').exists()).toBe(false)
  expect(w.get('[data-finance-trusted]').text()).toContain('Gian hàng uy tín')
})

it('lets an administrator record the deposit refunded to a closed shop', async () => {
  const row = {
    shop: { id: '9', name: 'Shop Đóng', slug: 'shop-dong' },
    balance: '170000.00',
    fee_owed: '0.00',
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
  expect(said('FEE_DEBT')).toContain('phí sàn còn nợ')
  expect(said('DEPOSIT_REQUIRED')).toContain('ký quỹ')
  expect(domainError({ response: { status: 403, data: {} } })).toContain('Bạn không có quyền')
})
