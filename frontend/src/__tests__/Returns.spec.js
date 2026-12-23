import { mount, flushPromises } from '@vue/test-utils'
import { createRouter, createMemoryHistory } from 'vue-router'
import api from '../api/axios'
import ReturnPanel from '../components/returns/ReturnPanel.vue'
import ReturnCard from '../components/returns/ReturnCard.vue'
import ReturnsView from '../views/ReturnsView.vue'

const router = () =>
  createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/:p(.*)*', component: { template: '<div />' } }],
  })
const mountWith = (component, props) => mount(component, { props, global: { plugins: [router()] } })
const item = (quote = {}) => ({
  id: '11',
  product_name: 'Máy ảnh Fujifilm',
  product_image_url: '/p.jpg',
  quantity: 1,
  return_quote: {
    eligible: true,
    deadline: '2026-12-01T10:00:00.000Z',
    paid_amount: '500000.00',
    buyer_fee: '50000.00',
    seller_fault_only: false,
    ...quote,
  },
})
const ret = (over = {}) => ({
  id: '7',
  order_id: '3',
  shop_order_id: '5',
  order_code: 'SHM-1',
  payment_method: 'COD',
  shop: { id: '2', name: 'Shop A' },
  product_name: 'Máy ảnh Fujifilm',
  product_image_url: '/p.jpg',
  status: 'REQUESTED',
  reason: 'CHANGED_MIND',
  description: 'Không cần nữa',
  quantity: 1,
  item_amount: '500000.00',
  fee_payer: 'BUYER',
  fee_amount: '50000.00',
  refund_amount: '450000.00',
  evidence_urls: [],
  respond_by: '2026-12-01T10:00:00.000Z',
  actions: ['approve', 'reject'],
  ...over,
})

beforeEach(() => {
  vi.restoreAllMocks()
  vi.spyOn(api, 'get').mockResolvedValue({ data: {} })
  vi.spyOn(api, 'request')
})

it('lets the buyer ask for a return and shows the fee for a change of mind', async () => {
  api.request.mockResolvedValue({ data: { data: ret() } })
  const w = mountWith(ReturnPanel, {
    part: { id: '5', payment_method: 'COD', items: [item()], returns: [] },
  })
  await w.get('[data-ask-return="11"]').trigger('click')
  const form = w.get('[data-return-form="11"]')
  await form.get('select').setValue('CHANGED_MIND')
  expect(form.text()).toContain('50.000')
  expect(form.text()).toContain('450.000')
  await form.get('select').setValue('DAMAGED')
  expect(form.text()).toContain('Miễn phí trả hàng')
  expect(form.get('input[type="file"]').attributes('required')).toBeDefined()
  await form.get('select').setValue('CHANGED_MIND')
  await form.get('textarea').setValue('Mình không còn cần món này nữa.')
  await form.get('input[maxlength="255"]').setValue('VCB 0123 NGUYEN VAN A')
  await form.trigger('submit')
  await flushPromises()
  const call = api.request.mock.calls[0][0]
  expect(call).toMatchObject({ method: 'post', url: '/api/v1/order-items/11/returns' })
  expect(call.data.get('reason')).toBe('CHANGED_MIND')
  expect(call.data.get('refund_account')).toBe('VCB 0123 NGUYEN VAN A')
  expect(w.emitted('changed')).toHaveLength(1)
})

it('limits auction lines to seller-fault reasons and hides lines outside the window', () => {
  const w = mountWith(ReturnPanel, {
    part: {
      id: '5',
      payment_method: 'ZALOPAY',
      items: [item({ seller_fault_only: true }), { ...item({ eligible: false }), id: '12' }],
      returns: [],
    },
  })
  expect(w.find('[data-ask-return="12"]').exists()).toBe(false)
  return w
    .get('[data-ask-return="11"]')
    .trigger('click')
    .then(() => {
      const options = w.findAll('[data-return-form="11"] option').map((o) => o.attributes('value'))
      expect(options).not.toContain('CHANGED_MIND')
      // The seller transfers the refund, ZaloPay orders too: the buyer gives a bank account.
      expect(w.find('[data-return-form="11"] input[maxlength="255"]').exists()).toBe(true)
    })
})

it('asks the seller for a reason before rejecting and sends the expected status', async () => {
  api.request.mockResolvedValue({ data: { data: ret({ status: 'REJECTED', actions: [] }) } })
  const w = mountWith(ReturnCard, { ret: ret(), role: 'seller' })
  expect(w.text()).toContain('Chờ người bán phản hồi')
  expect(w.text()).toContain('−50.000')
  await w.get('[data-return-action="reject"]').trigger('click')
  expect(w.get('textarea').attributes('required')).toBeDefined()
  await w.get('textarea').setValue('Hàng đúng mô tả')
  await w.get('form').trigger('submit')
  await flushPromises()
  expect(api.request.mock.calls[0][0]).toMatchObject({
    url: '/api/v1/seller/returns/7/actions',
    data: { action: 'reject', expected_status: 'REQUESTED', reason: 'Hàng đúng mô tả' },
  })
  expect(w.emitted('updated')[0][0].status).toBe('REJECTED')
})

it('shows an administrator a return without any step to take', () => {
  const w = mountWith(ReturnCard, {
    ret: ret({ status: 'DISPUTED', actions: [], dispute_reason: 'Máy nứt' }),
    role: 'admin',
    showOrder: true,
  })
  // An older dispute keeps its text; the request is back with the seller.
  expect(w.text()).toContain('Khiếu nại: Máy nứt')
  expect(w.find('[data-return-action]').exists()).toBe(false)
  expect(w.text()).not.toContain('Ai chịu phí')
})

it('lets the seller confirm the refund of an online payment with a reference', async () => {
  api.request.mockResolvedValue({ data: { data: ret({ status: 'REFUNDED', actions: [] }) } })
  const w = mountWith(ReturnCard, {
    ret: ret({ status: 'RECEIVED', payment_method: 'ZALOPAY', actions: ['refund'] }),
    role: 'seller',
  })
  expect(w.text()).toContain('Đơn ZaloPay cũ: bạn chuyển khoản hoàn cho người mua')
  expect(w.text()).not.toContain('sàn trả lại')
  await w.get('[data-return-action="refund"]').trigger('click')
  await w.get('input[maxlength="100"]').setValue('CK-1')
  await w.get('form').trigger('submit')
  await flushPromises()
  expect(api.request.mock.calls[0][0]).toMatchObject({
    url: '/api/v1/seller/returns/7/actions',
    data: { action: 'refund', expected_status: 'RECEIVED', reference: 'CK-1' },
  })
})

it('opens the admin list on every status, to look only', async () => {
  api.get.mockResolvedValue({
    data: {
      data: [ret({ status: 'DISPUTED', actions: [] })],
      meta: { current_page: 1, last_page: 1 },
    },
  })
  const w = mountWith(ReturnsView, { admin: true })
  await flushPromises()
  expect(api.get).toHaveBeenCalledWith('/api/v1/admin/returns', {
    params: { page: 1, per_page: 20 },
  })
  expect(w.findAll('[data-return]')).toHaveLength(1)
  expect(w.text()).toContain('tố cáo gian hàng')
})
