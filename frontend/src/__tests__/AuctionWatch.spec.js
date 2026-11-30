import { mount, flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createRouter, createMemoryHistory } from 'vue-router'
import api from '../api/axios'
import AuctionWatchBar from '../components/auction/AuctionWatchBar.vue'
import { useAuthStore } from '../stores/auth'

const router = () =>
  createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/:p(.*)*', component: { template: '<div />' } }],
  })

beforeEach(() => {
  vi.restoreAllMocks()
  setActivePinia(createPinia())
  vi.spyOn(api, 'get').mockImplementation((url) =>
    Promise.resolve({
      data: url.includes('csrf') ? {} : { data: { watching: false, watchers_count: 3 } },
    }),
  )
  vi.spyOn(api, 'request')
})

it('shows the follower count and sends guests to sign in', async () => {
  const w = mount(AuctionWatchBar, { props: { auctionId: '5' }, global: { plugins: [router()] } })
  await flushPromises()
  expect(w.get('[data-watchers]').text()).toBe('3 người theo dõi')
  expect(w.find('[data-watch]').exists()).toBe(false)
  expect(w.text()).toContain('Theo dõi phiên')
})

it('follows and unfollows for a signed-in buyer', async () => {
  useAuthStore().user = { id: '2', name: 'An' }
  api.request
    .mockResolvedValueOnce({ data: { data: { watching: true, watchers_count: 4 } } })
    .mockResolvedValueOnce({ data: { data: { watching: false, watchers_count: 3 } } })
  const w = mount(AuctionWatchBar, { props: { auctionId: '5' }, global: { plugins: [router()] } })
  await flushPromises()
  await w.get('[data-watch]').trigger('click')
  await flushPromises()
  expect(api.request.mock.calls[0][0]).toMatchObject({
    method: 'post',
    url: '/api/v1/auctions/5/watch',
  })
  expect(w.get('[data-watch]').text()).toContain('Đang theo dõi')
  expect(w.text()).toContain('nhắc trước khi phiên bắt đầu')
  await w.get('[data-watch]').trigger('click')
  await flushPromises()
  expect(api.request.mock.calls[1][0]).toMatchObject({
    method: 'delete',
    url: '/api/v1/auctions/5/watch',
  })
  expect(w.get('[data-watchers]').text()).toBe('3 người theo dõi')
})

it('hides the follow button on the seller’s own auction', async () => {
  useAuthStore().user = { id: '2', name: 'An' }
  const w = mount(AuctionWatchBar, {
    props: { auctionId: '5', own: true },
    global: { plugins: [router()] },
  })
  await flushPromises()
  expect(w.find('[data-watch]').exists()).toBe(false)
  expect(w.find('[data-share]').exists()).toBe(true)
})
