import { mount, flushPromises } from '@vue/test-utils'
import * as reports from '../api/report.api'
import * as appeals from '../api/shopAppeal.api'
import ShopReportDecision from '../components/reports/ShopReportDecision.vue'
import ShopSanctions from '../components/seller/ShopSanctions.vue'

const context = {
  shop: { id: '2', name: 'Shop A', is_trusted: true, hidden: false, demoted: false },
  order: {
    id: '5',
    code: 'SHM-1',
    status: 'COMPLETED',
    total: '500000.00',
    created_at: '2026-12-01T10:00:00Z',
    items: [{ product_id: '9', name: 'Máy ảnh', price: '500000.00', quantity: 1 }],
  },
  return: null,
  log: [
    {
      table: 'shop_orders',
      action: 'order.completed',
      from: 'SHIPPING',
      to: 'COMPLETED',
      reason: null,
      at: '2026-12-02T10:00:00Z',
    },
  ],
  messages: [{ from: 'reporter', body: 'Shop chưa hoàn tiền', at: '2026-12-03T10:00:00Z' }],
  reports: [],
  sanctions: [],
}
const report = (over = {}) => ({
  id: '1',
  status: 'PENDING',
  evidence: ['/api/v1/reports/1/evidence/0'],
  ...over,
})

beforeEach(() => {
  vi.restoreAllMocks()
  vi.spyOn(reports, 'reportContext').mockResolvedValue(context)
  vi.spyOn(reports, 'decideReport').mockResolvedValue(report({ status: 'RESOLVED' }))
})

it('shows the administrator the order, the messages and the photos behind a shop report', async () => {
  const w = mount(ShopReportDecision, { props: { report: report() } })
  await flushPromises()
  expect(reports.reportContext).toHaveBeenCalledWith('1')
  expect(w.text()).toContain('Đơn SHM-1')
  expect(w.text()).toContain('Máy ảnh × 1')
  expect(w.text()).toContain('Người tố cáo: Shop chưa hoàn tiền')
  expect(w.find('img[alt="Ảnh bằng chứng 1"]').exists()).toBe(true)
})

it('asks for days with a timed sanction and sends the expected status and reason', async () => {
  const w = mount(ShopReportDecision, { props: { report: report() } })
  await flushPromises()
  expect(w.find('#shop-report-days').exists()).toBe(false)
  await w.get('input[value="HIDE"]').setValue()
  expect(w.find('#shop-report-days').exists()).toBe(true)
  await w.get('#shop-report-days').setValue('3')
  await w.get('#shop-report-reason').setValue('Không hoàn tiền sau khi nhận hàng')
  await w.get('form').trigger('submit')
  await flushPromises()
  expect(reports.decideReport).toHaveBeenCalledWith('1', {
    expected_status: 'PENDING',
    decision: 'HIDE',
    reason: 'Không hoàn tiền sau khi nhận hàng',
    days: 3,
  })
  expect(w.emitted('decided')[0][0].status).toBe('RESOLVED')

  await w.setProps({ report: report({ status: 'RESOLVED', admin_note: 'Đã ẩn 3 ngày' }) })
  await flushPromises()
  expect(w.find('form').exists()).toBe(false)
  expect(w.text()).toContain('Lý do quyết định: Đã ẩn 3 ngày')
})

it('lets the owner appeal a sanction once, by its id', async () => {
  const sanction = (over = {}) => ({
    id: '4',
    type: 'DEMOTE',
    reason: 'Không hoàn tiền',
    starts_at: '2026-12-01T10:00:00Z',
    ends_at: '2026-12-08T10:00:00Z',
    lifted_at: null,
    lift_reason: null,
    in_force: true,
    appeal: null,
    can_appeal: true,
    ...over,
  })
  vi.spyOn(appeals, 'getShopAppeal').mockResolvedValue({
    sanctions: [
      sanction(),
      sanction({ id: '3', type: 'WARNING', in_force: false, can_appeal: false }),
    ],
  })
  vi.spyOn(appeals, 'submitShopAppeal').mockResolvedValue({ id: '9' })
  const w = mount(ShopSanctions)
  await flushPromises()
  expect(w.text()).toContain('Giảm đề xuất')
  expect(w.text()).toContain('Cảnh cáo')
  expect(w.findAll('button').filter((b) => b.text() === 'Kháng nghị')).toHaveLength(1)
  await w.get('[data-sanction="4"] button').trigger('click')
  await w.get('textarea').setValue('Chúng tôi đã hoàn tiền đầy đủ cho người mua.')
  await w.get('form').trigger('submit')
  await flushPromises()
  expect(appeals.submitShopAppeal).toHaveBeenCalledWith(
    'Chúng tôi đã hoàn tiền đầy đủ cho người mua.',
    '4',
  )
  expect(w.emitted('changed')).toHaveLength(1)
})
