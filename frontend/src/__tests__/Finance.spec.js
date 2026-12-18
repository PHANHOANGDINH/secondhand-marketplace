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

const statement = [
  {
    id: '3',
    type: 'OFFSET',
    amount: '-30000.00',
    balance_after: '155000.00',
    reference: 'PHI-5',
    note: null,
    created_at: '2026-11-28T10:00:00Z',
  },
  {
    id: '2',
    type: 'OFFSET',
    amount: '-15000.00',
    balance_after: '185000.00',
    reference: 'PHI-4',
    note: null,
    created_at: '2026-11-25T10:00:00Z',
  },
  {
    id: '1',
    type: 'DEPOSIT',
    amount: '200000.00',
    balance_after: '200000.00',
    reference: 'KQ-1',
    note: null,
    created_at: '2026-11-01T10:00:00Z',
  },
]
const sellerData = (over = {}) => ({
  balance: '1000000.00',
  payout_owed: '1000000.00',
  shop: {
    id: '7',
    status: 'ACTIVE',
    fee_locked: false,
    official: true,
    official_at: '2026-06-01T00:00:00Z',
    taking_orders: true,
    closed_at: null,
    deposit_refund_due_at: null,
  },
  month_revenue: '1500000.00',
  deposit: {
    balance: '155000.00',
    minimum: '200000.00',
    low: '50000.00',
    shortfall: '45000.00',
    due_at: null,
    fees_taken: '45000.00',
    entries: statement,
  },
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
  entries: [
    entry({ id: '2', type: 'PAYMENT', commission: null, amount: '15000.00', reference: 'PHI-4' }),
    entry(),
  ],
  ...over,
})

it('shows the deposit like a bank statement, the fees taken from it and what the platform will pay', async () => {
  api.get.mockResolvedValue({ data: { data: sellerData() } })
  const w = mount(SellerFinanceView, { global: { plugins: [router()] } })
  await flushPromises()
  expect(w.get('[data-deposit-card]').text()).toContain('155.000 ₫')
  expect(w.get('[data-fees-taken]').text()).toBe('Đã trừ phí sàn tổng cộng 45.000 ₫.')
  expect(w.get('[data-payout]').text()).toContain('1.000.000 ₫')
  expect(w.get('[data-fee-policy]').text()).toContain('trả phí sàn 3% doanh thu thực')
  expect(w.get('[data-fee-policy]').text()).toContain('phí trừ ngay vào ký quỹ')
  const rows = w.findAll('[data-deposit-statement] tbody tr')
  expect(rows).toHaveLength(3)
  expect(rows[0].text()).toContain('Trừ phí sàn')
  expect(rows[0].text()).toContain('−30.000 ₫')
  expect(rows[0].text()).toContain('155.000 ₫')
  expect(rows[2].text()).toContain('Nộp ký quỹ qua ZaloPay')
  // Nothing is owed: no fee to pay, no QR code, no transfer to report.
  expect(w.text()).not.toContain('Phí sàn cần nộp')
  expect(w.find('[data-fee-payment]').exists()).toBe(false)
  expect(w.find('[data-fee-claim]').exists()).toBe(false)
  expect(w.get('[data-ledger="2"]').text()).toContain('Phí sàn trừ vào ký quỹ')
  expect(w.get('[data-ledger="1"]').text()).toContain('COD (gian hàng giữ tiền)')
  // Above the low mark: a top-up is offered, not asked for.
  expect(w.get('[data-deposit-topup]').text()).toContain('nạp thêm 45.000 ₫')
  expect(w.find('[data-deposit-shortfall]').exists()).toBe(false)
})

it('tells a seller whose top-up is overdue that the shop takes no new orders, never a lock', async () => {
  api.get.mockResolvedValue({
    data: {
      data: sellerData({
        payout_owed: '0.00',
        shop: { ...sellerData().shop, taking_orders: false },
        deposit: {
          ...sellerData().deposit,
          balance: '-51500.00',
          shortfall: '251500.00',
          due_at: '2026-12-20T03:00:00Z',
          entries: [
            {
              id: '4',
              type: 'TRANSFER',
              amount: '50000.00',
              balance_after: '-51500.00',
              reference: 'BU-KQ-1',
              note: null,
              created_at: '2026-12-13T03:00:00Z',
            },
          ],
        },
      }),
    },
  })
  const w = mount(SellerFinanceView, { global: { plugins: [router()] } })
  await flushPromises()
  expect(w.get('[data-tier-limits]').text()).toContain('tạm ngưng nhận đơn mới')
  expect(w.get('[data-tier-limits]').text()).toContain('Sản phẩm vẫn hiển thị')
  expect(w.get('[data-deposit-shortfall]').text()).toContain('Cần nộp thêm 251.500 ₫')
  // Below zero, shown with its sign rather than "—".
  expect(w.get('[data-deposit-card]').text()).toContain('−51.500 ₫')
  expect(w.get('[data-deposit-entry="TRANSFER"]').text()).toContain(
    'Bù từ tiền đơn ZaloPay sàn chưa chuyển',
  )
  expect(w.find('#deposit-amount').exists()).toBe(true)
})

