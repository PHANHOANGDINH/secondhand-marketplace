import { mount, flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createRouter, createMemoryHistory } from 'vue-router'
import api from '../api/axios'
import OfferPanel from '../components/offers/OfferPanel.vue'
import OfferCard from '../components/offers/OfferCard.vue'
import OffersView from '../views/OffersView.vue'
import { useAuthStore } from '../stores/auth'
import { useCartStore } from '../stores/cart'

const router = () =>
  createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/:p(.*)*', component: { template: '<div />' } }],
  })
const product = { id: '7', slug: 'may-anh', name: 'Máy ảnh', price: '500000.00', stock_quantity: 1 }
const offer = (over = {}) => ({
  id: '3',
  status: 'PENDING',
  quantity: 1,
  list_price: '500000.00',
  buyer_price: '400000.00',
  seller_price: null,
  agreed_price: null,
  message: 'Bớt chút nhé',
  seller_note: null,
  held: false,
  rounds: 1,
  expires_at: '2026-12-01T10:00:00Z',
  order_id: null,
  actions: ['cancel'],
  product: { id: '7', name: 'Máy ảnh', slug: 'may-anh', price: '500000.00', image_url: null },
  shop: { id: '1', name: 'Shop A', slug: 'shop-a' },
  buyer: null,
  ...over,
})
const state = (over = {}) => ({ offer: null, held_for_others: 0, available: 1, ...over })

beforeEach(() => {
  vi.restoreAllMocks()
  setActivePinia(createPinia())
  vi.spyOn(api, 'get').mockResolvedValue({ data: { data: state() } })
  vi.spyOn(api, 'request')
})

it('lets a buyer offer a price and then shows the negotiation', async () => {
  useAuthStore().user = { id: '2', name: 'An' }
  api.request.mockResolvedValueOnce({ data: { data: offer() } })
  const w = mount(OfferPanel, { props: { product }, global: { plugins: [router()] } })
  await flushPromises()
  await w.get('[data-offer-start]').trigger('click')
  await w.get('[data-offer-price]').setValue('400000')
  await w.get('form').trigger('submit')
  await flushPromises()
  expect(api.request.mock.calls[0][0]).toMatchObject({
    method: 'post',
    url: '/api/v1/products/7/offers',
    data: { price: '400000', quantity: 1 },
  })
  expect(w.text()).toContain('Thỏa thuận giá của bạn')
  expect(w.get('[data-offer-card]').text()).toContain('Chờ người bán trả lời')
  expect(w.find('[data-offer-start]').exists()).toBe(false)
})

it('tells other buyers the product is held while someone negotiates', async () => {
  api.get.mockResolvedValue({ data: { data: state({ held_for_others: 1, available: 0 }) } })
  const w = mount(OfferPanel, { props: { product }, global: { plugins: [router()] } })
  await flushPromises()
  expect(w.get('[data-offer-held]').text()).toContain('đang được giữ')
  expect(w.find('[data-offer-start]').exists()).toBe(false)
})

it('shows the seller who negotiates and sends a counter price', async () => {
  const row = offer({
    actions: ['accept', 'counter', 'decline'],
    buyer: { id: '2', name: 'An', follows_product: true },
  })
  api.request.mockResolvedValueOnce({
    data: {
      data: {
        ...row,
        status: 'COUNTERED',
        seller_price: '450000.00',
        held: true,
        actions: ['decline'],
      },
    },
  })
  const w = mount(OfferCard, {
    props: { offer: row, role: 'seller' },
    global: { plugins: [router()] },
  })
  expect(w.get('[data-offer-buyer]').text()).toContain('An')
  expect(w.get('[data-offer-buyer]').text()).toContain('Đang theo dõi sản phẩm')
  expect(w.get('[data-action="accept"]').text()).toBe('Đồng ý giá 400.000 ₫')
  await w.get('[data-action="counter"]').trigger('click')
  await w.get('[data-counter-price]').setValue('450000')
  await w.get('form').trigger('submit')
  await flushPromises()
  expect(api.request.mock.calls[0][0]).toMatchObject({
    method: 'post',
    url: '/api/v1/seller/offers/3/actions',
    data: { action: 'counter', expected_status: 'PENDING', price: '450000' },
  })
  expect(w.emitted('updated')[0][0].status).toBe('COUNTERED')
})

it('sends the buyer to checkout with the agreed price', async () => {
  const r = router()
  const cart = useCartStore()
  vi.spyOn(cart, 'add').mockImplementation(async () => {
    cart.data = { items: [{ id: '9', product: { id: '7' } }] }
  })
  const row = offer({
    status: 'ACCEPTED',
    agreed_price: '420000.00',
    held: true,
    actions: ['cancel'],
  })
  const w = mount(OfferCard, { props: { offer: row }, global: { plugins: [r] } })
  expect(w.get('[data-agreed]').text()).toBe('420.000 ₫')
  expect(w.get('[data-deadline]').text()).toContain('Giá đã chốt dùng được đến')
  await w.get('[data-buy-agreed]').trigger('click')
  await flushPromises()
  expect(cart.add).toHaveBeenCalledWith('7', 1)
  expect(r.currentRoute.value.fullPath).toBe('/checkout?items=9')
})

it('lists the seller’s live negotiations and can show them all', async () => {
  api.get.mockResolvedValue({ data: { data: [] } })
  const w = mount(OffersView, { props: { seller: true }, global: { plugins: [router()] } })
  await flushPromises()
  expect(api.get).toHaveBeenLastCalledWith('/api/v1/seller/offers', { params: { open: 1 } })
  expect(w.text()).toContain('Chưa có thỏa thuận nào đang diễn ra')
  await w.findAll('.btn-group button')[1].trigger('click')
  await flushPromises()
  expect(api.get).toHaveBeenLastCalledWith('/api/v1/seller/offers', { params: {} })
})
