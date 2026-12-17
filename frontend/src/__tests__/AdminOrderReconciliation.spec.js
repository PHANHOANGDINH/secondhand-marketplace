import { mount, flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia, disposePinia } from 'pinia'
import { createRouter, createMemoryHistory } from 'vue-router'
import { useAuthStore } from '../stores/auth'
import applicationRouter from '../router'
import * as api from '../api/admin.api'
import AdminOrdersView from '../views/AdminOrdersView.vue'

// The order details never carry payment attempts: flagged ones come from the reconciliation queue.
const order = {
  id: '12',
  order_code: 'SHM-12',
  buyer: { id: '2', name: 'Dinh Phan' },
  overall_status: 'CANCELLED',
  total_amount: '1200000.00',
  created_at: '2026-12-01T02:00:00Z',
  shop_orders: [],
}
const payment = {
  id: '40',
  attempt_number: 1,
  method: 'ZALOPAY',
  status: 'CANCELLED',
  amount: '1200000.00',
  transaction_reference: 'PAY-40',
  gateway_transaction_id: 'ZP-1',
  created_at: '2026-12-01T02:00:00Z',
  reconciliation_open: true,
  can_resolve: true,
  can_keep_paid: false,
  order: { id: '12', order_code: 'SHM-12', has_other_paid_payment: false },
}
const list = (rows) => ({ data: rows, meta: { current_page: 1, last_page: 1, total: rows.length } })
const wrappers = [],
  pinias = []
async function setup(path) {
  const pinia = createPinia()
  pinias.push(pinia)
  setActivePinia(pinia)
  const auth = useAuthStore()
  auth.initialized = true
  auth.user = { id: '1', role: 'ADMIN', status: 'ACTIVE' }
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/admin/orders', component: { template: '<div />' } }],
  })
  await router.push(path)
  const wrapper = mount(AdminOrdersView, {
    attachTo: document.body,
    global: { plugins: [pinia, router] },
  })
  wrappers.push(wrapper)
  await flushPromises()
  return wrapper
}
beforeEach(() => {
  vi.restoreAllMocks()
  vi.spyOn(api, 'listAdminOrders').mockResolvedValue(list([order]))
  vi.spyOn(api, 'getAdminOrder').mockResolvedValue(order)
  vi.spyOn(api, 'listAdminPayments').mockResolvedValue(list([payment]))
  vi.spyOn(api, 'getAdminPayment').mockResolvedValue(structuredClone(payment))
  vi.spyOn(api, 'resolveReconciliation').mockResolvedValue({
    ...payment,
    status: 'REFUNDED',
    reconciliation_open: false,
    reconciliation_resolved_at: '2026-12-17T05:00:00Z',
    reconciliation_resolved_by: { id: '1', name: 'Admin' },
    reconciliation_note: 'Đã hoàn qua ZaloPay',
  })
})
afterEach(() => {
  wrappers.splice(0).forEach((wrapper) => wrapper.unmount())
  pinias.splice(0).forEach(disposePinia)
})

it('the old payments link lands on Orders filtered to what needs reconciling', async () => {
  const record = applicationRouter.getRoutes().find((route) => route.path === '/admin/payments')
  expect(record.redirect()).toEqual({ path: '/admin/orders', query: { reconciliation: 'open' } })
  expect(record.components).toBeFalsy()
  const wrapper = await setup('/admin/orders?reconciliation=1')
  expect(api.listAdminOrders).toHaveBeenLastCalledWith({
    page: 1,
    per_page: 20,
    reconciliation: 'open',
  })
  expect(wrapper.get('[name="reconciliation"]').element.value).toBe('open')
  expect(wrapper.text()).toContain('Đối soát thanh toán: Cần đối soát')
  await wrapper.get('[name="reconciliation"]').setValue('resolved')
  await wrapper.get('form').trigger('submit')
  await flushPromises()
  expect(api.listAdminOrders).toHaveBeenLastCalledWith({
    page: 1,
    per_page: 20,
    reconciliation: 'resolved',
  })
})

it('the order details settle a late ZaloPay payment in two steps and refresh the list', async () => {
  const wrapper = await setup('/admin/orders?order=12')
  const detail = wrapper.get('[data-order-detail]')
  expect(api.listAdminPayments).toHaveBeenCalledWith({
    order: '12',
    reconciliation: 'all',
    per_page: 100,
  })
  expect(detail.get('[data-order-reconciliation]').text()).toContain(
    'Đơn và yêu cầu trả hàng của đơn bị',
  )
  expect(api.getAdminPayment).toHaveBeenCalledWith('40')
  expect(detail.get('[data-payment-detail="40"]').text()).toContain('PAY-40')
  await detail.get('[data-resolve="40"]').trigger('click')
  await flushPromises()
  const dialog = document.querySelector('#reconciliation-dialog')
  expect(dialog).not.toBe(null)
  expect(document.querySelector('#outcome-keep').disabled).toBe(true)
  const note = document.querySelector('#reconciliation-note')
  note.value = 'Đã hoàn qua ZaloPay'
  note.dispatchEvent(new Event('input'))
  await flushPromises()
  document.querySelector('#reconciliation-form').dispatchEvent(new Event('submit'))
  await flushPromises()
  // The refund is recorded only after the explicit second confirmation.
  expect(api.resolveReconciliation).not.toHaveBeenCalled()
  expect(document.querySelector('[data-confirm-step]')).not.toBe(null)
  document.querySelector('#reconciliation-form').dispatchEvent(new Event('submit'))
  await flushPromises()
  expect(api.resolveReconciliation).toHaveBeenCalledWith('40', {
    outcome: 'REFUNDED_OUTSIDE',
    note: 'Đã hoàn qua ZaloPay',
    expected_status: 'CANCELLED',
  })
  expect(document.querySelector('#reconciliation-dialog')).toBe(null)
  const after = wrapper.get('[data-order-detail]')
  expect(after.text()).toContain('Đã ghi nhận đối soát')
  expect(after.text()).toContain('Người xử lý: Admin')
  expect(after.text()).not.toContain('Đơn và yêu cầu trả hàng của đơn bị')
  expect(after.find('[data-resolve]').exists()).toBe(false)
  expect(api.listAdminOrders).toHaveBeenCalledTimes(2)
})

it('a conflict keeps the dialog open with a reload hint', async () => {
  api.resolveReconciliation.mockRejectedValueOnce({ response: { status: 409, data: {} } })
  const wrapper = await setup('/admin/orders?order=12')
  await wrapper.get('[data-resolve="40"]').trigger('click')
  await flushPromises()
  document.querySelector('#outcome-refunded').click()
  const note = document.querySelector('#reconciliation-note')
  note.value = 'Ghi chú'
  note.dispatchEvent(new Event('input'))
  await flushPromises()
  for (let i = 0; i < 2; i++) {
    document.querySelector('#reconciliation-form').dispatchEvent(new Event('submit'))
    await flushPromises()
  }
  expect(document.querySelector('#reconciliation-dialog').textContent).toContain(
    'Giao dịch đã thay đổi hoặc đã được đối soát. Vui lòng tải lại.',
  )
  expect(api.listAdminOrders).toHaveBeenCalledTimes(1)
})

it('an order with nothing to reconcile shows no reconciliation section', async () => {
  api.listAdminPayments.mockResolvedValue(list([]))
  const wrapper = await setup('/admin/orders?order=12')
  expect(wrapper.find('[data-order-detail]').exists()).toBe(true)
  expect(wrapper.find('[data-order-reconciliation]').exists()).toBe(false)
  expect(api.getAdminPayment).not.toHaveBeenCalled()
})
