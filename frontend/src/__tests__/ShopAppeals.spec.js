import { mount, flushPromises } from '@vue/test-utils'
import { createRouter, createMemoryHistory } from 'vue-router'
import api from '../api/axios'
import ShopAppealPanel from '../components/seller/ShopAppealPanel.vue'
import ShopLockedBadge from '../components/ui/ShopLockedBadge.vue'
import AdminShopAppealsView from '../views/AdminShopAppealsView.vue'

const router = () =>
  createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/:p(.*)*', component: { template: '<div />' } }],
  })
const mountWith = (component, props = {}) =>
  mount(component, { props, global: { plugins: [router()] } })
const overview = (over = {}) => ({
  shop_status: 'SUSPENDED',
  moderation_reason: 'Bán hàng giả',
  violations: [
    {
      id: '1',
      target_type: 'PRODUCT',
      target_name: 'Đồng hồ',
      reason: 'COUNTERFEIT',
      handled_at: '2026-11-20T10:00:00Z',
    },
  ],
  next_appeal_at: null,
  can_appeal: true,
  appeals: [],
  ...over,
})
const appeal = (over = {}) => ({
  id: '9',
  status: 'PENDING',
  message: 'Đã gỡ tin vi phạm',
  admin_note: null,
  created_at: '2026-11-28T10:00:00Z',
  shop: {
    id: '4',
    name: 'Shop A',
    slug: 'shop-a',
    status: 'SUSPENDED',
    moderation_reason: 'Bán hàng giả',
  },
  owner: { id: '2', name: 'An', email: 'an@example.test' },
  ...over,
})

beforeEach(() => {
  vi.restoreAllMocks()
  vi.spyOn(api, 'get')
  vi.spyOn(api, 'request')
})

it('shows the owner why the shop is closed and sends an appeal', async () => {
  api.get.mockImplementation((url) =>
    Promise.resolve({ data: url.includes('csrf') ? {} : { data: overview() } }),
  )
  const w = mountWith(ShopAppealPanel)
  await flushPromises()
  expect(w.text()).toContain('Lý do khóa: Bán hàng giả')
  expect(w.text()).toContain('Đồng hồ')
  api.request.mockResolvedValue({ data: { data: appeal() } })
  api.get.mockImplementation((url) =>
    Promise.resolve({
      data: url.includes('csrf')
        ? {}
        : { data: overview({ can_appeal: false, appeals: [appeal()] }) },
    }),
  )
  await w.get('textarea').setValue('Tôi đã gỡ toàn bộ tin vi phạm và bổ sung hóa đơn.')
  await w.get('form').trigger('submit')
  await flushPromises()
  expect(api.request.mock.calls[0][0]).toMatchObject({
    method: 'post',
    url: '/api/v1/seller/shop/appeals',
    data: { message: 'Tôi đã gỡ toàn bộ tin vi phạm và bổ sung hóa đơn.' },
  })
  expect(w.find('form').exists()).toBe(false)
  expect(w.text()).toContain('đang chờ quản trị viên xem xét')
})

it('tells the owner when they may appeal again', async () => {
  api.get.mockResolvedValue({
    data: {
      data: overview({
        can_appeal: false,
        next_appeal_at: '2026-11-30T10:00:00Z',
        appeals: [appeal({ status: 'REJECTED', admin_note: 'Chưa gỡ hết' })],
      }),
    },
  })
  const w = mountWith(ShopAppealPanel)
  await flushPromises()
  expect(w.text()).toContain('Bạn có thể gửi lại yêu cầu từ')
  expect(w.text()).toContain('Quản trị viên: Chưa gỡ hết')
})

it('labels listings hidden by a suspended shop', () => {
  expect(
    mount(ShopLockedBadge, {
      props: { product: { status: 'ACTIVE', shop_status: 'SUSPENDED' } },
    }).text(),
  ).toBe('Bị khóa theo gian hàng')
  expect(
    mount(ShopLockedBadge, {
      props: { product: { status: 'ACTIVE', shop_status: 'ACTIVE' } },
    }).text(),
  ).toBe('')
  expect(
    mount(ShopLockedBadge, {
      props: { product: { status: 'SOLD', shop_status: 'SUSPENDED' } },
    }).text(),
  ).toBe('')
})

it('lets an administrator reopen a shop with a reason', async () => {
  api.get.mockResolvedValue({ data: { data: [appeal()], meta: { current_page: 1, last_page: 1 } } })
  api.request.mockResolvedValue({ data: { data: appeal({ status: 'APPROVED' }) } })
  const w = mountWith(AdminShopAppealsView)
  await flushPromises()
  expect(api.get).toHaveBeenCalledWith('/api/v1/admin/shop-appeals', {
    params: { page: 1, per_page: 20, status: 'PENDING' },
  })
  expect(w.get('[data-approve]').attributes('disabled')).toBeDefined()
  await w.get('textarea').setValue('Đã kiểm tra, tin vi phạm đã gỡ')
  await w.get('[data-approve]').trigger('click')
  await flushPromises()
  expect(api.request.mock.calls[0][0]).toMatchObject({
    url: '/api/v1/admin/shop-appeals/9/decide',
    data: {
      expected_status: 'PENDING',
      decision: 'APPROVED',
      reason: 'Đã kiểm tra, tin vi phạm đã gỡ',
    },
  })
})