it('shows a personal seller no deposit card', async () => {
  api.get.mockResolvedValue({
    data: {
      data: sellerData({
        shop: { ...sellerData().shop, official: false, official_at: null },
        deposit: { ...sellerData().deposit, balance: '0.00', fees_taken: '0.00', entries: [] },
      }),
    },
  })
  const w = mount(SellerFinanceView, { global: { plugins: [router()] } })
  await flushPromises()
  expect(w.find('[data-deposit-card]').exists()).toBe(false)
  expect(w.find('[data-deposit-statement]').exists()).toBe(false)
  expect(w.get('[data-payout]').text()).toContain('1.000.000 ₫')
})

// What the admin API returns: the platform's side only, without the shops' revenue or balance.
const adminEntry = (over = {}) => ({
  id: '1',
  type: 'ORDER',
  payment_method: 'COD',
  order_code: 'SHM-1',
  commission_rate: '0.0300',
  commission: '25000.00',
  platform_subsidy: '0.00',
  amount: null,
  reference: null,
  note: null,
  created_at: '2026-11-25T10:00:00Z',
  ...over,
})
const summary = (over = {}) => ({
  month: '2026-11',
  commission_rate: '0.0300',
  orders: 2,
  commission: '75000.00',
  platform_subsidy: '0.00',
  net: '75000.00',
  shops: [
    {
      shop: { id: '9', name: 'Shop A', fee_locked: false, official: true, taking_orders: false },
      payout_owed: '1000000.00',
      deposit_balance: '-51500.00',
      deposit_due_at: '2026-12-20T03:00:00Z',
    },
  ],
  ...over,
})
function adminApi(data) {
  api.get.mockImplementation((url) =>
    Promise.resolve({
      data: url.includes('/shops/9')
        ? {
            data: {
              shop: { id: '9', official: true },
              payout_owed: '1000000.00',
              deposit: { balance: '-51500.00', fees_taken: '301500.00' },
              entries: [
                adminEntry({
                  id: '2',
                  type: 'PAYMENT',
                  commission: null,
                  amount: '-1000000.00',
                  reference: 'CK-0',
                }),
                adminEntry(),
              ],
            },
          }
        : url.includes('deposits/refunds')
          ? { data: [] }
          : url.includes('csrf')
            ? {}
            : { data },
    }),
  )
}

it('shows an administrator each deposit and payout, and records money paid to a shop', async () => {
  adminApi(summary())
  api.request.mockResolvedValue({ data: { data: entry({ type: 'PAYMENT' }) } })
  const w = mount(AdminFinanceView, { global: { plugins: [router()] } })
  await flushPromises()
  expect(w.get('[data-net]').text()).toContain('75.000')
  expect(w.text()).not.toContain('Doanh thu gian hàng')
  expect(w.text()).not.toContain('báo đã chuyển phí')
  const row = w.get('[data-shop-balance="9"]')
  expect(row.text()).toContain('Ngưng nhận đơn')
  expect(row.get('[data-deposit-balance]').text()).toContain('Ký quỹ còn −51.500 ₫')
  expect(row.get('[data-deposit-balance]').text()).toContain('cần nạp trước 20/12/2026')
  expect(row.text()).toContain('Sàn cần chuyển 1.000.000 ₫')
  expect(row.text()).not.toContain('Nợ phí')
  await row.get('button').trigger('click')
  await flushPromises()
  // One direction only: the platform pays the shop. The ledger shows the fee per order and the transfers, no revenue.
  expect(w.find('[data-direction]').exists()).toBe(false)
  expect(w.get('[data-pay-hint]').text()).toContain('Sàn còn phải chuyển cho gian hàng 1.000.000 ₫')
  expect(w.get('[data-pay-preview]').text()).toBe('Sẽ ghi nhận: 1.000.000 ₫')
  expect(w.get('[data-ledger-deposit]').text()).toContain('Ký quỹ còn −51.500 ₫')
  expect(w.get('[data-ledger-deposit]').text()).toContain('301.500 ₫')
  expect(w.get('[data-ledger-fee]').text()).toBe('25.000 ₫')
  expect(w.get('[data-ledger="2"] [data-ledger-amount]').text()).toBe('−1.000.000 ₫')
  expect(w.findAll('[data-ledger-amount]')).toHaveLength(1)
  expect(w.get('[data-shop-ledger] thead').text()).not.toContain('Doanh thu')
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
  api.get.mockResolvedValue({
    data: {
      data: {
        month: '2026-12',
        commission_rate: '0.0300',
        orders: 0,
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
  // The deposit refunds list loads beside it: look for the finance call among all calls.
  expect(api.get).toHaveBeenCalledWith('/api/v1/admin/finance', {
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
