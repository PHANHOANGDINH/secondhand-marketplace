import { mount, flushPromises } from '@vue/test-utils'
import { createPinia } from 'pinia'
import { createRouter, createMemoryHistory } from 'vue-router'
import CategoryPicker from '../components/seller/CategoryPicker.vue'
import CategorySuggestions from '../components/admin/CategorySuggestions.vue'
import SellerProductEditor from '../components/seller/SellerProductEditor.vue'
import * as categoryApi from '../api/category.api'
import * as catalog from '../api/catalogOptions'
import * as products from '../api/product.api'
import * as shops from '../api/shop.api'

const options = [
  { value: '1', label: 'Điện tử' },
  { value: '2', label: '— Laptop' },
  { value: '3', label: '— Điện thoại' },
  { value: '4', label: 'Gia dụng' },
  { value: '5', label: '— Bàn ghế' },
  { value: '9', label: 'Khác', other: true },
]

afterEach(() => vi.restoreAllMocks())

describe('CategoryPicker', () => {
  const picker = (props = {}) =>
    mount(CategoryPicker, { props: { modelValue: '', options, required: true, ...props } })
  const type = async (w, text) => {
    const input = w.get('[data-category-search]')
    await input.trigger('focus')
    input.element.value = text
    await input.trigger('input')
  }

  it('lists the whole tree on focus, with the parents in bold and "Khác" last', async () => {
    const w = picker()
    await w.get('[data-category-search]').trigger('focus')
    const rows = w.findAll('[role="option"]')
    expect(rows.map((row) => row.text())).toEqual([
      'Điện tử',
      'Laptop',
      'Điện thoại',
      'Gia dụng',
      'Bàn ghế',
      'Khác',
    ])
    expect(rows[0].classes()).toContain('is-root')
    expect(w.get('[data-category-search]').attributes('aria-expanded')).toBe('true')
  })

  it('filters as the seller types, without accents, and shows the full path', async () => {
    const w = picker()
    await type(w, 'dien thoai')
    const rows = w.findAll('[role="option"]')
    expect(rows.map((row) => row.text())).toEqual(['Điện tử › Điện thoại'])
    await w.get('[data-category-option="3"]').trigger('mousedown')
    expect(w.emitted('update:modelValue').at(-1)).toEqual(['3'])
    await w.setProps({ modelValue: '3' })
    expect(w.get('[data-category-search]').element.value).toBe('Điện tử › Điện thoại')
    expect(w.get('[data-category-search]').attributes('aria-expanded')).toBe('false')
  })

  it('picks with the keyboard and Enter never submits the form', async () => {
    const w = picker()
    await type(w, 'ban')
    const input = w.get('[data-category-search]')
    const enter = new KeyboardEvent('keydown', { key: 'Enter', cancelable: true })
    input.element.dispatchEvent(enter)
    expect(enter.defaultPrevented).toBe(true)
    expect(w.emitted('update:modelValue').at(-1)).toEqual(['5'])
  })

  it('offers "Khác" with the typed name when no category fits', async () => {
    const w = picker()
    await type(w, 'Đồ cổ')
    expect(w.find('[data-category-option="1"]').exists()).toBe(false)
    const suggest = w.get('[data-category-option="suggest"]')
    expect(suggest.text()).toContain('Chọn Khác và ghi “Đồ cổ”')
    await suggest.trigger('mousedown')
    expect(w.emitted('update:modelValue').at(-1)).toEqual(['9'])
    expect(w.emitted('suggest').at(-1)).toEqual(['Đồ cổ'])
  })

  it('puts the typed text back to the chosen category when the seller leaves without picking', async () => {
    const w = picker({ modelValue: '2' })
    await type(w, 'xyz')
    await w.get('[data-category-search]').trigger('blur')
    expect(w.get('[data-category-search]').element.value).toBe('Điện tử › Laptop')
    expect(w.emitted('update:modelValue')).toBeUndefined()
  })
})

