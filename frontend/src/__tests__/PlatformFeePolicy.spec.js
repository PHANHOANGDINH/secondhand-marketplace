import { mount, flushPromises } from '@vue/test-utils'
import { createPinia } from 'pinia'
import { createRouter, createMemoryHistory } from 'vue-router'
import api from '../api/axios'
import { domainError } from '../api/domain.api'
import SellerFinanceView from '../views/SellerFinanceView.vue'
import ProductCard from '../components/ProductCard.vue'

const router = () =>
  createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/:p(.*)*', component: { template: '<div />' } }],
  })
const finance = (over = {}) => ({
  balance: '-15000.00',
  fee_owed: '15000.00',
  payout_owed: '0.00',
  overdue_fee: '15000.00',
  overdue_days: 9,
  next_due: { date: '2026-12-10', amount: '15000.00' },
  due_day: 10,
  shop: {
    id: '7',
    status: 'ACTIVE',
    fee_locked: false,
    listing_blocked: true,
    hidden: false,
    is_trusted: false,
  },
  policy: {
    free_monthly_threshold: '2000000.00',
    new_shop_free_months: 3,
    new_shop_free_until: '2099-01-01T00:00:00.000000Z',
    overdue_steps: { remind: 0, block_listing: 7, hide_shop: 15, lock: 30 },
  },
  payment: { qr_url: null, transfer_content: 'PASSDI PHI 7' },
  claims: [],
  commission_rate: '0.0300',
  return_window_days: 3,
  entries: [],
  ...over,
})

beforeEach(() => {
  vi.restoreAllMocks()
  vi.spyOn(api, 'get')
})

it('tells the seller how overdue the fee is, which step the shop is on and what comes next', async () => {
  api.get.mockResolvedValue({ data: { data: finance() } })
  const w = mount(SellerFinanceView, { global: { plugins: [router()] } })
  await flushPromises()
  const alert = w.get('[data-fee-overdue]').text()
  expect(alert).toContain('15.000 ₫')
  expect(alert).toContain('đã quá hạn 9 ngày')
  expect(alert).toContain('không đăng được tin mới')
  expect(alert).toContain('15 ngày gian hàng sẽ bị ẩn, 30 ngày bị tạm khóa')
  const policy = w.get('[data-fee-policy]').text()
  expect(policy).toContain('2.000.000 ₫ doanh thu đầu tiên mỗi tháng được miễn phí')
  expect(policy).toContain('Gian hàng mới được miễn phí sàn đến hết ngày')
  expect(policy).toContain('cấn trừ vào tiền ZaloPay chưa chuyển')
  expect(w.find('[data-finance-trusted]').exists()).toBe(false)
})

it('names each later step: hidden, then locked', async () => {
  api.get.mockResolvedValue({
    data: { data: finance({ shop: { ...finance().shop, hidden: true }, overdue_days: 16 }) },
  })
  const w = mount(SellerFinanceView, { global: { plugins: [router()] } })
  await flushPromises()
  expect(w.get('[data-fee-overdue]').text()).toContain('đang bị ẩn khỏi trang công khai')
  api.get.mockResolvedValue({
    data: { data: finance({ shop: { ...finance().shop, fee_locked: true, status: 'SUSPENDED' } }) },
  })
  const locked = mount(SellerFinanceView, { global: { plugins: [router()] } })
  await flushPromises()
  expect(locked.get('[data-fee-overdue]').text()).toContain('gửi kháng nghị')
})

it('shows the trusted badge to a seller who pays on time, and an expired exemption is not mentioned', async () => {
  api.get.mockResolvedValue({
    data: {
      data: finance({
        overdue_fee: '0.00',
        overdue_days: null,
        shop: { ...finance().shop, listing_blocked: false, is_trusted: true },
        policy: { ...finance().policy, new_shop_free_until: '2020-01-01T00:00:00.000000Z' },
      }),
    },
  })
  const w = mount(SellerFinanceView, { global: { plugins: [router()] } })
  await flushPromises()
  expect(w.find('[data-fee-overdue]').exists()).toBe(false)
  expect(w.get('[data-finance-trusted]').text()).toContain('Gian hàng uy tín')
  expect(w.get('[data-fee-policy]').text()).not.toContain('Gian hàng mới')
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

it('explains why a new listing was refused while the fee is overdue', () => {
  expect(
    domainError({ response: { status: 403, data: { code: 'FEE_LISTING_BLOCKED' } } }),
  ).toContain('chặn đăng tin mới vì phí sàn quá hạn')
  expect(domainError({ response: { status: 403, data: {} } })).toContain('Bạn không có quyền')
})
