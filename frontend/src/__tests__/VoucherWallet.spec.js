import { mount, flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createRouter, createMemoryHistory } from 'vue-router'
import api from '../api/axios'
import VoucherPicker from '../components/VoucherPicker.vue'
import MyVouchersView from '../views/MyVouchersView.vue'
import ShopVoucherStrip from '../components/ShopVoucherStrip.vue'
import VoucherMissionsPanel from '../components/VoucherMissionsPanel.vue'
import { useAuthStore } from '../stores/auth'
import { voucherSummary } from '../composables/productPresentation'

const router = () =>
  createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/:p(.*)*', component: { template: '<div />' } }],
  })
const option = (over = {}) => ({
  id: '1',
  code: 'GIAM50',
  scope: 'SHOP',
  type: 'FIXED',
  value: '50000.00',
  min_order: '100000.00',
  max_discount: null,
  ends_at: '2026-12-31T00:00:00Z',
  private: false,
  saved: false,
  usable: true,
  reason: null,
  discount: '50000.00',
  ...over,
})

beforeEach(() => {
  vi.restoreAllMocks()
  setActivePinia(createPinia())
  vi.spyOn(api, 'get')
  vi.spyOn(api, 'request')
})

it('describes vouchers in words', () => {
  expect(
    voucherSummary({
      type: 'PERCENT',
      value: '10.00',
      max_discount: '30000.00',
      min_order: '0.00',
    }),
  ).toBe('Giảm 10% (tối đa 30K)')
  expect(voucherSummary({ type: 'FIXED', value: '50000.00', min_order: '100000.00' })).toBe(
    'Giảm 50K · đơn từ 100K',
  )
})

it('lets the buyer tap a voucher, marks the best one and explains the blocked ones', async () => {
  const w = mount(VoucherPicker, {
    props: {
      options: [
        option(),
        option({ id: '2', code: 'QUA20', private: true, discount: '20000.00' }),
        option({
          id: '3',
          code: 'BIG',
          usable: false,
          reason: 'Đơn chưa đạt giá trị tối thiểu 1.000.000 ₫ để dùng mã này.',
        }),
      ],
    },
  })
  expect(w.get('[data-pick-voucher="GIAM50"]').text()).toContain('Giảm nhiều nhất')
  expect(w.get('[data-pick-voucher="QUA20"]').text()).toContain('Quà ưu đãi')
  expect(w.get('[data-pick-voucher="BIG"]').attributes('disabled')).toBeDefined()
  expect(w.get('[data-pick-voucher="BIG"]').text()).toContain('tối thiểu')
  await w.get('[data-pick-voucher="GIAM50"]').trigger('click')
  expect(w.emitted('pick')[0]).toEqual(['GIAM50'])
})

it('shows the wallet by state', async () => {
  const entry = (id, state, source = 'SAVED') => ({
    id,
    source,
    state,
    voucher: {
      code: `C${id}`,
      type: 'FIXED',
      value: '20000.00',
      min_order: '0.00',
      ends_at: '2026-12-31T00:00:00Z',
      shop: { name: 'Shop A', slug: 'shop-a' },
    },
  })
  api.get.mockResolvedValue({
    data: { data: [entry('1', 'USABLE'), entry('2', 'USABLE', 'MISSION'), entry('3', 'USED')] },
  })
  const w = mount(MyVouchersView, { global: { plugins: [router()] } })
  await flushPromises()
  expect(w.findAll('[data-wallet]')).toHaveLength(2)
  expect(w.get('[data-tab="USED"]').text()).toContain('(1)')
  expect(w.text()).toContain('Ưu đãi khách hàng')
  await w.get('[data-tab="USED"]').trigger('click')
  expect(w.findAll('[data-wallet]')).toHaveLength(1)
})

it('saves a shop voucher for a signed-in buyer and sends guests to sign in', async () => {
  api.get.mockResolvedValue({
    data: {
      data: [
        {
          id: '7',
          code: 'X',
          type: 'FIXED',
          value: '10000.00',
          min_order: '0.00',
          ends_at: '2026-12-31T00:00:00Z',
          saved: false,
        },
      ],
    },
  })
  const guest = mount(ShopVoucherStrip, {
    props: { slug: 'shop-a' },
    global: { plugins: [router()] },
  })
  await flushPromises()
  expect(guest.find('[data-save-voucher]').exists()).toBe(false)
  expect(guest.text()).toContain('Lưu')

  useAuthStore().user = { id: '5', name: 'An' }
  api.request.mockResolvedValue({ data: { data: { id: '1', source: 'SAVED' } } })
  const w = mount(ShopVoucherStrip, { props: { slug: 'shop-a' }, global: { plugins: [router()] } })
  await flushPromises()
  await w.get('[data-save-voucher]').trigger('click')
  await flushPromises()
  expect(api.request.mock.calls[0][0]).toMatchObject({
    method: 'post',
    url: '/api/v1/vouchers/7/save',
  })
  expect(w.text()).toContain('Đã lưu')
})

it('creates a customer offer from the dialog with decimal amounts and day bounds', async () => {
  api.get.mockResolvedValue({ data: { data: [] } })
  api.request.mockResolvedValue({ data: { data: { id: '1' } } })
  const w = mount(VoucherMissionsPanel, { attachTo: document.body })
  await flushPromises()
  // No offer yet: the empty state explains it and opens the dialog.
  expect(w.text()).toContain('Chưa có ưu đãi nào')
  await w.get('[data-offer-first]').trigger('click')
  const dialog = document.querySelector('#offer-dialog')
  const set = (selector, value) => {
    const input = dialog.querySelector(selector)
    input.value = value
    input.dispatchEvent(new Event('input', { bubbles: true }))
  }
  set('#mission-title', 'Mua 300k tặng 20k')
  set('#mission-start', '2026-12-01')
  set('#mission-end', '2026-12-31')
  dialog
    .querySelector('#offer-form')
    .dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }))
  await flushPromises()
  expect(api.request.mock.calls[0][0]).toMatchObject({
    method: 'post',
    url: '/api/v1/seller/voucher-missions',
    data: {
      title: 'Mua 300k tặng 20k',
      min_order_amount: '300000.00',
      reward_type: 'FIXED',
      reward_value: '20000.00',
      reward_min_order: '0.00',
      valid_days: 30,
      starts_at: '2026-12-01 00:00:00',
      ends_at: '2026-12-31 23:59:59',
    },
  })
  expect(document.querySelector('#offer-dialog')).toBeNull()
  expect(w.text()).toContain('Đã tạo ưu đãi.')
  w.unmount()
})
