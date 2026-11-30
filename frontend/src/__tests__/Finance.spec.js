import { mount, flushPromises } from '@vue/test-utils'
import { createRouter, createMemoryHistory } from 'vue-router'
import api from '../api/axios'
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
  payment_method: 'COD',
  shop_order_id: '4',
  order_code: 'SHM-1',
  gross: '500000.00',
  refunds: '0.00',
  platform_subsidy: '0.00',
  commission_rate: '0.0300',
  commission: '25000.00',
  amount: '-25000.00',
  reference: null,
  note: null,
  created_at: '2026-11-25T10:00:00Z',
  ...over,
})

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

it('shows the seller what they owe and how it is computed', async () => {
  api.get.mockResolvedValue({
    data: {
      data: {
        balance: '-25000.00',
        commission_rate: '0.0300',
        return_window_days: 3,
        entries: [entry()],
      },
    },
  })
  const w = mount(SellerFinanceView, { global: { plugins: [router()] } })
  await flushPromises()
  expect(w.get('[data-balance]').text()).toContain('Bạn cần thanh toán phí cho sàn')
  expect(w.text()).toContain('Phí sàn 3%')
  expect(w.get('[data-ledger="1"]').text()).toContain('COD (gian hàng giữ tiền)')
})

it('lets an administrator record that a shop paid its fees', async () => {
  const summary = {
    month: '2026-11',
    commission_rate: '0.0300',
    orders: 2,
    gross: '1500000.00',
    refunds: '0.00',
    commission: '75000.00',
    platform_subsidy: '0.00',
    net: '75000.00',
    shops: [{ shop: { id: '9', name: 'Shop A' }, balance: '-75000.00' }],
  }
  api.get.mockImplementation((url) =>
    Promise.resolve({
      data: url.includes('/shops/9')
        ? { data: { shop: { id: '9' }, balance: '-75000.00', entries: [entry()] } }
        : url.includes('csrf')
          ? {}
          : { data: summary },
    }),
  )
  api.request.mockResolvedValue({
    data: { data: entry({ type: 'PAYMENT' }), balance: '-25000.00' },
  })
  const w = mount(AdminFinanceView, { global: { plugins: [router()] } })
  await flushPromises()
  expect(w.get('[data-net]').text()).toContain('75.000')
  await w.get('[data-shop-balance="9"] button').trigger('click')
  await flushPromises()
  expect(w.get('[data-shop-ledger]').text()).toContain('Ghi nhận gian hàng đã thanh toán phí')
  // The form says what is owed, and the ledger shows the negative change instead of "—".
  expect(w.get('[data-pay-hint]').text()).toContain('Gian hàng đang nợ sàn 75.000 ₫')
  expect(w.get('[data-pay-preview]').text()).toBe('Sẽ ghi nhận: 75.000 ₫')
  expect(w.get('[data-ledger-amount]').text()).toBe('−25.000 ₫')
  // "38.100" would be 38,1 ₫: the form refuses it instead of recording a wrong amount.
  await w.get('#pay-amount').setValue('38.100')
  expect(w.get('[data-pay-preview]').text()).toContain('không dùng dấu chấm')
  expect(w.get('[data-shop-ledger] form button').attributes('disabled')).toBeDefined()
  await w.get('#pay-amount').setValue('50000')
  expect(w.get('[data-pay-preview]').text()).toBe('Sẽ ghi nhận: 50.000 ₫')
  await w.get('#pay-ref').setValue('CK-1')
  await w.get('[data-shop-ledger] form').trigger('submit')
  await flushPromises()
  expect(api.request.mock.calls[0][0]).toMatchObject({
    url: '/api/v1/admin/finance/shops/9/payments',
    data: { direction: 'FROM_SHOP', amount: '50000.00', reference: 'CK-1' },
  })
})

it('asks for this month in local time and for the month the administrator picks', async () => {
  vi.useFakeTimers({ toFake: ['Date'] })
  // 00:30 on 1 December, local time: in UTC+7 the UTC date is still 30 November.
  vi.setSystemTime(new Date(2026, 11, 1, 0, 30))
  api.get.mockResolvedValue({
    data: {
      data: {
        month: '2026-12',
        commission_rate: '0.0300',
        orders: 0,
        gross: '0.00',
        refunds: '0.00',
        commission: '0.00',
        platform_subsidy: '0.00',
        net: '0.00',
        shops: [],
      },
    },
  })
  const w = mount(AdminFinanceView, { global: { plugins: [router()] } })
  await flushPromises()
  vi.useRealTimers()
  expect(api.get).toHaveBeenLastCalledWith('/api/v1/admin/finance', {
    params: { month: '2026-12' },
  })
  await w.get('#finance-month').setValue('2026-10')
  await flushPromises()
  expect(api.get).toHaveBeenLastCalledWith('/api/v1/admin/finance', {
    params: { month: '2026-10' },
  })
  await w.get('#finance-month').setValue('')
  await flushPromises()
  expect(api.get).toHaveBeenLastCalledWith('/api/v1/admin/finance', { params: {} })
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
