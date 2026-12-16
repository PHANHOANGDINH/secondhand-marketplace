import { mount, flushPromises } from '@vue/test-utils'
import { createPinia } from 'pinia'
import { createRouter, createMemoryHistory } from 'vue-router'
import api from '../api/axios'
import ForYouSuggestions from '../components/ForYouSuggestions.vue'

const product = (id, slug, shop = { id: '2', name: 'Tiệm Cũ', slug: 'tiem-cu' }) => ({
  id,
  name: `Món ${id}`,
  slug,
  price: '300000.00',
  condition: 'GOOD',
  is_wishlisted: false,
  published_at: '2026-12-01T09:00:00Z',
  shop,
})
const mountBlock = async (props = {}) => {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/:p(.*)*', component: { template: '<div />' } }],
  })
  await router.push('/')
  const w = mount(ForYouSuggestions, { props, global: { plugins: [createPinia(), router] } })
  await flushPromises()
  return w
}

beforeEach(() => {
  vi.restoreAllMocks()
  vi.spyOn(api, 'get')
})

it('shows products and shops picked from the last actions, without the product on screen', async () => {
  api.get.mockResolvedValue({
    data: {
      data: {
        personalized: true,
        products: [product('1', 'dang-xem'), product('2', 'ong-kinh'), product('3', 'den-ban')],
        shops: [
          { id: '9', name: 'Máy Ảnh Xưa', slug: 'may-anh-xua', is_trusted: true },
          { id: '8', name: 'Đồ Gỗ', slug: 'do-go', is_trusted: false },
        ],
      },
    },
  })
  const w = await mountBlock({ exclude: 'dang-xem', limit: 2 })
  expect(api.get.mock.calls[0][0]).toBe('/api/v1/suggestions/for-you')
  expect(api.get.mock.calls[0][1]).toEqual({ params: { limit: 3 } })
  expect(w.get('#for-you-title').text()).toBe('Gợi ý cho bạn')
  expect(w.get('[data-for-you-note]').text()).toContain('vừa xem, tìm và thêm vào giỏ')
  expect(w.text()).not.toContain('Món 1')
  expect(w.text()).toContain('Món 2')
  expect(w.text()).toContain('Món 3')
  expect(w.get('[data-for-you-shop="9"]').attributes('href')).toBe('/shops/may-anh-xua')
  expect(w.get('[data-for-you-shop="9"] [data-trusted-shop]').exists()).toBe(true)
  expect(w.find('[data-for-you-shop="8"] [data-trusted-shop]').exists()).toBe(false)
})

it('tells guests and new users the list is best sellers and new listings', async () => {
  api.get.mockResolvedValue({
    data: { data: { personalized: false, products: [product('4', 'moi')], shops: [] } },
  })
  const w = await mountBlock()
  expect(w.get('[data-for-you-note]').text()).toBe('Món bán chạy và mới đăng trên sàn.')
  expect(w.find('.for-you-shops').exists()).toBe(false)
})

it('stays hidden when there is nothing to suggest or the request fails, and asks again for another product', async () => {
  api.get.mockResolvedValue({ data: { data: { personalized: false, products: [], shops: [] } } })
  const empty = await mountBlock()
  expect(empty.find('[data-for-you]').exists()).toBe(false)

  api.get.mockRejectedValue(new Error('offline'))
  const failed = await mountBlock({ reloadKey: 1 })
  expect(failed.find('[data-for-you]').exists()).toBe(false)
  api.get.mockResolvedValue({
    data: { data: { personalized: true, products: [product('5', 'khac')], shops: [] } },
  })
  await failed.setProps({ reloadKey: 2 })
  await flushPromises()
  expect(failed.get('[data-for-you]').text()).toContain('Món 5')
})
