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

const sellerData = (over = {}) => ({
  balance: '-25000.00',
  fee_owed: '45000.00',
  payout_owed: '20000.00',
  overdue_fee: '0.00',
  next_due: { date: '2026-12-10', amount: '45000.00' },
  due_day: 10,
  shop: {
    id: '7',
    status: 'ACTIVE',
    fee_locked: false,
    official: true,
    official_at: '2026-06-01T00:00:00Z',
    demoted: false,
    cod_available: true,
    fee_cod_blocked: false,
    deposit_cod_blocked: false,
    closed_at: null,
    deposit_refund_due_at: null,
  },
  month_revenue: '1500000.00',
  fee_free_until: null,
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
  payment: {
    qr_url: 'http://localhost:8000/api/v1/seller/finance/fee-qr',
    transfer_content: 'PASSDI PHI 7',
  },
  claims: [],
  commission_rate: '0.0300',
  return_window_days: 3,
  entries: [entry()],
  ...over,
})

it('shows the seller the fee to pay with the QR code, and what the platform will pay them', async () => {
  api.get.mockResolvedValue({ data: { data: sellerData() } })
  const w = mount(SellerFinanceView, { global: { plugins: [router()] } })
  await flushPromises()
  expect(w.get('[data-fee]').text()).toContain('45.000 ₫')
  expect(w.get('[data-fee-due]').text()).toBe('Cần nộp 45.000 ₫ trước hết ngày 10/12/2026')
  expect(w.get('[data-payout]').text()).toContain('20.000 ₫')
  expect(w.get('[data-fee-policy]').text()).toContain('trả phí sàn 3% doanh thu thực')
  expect(w.get('[data-fee-policy]').text()).toContain('đến hạn ngày 10 tháng sau')
  expect(w.get('[data-fee-qr]').attributes('src')).toBe(
    'http://localhost:8000/api/v1/seller/finance/fee-qr',
  )
  expect(w.get('[data-fee-payment]').text()).toContain('PASSDI PHI 7')
  expect(w.find('[data-fee-overdue]').exists()).toBe(false)
  expect(w.get('#claim-amount').element.value).toBe('45000')
  expect(w.get('[data-ledger="1"]').text()).toContain('COD (gian hàng giữ tiền)')
})

it('the seller reports the transfer with a receipt and then waits for the platform', async () => {
  const pending = {
    id: '3',
    amount: '45000.00',
    reference: 'FT123',
    status: 'PENDING',
    review_reason: null,
    created_at: '2026-12-02T03:00:00Z',
  }
  api.get
    .mockResolvedValueOnce({ data: { data: sellerData() } })
    .mockResolvedValue({ data: { data: sellerData({ claims: [pending] }) } })
  api.request.mockResolvedValue({ data: { data: pending } })
  const w = mount(SellerFinanceView, { global: { plugins: [router()] } })
  await flushPromises()
  await w.get('#claim-ref').setValue('FT123')
  const receipt = new File(['x'], 'bien-lai.jpg', { type: 'image/jpeg' })
  const input = w.get('#claim-receipt')
  Object.defineProperty(input.element, 'files', { value: [receipt], configurable: true })
  await input.trigger('change')
  await w.get('[data-fee-claim]').trigger('submit')
  await flushPromises()
  const call = api.request.mock.calls[0][0]
  expect(call.url).toBe('/api/v1/seller/finance/fee-claims')
  expect(call.data.get('amount')).toBe('45000')
  expect(call.data.get('reference')).toBe('FT123')
  expect(call.data.get('receipt')).toBe(receipt)
  expect(w.text()).toContain('Đã báo cho sàn')
  expect(w.find('[data-fee-claim]').exists()).toBe(false)
  expect(w.get('[data-fee-pending]').text()).toContain('Bạn đã báo chuyển 45.000 ₫ (mã FT123)')
  expect(w.get('[data-claim-status="PENDING"]').text()).toContain('Chờ sàn xác nhận')
})

