import { mount, flushPromises } from '@vue/test-utils'
import api from '../api/axios'
import ServicePurchases from '../components/admin/ServicePurchases.vue'
import AnnouncementsPanel from '../components/admin/content/AnnouncementsPanel.vue'

const row = (id, over = {}) => ({
  id: String(id),
  status: 'PAID',
  amount: '30000.00',
  package: { name: 'Tin Ưu Tiên 3 ngày', type: 'PRIORITY' },
  shop: { id: '1', name: 'Tiệm Lan Anh' },
  product: { name: 'Máy ảnh', slug: 'may-anh' },
  created_at: '2026-12-10T05:00:00Z',
  paid_at: '2026-12-10T05:01:00Z',
  boost_status: 'ACTIVE',
  refundable: true,
  refusal: null,
  zalopay: true,
  refund: null,
  ...over,
})
let rows, sent, answer
beforeEach(() => {
  vi.restoreAllMocks()
  sent = []
  rows = [
    row(1),
    row(2, { refundable: false, refusal: 'Dịch vụ đã chạy nên không hoàn tiền.' }),
    row(3, { zalopay: false }),
    row(4, { status: 'REFUNDED', refundable: false, refusal: 'Lượt mua này đã được hoàn tiền.', refund: { status: 'DONE', method: 'ZALOPAY', reason: 'Mua nhầm' } }),
  ]
  answer = { purchase_status: 'REFUNDED', refund: { status: 'DONE', method: 'ZALOPAY', message: null } }
  vi.spyOn(api, 'get').mockImplementation(async (url, { params } = {}) => {
    sent.push({ get: url, params })
    if (url.endsWith('admin/service-purchases')) return { data: { data: rows, meta: { current_page: 1, last_page: 1, total: rows.length, open_refunds: 1 } } }
    if (url.endsWith('admin/content/announcements')) return { data: { data: [] } }
    return { data: { data: [] } }
  })
  vi.spyOn(api, 'request').mockImplementation(async (request) => {
    sent.push(request)
    return { data: { data: request.url.includes('/refund') ? answer : { ...request.data, id: '9', updated_at: '2026-12-10T05:00:00Z' } } }
  })
})

it('lists the purchases of the month and refunds one not started, with a reason, through ZaloPay', async () => {
  const wrapper = mount(ServicePurchases, { props: { month: '2026-12' } })
  await flushPromises()
  expect(sent[0].params).toEqual({ page: 1, month: '2026-12' })
  expect(wrapper.get('[data-open-refunds]').text()).toContain('1 lượt hoàn tiền chưa xong')
  expect(wrapper.find('[data-refund="2"]').exists()).toBe(false)
  expect(wrapper.get('[data-purchase-row="2"]').text()).toContain('Dịch vụ đã chạy nên không hoàn tiền.')
  expect(wrapper.find('[data-refund="4"]').exists()).toBe(false)
  expect(wrapper.get('[data-purchase-row="4"] [data-refund-state]').text()).toContain('Đã hoàn tiền')
  await wrapper.get('[data-refund="1"]').trigger('click')
  const form = wrapper.get('[data-refund-form]')
  expect(form.get('textarea').attributes('required')).toBeDefined()
  expect(form.text()).toContain('ZaloPay sẽ hoàn 30.000')
  await form.get('textarea').setValue('  Người bán mua nhầm gói  ')
  await form.trigger('submit')
  await flushPromises()
  expect(sent.find((call) => call.method === 'post')).toMatchObject({
    url: '/api/v1/admin/service-purchases/1/refund',
    data: { expected_status: 'PAID', reason: 'Người bán mua nhầm gói', manual: false },
  })
  expect(wrapper.text()).toContain('Đã hoàn 30.000')
  expect(wrapper.emitted('refunded')).toHaveLength(1)
})

it('without ZaloPay only a refund paid by hand can be recorded, and a refusal from ZaloPay is told', async () => {
  const wrapper = mount(ServicePurchases, { props: { month: '2026-12' } })
  await flushPromises()
  await wrapper.get('[data-refund="3"]').trigger('click')
  const box = wrapper.get('[data-refund-form] input[type="checkbox"]')
  expect([box.element.checked, box.attributes('disabled')]).toEqual([true, ''])
  expect(wrapper.get('[data-refund-form]').text()).toContain('Sàn chỉ ghi nhận')
  answer = { purchase_status: 'PAID', refund: { status: 'FAILED', method: 'ZALOPAY', message: 'Giao dịch thất bại' } }
  await wrapper.get('[data-refund-form] textarea').setValue('Chuyển khoản ngân hàng')
  await wrapper.get('[data-refund-form]').trigger('submit')
  await flushPromises()
  expect(sent.find((call) => call.method === 'post').data.manual).toBe(true)
  expect(wrapper.text()).toContain('ZaloPay chưa hoàn được tiền: Giao dịch thất bại')
})

it('filters the refunds still to finish', async () => {
  const wrapper = mount(ServicePurchases, { props: { month: '2026-12' } })
  await flushPromises()
  await wrapper.get('[data-open-refunds] button').trigger('click')
  await flushPromises()
  expect(sent.filter((call) => call.get).at(-1).params).toEqual({ page: 1, month: '2026-12', status: 'REFUND_OPEN' })
})

it('saves the priority of an announcement', async () => {
  const wrapper = mount(AnnouncementsPanel)
  await flushPromises()
  await wrapper.get('[data-new-announcement]').trigger('click')
  await wrapper.get('#announcement-message').setValue('Bảo trì tối nay')
  await wrapper.get('#announcement-priority').setValue('7')
  await wrapper.get('#announcement-ends').setValue('2027-01-01T10:00')
  await wrapper.get('[data-announcement-form]').trigger('submit')
  await flushPromises()
  const saved = sent.find((call) => call.method === 'post')
  expect(saved.url).toBe('/api/v1/admin/content/announcements')
  expect(saved.data).toMatchObject({ message: 'Bảo trì tối nay', priority: 7 })
  expect(wrapper.text()).toContain('mức ưu tiên cao hơn')
})
