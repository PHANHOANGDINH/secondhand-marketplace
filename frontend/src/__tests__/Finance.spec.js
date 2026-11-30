import { mount, flushPromises } from '@vue/test-utils'
import { createRouter, createMemoryHistory } from 'vue-router'
import api from '../api/axios'
import SellerFinanceView from '../views/SellerFinanceView.vue'
import AdminFinanceView from '../views/AdminFinanceView.vue'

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
  await w.get('#pay-amount').setValue('50000')
  await w.get('#pay-ref').setValue('CK-1')
  await w.get('[data-shop-ledger] form').trigger('submit')
  await flushPromises()
  expect(api.request.mock.calls[0][0]).toMatchObject({
    url: '/api/v1/admin/finance/shops/9/payments',
    data: { direction: 'FROM_SHOP', amount: '50000.00', reference: 'CK-1' },
  })
})