it('sends the suggested category name only for an item filed under "Khác"', async () => {
  vi.spyOn(shops, 'getSellerShop').mockResolvedValue({ id: '5', name: 'Shop', status: 'ACTIVE' })
  vi.spyOn(catalog, 'categoryOptions').mockResolvedValue(options)
  const created = {
    id: '10',
    name: 'Bình gốm',
    description: 'Cũ',
    price: '300000.00',
    stock_quantity: 1,
    condition: 'GOOD',
    category: { id: '9', name: 'Khác' },
    category_suggestion: 'Đồ cổ',
    shop: { id: '5', name: 'Shop' },
    shop_status: 'ACTIVE',
    status: 'DRAFT',
    can_edit: true,
    images: [],
    updated_at: '2026-12-19T08:00:00Z',
  }
  vi.spyOn(products, 'createProduct').mockResolvedValue(created)
  vi.spyOn(products, 'getSellerProduct').mockResolvedValue(created)
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/:p(.*)*', component: { template: '<div />' } }],
  })
  await router.push('/seller/products/create')
  const w = mount(SellerProductEditor, {
    props: { embedded: true },
    global: { plugins: [createPinia(), router] },
  })
  await flushPromises()
  expect(w.find('input[name=category_suggestion]').exists()).toBe(false)
  await w.get('input[name=name]').setValue('Bình gốm')
  await w.get('textarea[name=description]').setValue('Cũ')
  const input = w.get('[data-category-search]')
  await input.trigger('focus')
  input.element.value = 'Đồ cổ'
  await input.trigger('input')
  await w.get('[data-category-option="suggest"]').trigger('mousedown')
  expect(w.get('input[name=category_suggestion]').element.value).toBe('Đồ cổ')
  expect(w.get('[data-category-other-note]').text()).toContain('Quản trị viên sẽ tạo danh mục')
  await w.get('input[name=price]').setValue('300000')
  await w.get('form').trigger('submit')
  await flushPromises()
  expect(products.createProduct.mock.calls[0][0]).toMatchObject({
    category_id: '9',
    category_suggestion: 'Đồ cổ',
  })
})

it('lets an administrator turn a suggested name into a category and move the items', async () => {
  const pending = {
    other_category: { id: '9', name: 'Khác' },
    unnamed: 1,
    groups: [
      {
        key: 'đồ cổ',
        suggestion: 'Đồ cổ',
        count: 2,
        products: [
          { id: '1', name: 'Bình gốm', slug: 'binh-gom' },
          { id: '2', name: 'Đồng xu', slug: 'dong-xu' },
        ],
      },
    ],
  }
  vi.spyOn(categoryApi, 'listCategorySuggestions')
    .mockResolvedValueOnce(pending)
    .mockResolvedValue({ ...pending, groups: [] })
  vi.spyOn(catalog, 'categoryOptions').mockResolvedValue(options)
  const place = vi.spyOn(categoryApi, 'placeCategorySuggestion').mockResolvedValue({ moved: 2 })
  const w = mount(CategorySuggestions)
  await flushPromises()
  const row = w.get('[data-suggestion="đồ cổ"]')
  expect(row.text()).toContain('2 sản phẩm')
  expect(row.text()).toContain('Bình gốm, Đồng xu')
  await row.get('[data-suggestion-open]').trigger('click')
  expect(w.get('[data-suggestion-name]').element.value).toBe('Đồ cổ')
  // "Khác" is never a target.
  expect(w.get('[data-suggestion-parent]').text()).not.toContain('Khác')
  await w.get('[data-suggestion-parent]').setValue('4')
  await w.get('[data-suggestion-form]').trigger('submit')
  await flushPromises()
  expect(place).toHaveBeenCalledWith({
    key: 'đồ cổ',
    name: 'Đồ cổ',
    parent_id: '4',
    reason: 'Người bán đề xuất "Đồ cổ" (2 sản phẩm).',
  })
  expect(w.emitted('changed')).toHaveLength(1)
  expect(w.get('[data-no-suggestions]').text()).toContain('Chưa có đề xuất nào.')
  expect(w.text()).toContain('báo cho người bán')
})