it('tells a seller whose fee is long overdue that only ZaloPay orders come in, never a lock', async () => {
  api.get.mockResolvedValue({
    data: {
      data: sellerData({
        overdue_fee: '45000.00',
        overdue_days: 16,
        shop: {
          ...sellerData().shop,
          demoted: true,
          cod_available: false,
          fee_cod_blocked: true,
        },
        payment: { qr_url: null, transfer_content: 'PASSDI PHI 7' },
        claims: [
          {
            id: '2',
            amount: '45000.00',
            reference: 'FT1',
            status: 'REJECTED',
            review_reason: 'Không thấy khoản FT1.',
            created_at: '2026-12-01T03:00:00Z',
          },
        ],
      }),
    },
  })
  const w = mount(SellerFinanceView, { global: { plugins: [router()] } })
  await flushPromises()
  expect(w.get('[data-fee-overdue]').text()).toContain('chỉ nhận đơn ZaloPay')
  expect(w.get('[data-tier-limits]').text()).toContain('phí sàn quá hạn')
  expect(w.get('[data-fee-overdue]').text()).toContain('45.000 ₫')
  expect(w.get('[data-fee-no-qr]').text()).toContain('Sàn chưa cài mã QR')
  expect(w.get('[data-claim-status="REJECTED"]').text()).toContain('Không thấy khoản FT1.')
  // A rejected report does not block a new one.
  expect(w.find('[data-fee-claim]').exists()).toBe(true)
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
      shop: { id: '9', name: 'Shop A', fee_locked: true },
      fee_owed: '75000.00',
      payout_owed: '1000000.00',
    },
  ],
  pending_claims: [],
  ...over,
})
function adminApi(data) {
  api.get.mockImplementation((url) =>
    Promise.resolve({
      data: url.includes('/shops/9')
        ? {
            data: {
              shop: { id: '9' },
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

it('lets an administrator record the fee a shop paid, or money paid to the shop', async () => {
  adminApi(summary())
  api.request.mockResolvedValue({ data: { data: entry({ type: 'PAYMENT' }) } })
  const w = mount(AdminFinanceView, { global: { plugins: [router()] } })
  await flushPromises()
  expect(w.get('[data-net]').text()).toContain('75.000')
  expect(w.text()).not.toContain('Doanh thu gian hàng')
  const row = w.get('[data-shop-balance="9"]')
  expect(row.text()).toContain('Khóa vì nợ phí')
  expect(row.text()).toContain('Nợ phí sàn 75.000 ₫')
  expect(row.text()).toContain('Sàn cần chuyển 1.000.000 ₫')
  await row.get('button').trigger('click')
  await flushPromises()
  // The fee comes first; the form says what is owed. The ledger shows the fee per order and the transfers, no revenue.
  expect(w.get('[data-direction="FROM_SHOP"]').attributes('aria-pressed')).toBe('true')
  expect(w.get('[data-pay-hint]').text()).toContain('Gian hàng còn nợ phí sàn 75.000 ₫')
  expect(w.get('[data-pay-preview]').text()).toBe('Sẽ ghi nhận: 75.000 ₫')
  expect(w.get('[data-ledger-fee]').text()).toBe('25.000 ₫')
  expect(w.get('[data-ledger="2"] [data-ledger-amount]').text()).toBe('−1.000.000 ₫')
  expect(w.findAll('[data-ledger-amount]')).toHaveLength(1)
  expect(w.get('[data-shop-ledger] thead').text()).not.toContain('Doanh thu')
  // "38.100" would be 38,1 ₫: the form refuses it instead of recording a wrong amount.
  await w.get('#pay-amount').setValue('38.100')
  expect(w.get('[data-pay-preview]').text()).toContain('không dùng dấu chấm')
  expect(w.get('[data-pay-submit]').attributes('disabled')).toBeDefined()
  await w.get('#pay-amount').setValue('50000')
  await w.get('#pay-ref').setValue('CK-1')
  await w.get('[data-shop-ledger] form').trigger('submit')
  await flushPromises()
  expect(api.request.mock.calls[0][0]).toMatchObject({
    url: '/api/v1/admin/finance/shops/9/payments',
    data: { direction: 'FROM_SHOP', amount: '50000.00', reference: 'CK-1' },
  })
  // The other way: the platform paid the shop its ZaloPay revenue.
  await w.get('[data-direction="TO_SHOP"]').trigger('click')
  expect(w.get('[data-pay-hint]').text()).toContain('Sàn còn phải chuyển cho gian hàng 1.000.000 ₫')
  expect(w.get('#pay-amount').element.value).toBe('1000000')
  await w.get('#pay-ref').setValue('CK-2')
  await w.get('[data-shop-ledger] form').trigger('submit')
  await flushPromises()
  expect(api.request.mock.calls[1][0].data).toMatchObject({
    direction: 'TO_SHOP',
    amount: '1000000.00',
  })
})

it('lets an administrator confirm or reject a fee transfer a seller reported', async () => {
  const claim = (id) => ({
    id,
    shop: { id: '9', name: 'Shop A' },
    amount: '75000.00',
    reference: `FT${id}`,
    note: 'Vietcombank',
    status: 'PENDING',
    receipt_url: id === '1' ? 'http://localhost:8000/api/v1/finance/fee-claims/1/receipt' : null,
    created_at: '2026-12-02T03:00:00Z',
  })
  adminApi(summary({ pending_claims: [claim('1'), claim('2')] }))
  api.request.mockResolvedValue({ data: { data: {} } })
  const w = mount(AdminFinanceView, { global: { plugins: [router()] } })
  await flushPromises()
  const first = w.get('[data-fee-claim="1"]')
  expect(first.text()).toContain('Shop A · 75.000 ₫ · mã FT1')
  expect(first.get('a').attributes('href')).toBe(
    'http://localhost:8000/api/v1/finance/fee-claims/1/receipt',
  )
  await first.get('[data-claim-confirm]').trigger('click')
  await flushPromises()
  expect(api.request.mock.calls[0][0]).toMatchObject({
    url: '/api/v1/admin/finance/fee-claims/1/decide',
    data: { action: 'CONFIRM', expected_status: 'PENDING' },
  })
  expect(w.text()).toContain('Đã xác nhận khoản phí sàn.')
  await w.get('[data-fee-claim="2"] [data-claim-reject]').trigger('click')
  await w.get('#reject-2').setValue('Không thấy khoản này')
  await w.get('[data-fee-claim="2"] form').trigger('submit')
  await flushPromises()
  expect(api.request.mock.calls[1][0]).toMatchObject({
    url: '/api/v1/admin/finance/fee-claims/2/decide',
    data: { action: 'REJECT', expected_status: 'PENDING', reason: 'Không thấy khoản này' },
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
        pending_claims: [],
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
