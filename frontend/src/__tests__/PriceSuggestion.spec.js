import { mount, flushPromises } from '@vue/test-utils'
import api from '../api/axios'
import PriceSuggestion from '../components/seller/PriceSuggestion.vue'

beforeEach(() => {
  vi.restoreAllMocks()
  vi.spyOn(api, 'get')
})

it('asks for similar prices and offers the middle one', async () => {
  api.get.mockResolvedValue({
    data: {
      data: {
        enough: true,
        low: '7500000.00',
        median: '8000000.00',
        high: '8500000.00',
        sample_size: 4,
        sold_count: 4,
        listed_count: 1,
        from_sold: true,
        basis: 'similar_name',
        condition_matched: true,
        examples: [
          { name: 'iPhone 12 128GB', price: '8000000.00', kind: 'SOLD', condition: 'GOOD' },
        ],
      },
    },
  })
  const w = mount(PriceSuggestion, {
    props: { categoryId: '3', condition: 'GOOD', name: 'iPhone 12', productId: '9' },
  })
  await w.get('button').trigger('click')
  await flushPromises()
  expect(api.get).toHaveBeenCalledWith('/api/v1/seller/price-suggestion', {
    params: { category_id: '3', condition: 'GOOD', name: 'iPhone 12', exclude_id: '9' },
  })
  expect(w.text()).toContain('món đã bán thật')
  expect(w.text()).toContain('cùng tình trạng')
  await w.get('[data-use-price]').trigger('click')
  expect(w.emitted('use')[0]).toEqual(['8000000.00'])
})

it('says when there is not enough data and needs a category first', async () => {
  const empty = mount(PriceSuggestion, { props: { categoryId: '' } })
  expect(empty.get('button').attributes('disabled')).toBeDefined()
  api.get.mockResolvedValue({ data: { data: { enough: false, sample_size: 1, minimum: 3 } } })
  const w = mount(PriceSuggestion, { props: { categoryId: '3' } })
  await w.get('button').trigger('click')
  await flushPromises()
  expect(w.text()).toContain('Chưa đủ dữ liệu')
  expect(w.find('[data-use-price]').exists()).toBe(false)
})
