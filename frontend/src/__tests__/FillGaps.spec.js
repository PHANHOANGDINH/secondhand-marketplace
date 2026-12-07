import { afterEach, beforeEach, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'
import * as productApi from '../api/product.api'
import * as categoryApi from '../api/category.api'
import * as recommendationApi from '../api/recommendation.api'
import HomeHero from '../components/home/HomeHero.vue'
import ShopMoreListings from '../components/ShopMoreListings.vue'
import ProductSuggestions from '../components/ProductSuggestions.vue'
import ProductVideos from '../components/ProductVideos.vue'
import * as videoApi from '../api/productVideo.api'
import StaticPageView from '../views/StaticPageView.vue'
import NotFoundView from '../views/NotFoundView.vue'

const wrappers = []
const item = (id, photo = true) => ({
  id: String(id),
  name: `Món ${id}`,
  slug: `mon-${id}`,
  price: '100000.00',
  condition: 'GOOD',
  primary_image: photo ? { url: `/img/${id}.jpg` } : null,
})
async function mountAt(component, { props = {}, path = '/' } = {}) {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/:pathMatch(.*)*', component: { template: '<div />' } }],
  })
  await router.push(path)
  await router.isReady()
  const wrapper = mount(component, { props, global: { plugins: [createPinia(), router] } })
  wrappers.push(wrapper)
  await flushPromises()
  return { wrapper, router }
}
beforeEach(() => {
  vi.restoreAllMocks()
  vi.spyOn(categoryApi, 'listCategories').mockResolvedValue({ data: [] })
})
afterEach(() => {
  for (const wrapper of wrappers.splice(0)) wrapper.unmount()
})

it('hero fans out the three newest listings that have a photo, linking to each', async () => {
  vi.spyOn(productApi, 'listProducts').mockResolvedValue({
    data: [item(1), item(2, false), item(3), item(4), item(5)],
    meta: { total: 42 },
  })
  const { wrapper } = await mountAt(HomeHero)
  expect(productApi.listProducts).toHaveBeenCalledWith({ sort: 'newest', per_page: 12 })
  const cards = wrapper.findAll('[data-showcase] a')
  expect(cards.map((card) => card.attributes('href'))).toEqual([
    '/products/mon-1',
    '/products/mon-3',
    '/products/mon-4',
  ])
  expect(wrapper.get('[data-waiting]').text()).toContain('42')
})

it('hero shows neither fan nor count when the catalogue cannot be read', async () => {
  vi.spyOn(productApi, 'listProducts').mockRejectedValue(new Error('offline'))
  const { wrapper } = await mountAt(HomeHero)
  expect(wrapper.find('.home-banner-side').exists()).toBe(false)
})

it('"Cùng gian hàng" lists up to three other listings of the shop and hides when there are none', async () => {
  const spy = vi
    .spyOn(productApi, 'listProducts')
    .mockResolvedValue({ data: [item(1), item(2), item(3), item(4)] })
  const { wrapper } = await mountAt(ShopMoreListings, {
    props: { shopId: '9', shopSlug: 'shop-9', exclude: 'mon-2' },
  })
  expect(spy).toHaveBeenCalledWith({ shop: '9', sort: 'newest', per_page: 4 })
  expect(wrapper.findAll('.shop-more-item').map((a) => a.attributes('href'))).toEqual([
    '/products/mon-1',
    '/products/mon-3',
    '/products/mon-4',
  ])
  expect(wrapper.get('.shop-more-all').attributes('href')).toBe('/shops/shop-9')

  spy.mockResolvedValue({ data: [item(2)] })
  const alone = (await mountAt(ShopMoreListings, { props: { shopId: '9', exclude: 'mon-2' } }))
    .wrapper
  expect(alone.find('[data-shop-more]').exists()).toBe(false)
})

it('a short row of similar products ends with a link to browse further; a full row does not', async () => {
  const similar = vi.spyOn(recommendationApi, 'listSimilarProducts').mockResolvedValue([item(1)])
  const props = {
    title: 'Sản phẩm tương tự',
    slug: 'mon-0',
    fillTo: { path: '/products', query: { category: '7' } },
    fillLabel: 'Xem thêm Đàn phím',
  }
  const { wrapper } = await mountAt(ProductSuggestions, { props })
  const fill = wrapper.get('[data-suggestions-fill]')
  expect(fill.classes()).toContain('col-lg-9')
  expect(fill.get('a').attributes('href')).toBe('/products?category=7')
  expect(fill.text()).toContain('Xem thêm Đàn phím')

  similar.mockResolvedValue([item(1), item(2), item(3), item(4)])
  const full = (await mountAt(ProductSuggestions, { props })).wrapper
  expect(full.find('[data-suggestions-fill]').exists()).toBe(false)
})

it('one review video takes the whole row with its note beside it', async () => {
  vi.spyOn(videoApi, 'listProductVideos').mockResolvedValue({
    data: [
      { id: '1', title: 'Đánh thử', description: 'Âm thanh thật', url: '/v.mp4', poster_url: null },
    ],
  })
  const { wrapper } = await mountAt(ProductVideos, { props: { slug: 'mon-1' } })
  expect(wrapper.get('article').classes()).toContain('col-12')
  expect(wrapper.get('.product-video-card').classes()).toContain('is-single')
  expect(wrapper.get('.product-video-text').text()).toContain('Âm thanh thật')
  expect(wrapper.get('video').attributes('preload')).toBe('none')
})

it('help and about fill the last half-empty row with the next step; contact (even) does not', async () => {
  for (const [page, path, target] of [
    ['help', '/help', '/contact'],
    ['about', '/about', '/products'],
  ]) {
    const { wrapper } = await mountAt(StaticPageView, { props: { page }, path })
    expect(wrapper.get('[data-static-closing] a').attributes('href')).toBe(target)
  }
  const contact = (await mountAt(StaticPageView, { props: { page: 'contact' }, path: '/contact' }))
    .wrapper
  expect(contact.find('[data-static-closing]').exists()).toBe(false)
})

it('404 searches the catalogue and offers the main areas', async () => {
  const { wrapper, router } = await mountAt(NotFoundView, { path: '/khong-co' })
  expect(wrapper.findAll('.not-found-place').map((a) => a.attributes('href'))).toEqual([
    '/auctions',
    '/shops',
    '/help',
  ])
  await wrapper.get('#not-found-q').setValue('  đàn guitar ')
  await wrapper.get('form').trigger('submit')
  await flushPromises()
  expect(router.currentRoute.value.fullPath).toBe('/products?q=%C4%91%C3%A0n+guitar')
})
