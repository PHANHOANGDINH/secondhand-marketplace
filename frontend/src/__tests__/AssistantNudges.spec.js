import { mount, flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createRouter, createMemoryHistory } from 'vue-router'
import api from '../api/axios'
import AssistantNudgeBubble from '../components/advisor/AssistantNudgeBubble.vue'
import AdvisorChat from '../components/advisor/AdvisorChat.vue'
import ProactiveSuggestionsSetting from '../components/ProactiveSuggestionsSetting.vue'
import AuctionWatchBar from '../components/auction/AuctionWatchBar.vue'
import AdminAssistantView from '../views/AdminAssistantView.vue'
import {
  DWELL_MS,
  IDLE_MS,
  SPOTLIGHT_MS,
  resetAssistantNudges,
  useAssistantNudges,
} from '../composables/useAssistantNudges'
import { refreshSiteContent } from '../composables/useSiteContent'
import { useAuthStore } from '../stores/auth'

let realtime = null
vi.mock('../composables/auctionEcho', () => ({
  subscribeRealtime: (kind, id, handlers) => {
    realtime = { kind, id, handlers }
    return () => {}
  },
}))

const nudge = (id, type = 'price_drop', over = {}) => ({
  id: String(id),
  type,
  message: `Gợi ý ${id}`,
  replies: [
    { label: 'Giá mới đã tốt chưa?', question: `Câu hỏi ${id}` },
    { label: 'Câu thứ hai', question: 'Hai' },
    { label: 'Câu thứ ba', question: 'Ba' },
  ],
  ...over,
})
const calls = (method) =>
  api.request.mock.calls.map(([config]) => config).filter((config) => config.method === method)

let auth
async function signIn(user = { id: 7, proactive_suggestions: true }, pending = []) {
  api.get.mockImplementation(async (url) =>
    url === '/api/v1/assistant/nudges/pending' ? { data: { data: pending } } : { data: {} },
  )
  auth.user = user
  const nudges = useAssistantNudges()
  await flushPromises()
  return nudges
}

beforeEach(() => {
  vi.restoreAllMocks()
  vi.useRealTimers()
  sessionStorage.clear()
  localStorage.clear()
  realtime = null
  setActivePinia(createPinia())
  auth = useAuthStore()
  resetAssistantNudges()
  vi.spyOn(api, 'get').mockResolvedValue({ data: {} })
  vi.spyOn(api, 'request').mockResolvedValue({ data: {} })
})

it('the bubble shows the message, at most three quick replies, and "Để sau"', async () => {
  const four = nudge(1)
  four.replies.push({ label: 'Câu thứ tư', question: 'Bốn' })
  const w = mount(AssistantNudgeBubble, { props: { nudge: four } })
  expect(w.get('[data-assistant-nudge="price_drop"]').text()).toContain('Gợi ý 1')
  const replies = w.findAll('[data-assistant-nudge-reply]')
  expect(replies.map((button) => button.text())).toEqual([
    'Giá mới đã tốt chưa?',
    'Câu thứ hai',
    'Câu thứ ba',
  ])
  await replies[0].trigger('click')
  expect(w.emitted('reply')[0][0].question).toBe('Câu hỏi 1')
  await w.get('[data-assistant-nudge-later]').trigger('click')
  await w.get('[data-assistant-nudge-close]').trigger('click')
  expect(w.emitted('dismiss')).toHaveLength(2)
  expect(w.get('[data-assistant-nudge-close]').attributes('aria-label')).toBe(
    'Đóng gợi ý của Passi',
  )
})

it('shows one bubble a page and five a visit, the rest wait for the next page', async () => {
  const nudges = await signIn(undefined, [nudge(1)])
  sessionStorage.setItem('passi-greeted', '1')
  nudges.pageChanged('/a')
  await flushPromises()
  expect(nudges.current.value.id).toBe('1')
  expect(calls('patch')[0]).toMatchObject({
    url: '/api/v1/assistant/nudges/1',
    data: { event: 'shown' },
  })
  // Server nudges arrive on the user's private channel; this page already had one.
  expect(realtime).toMatchObject({ kind: 'private', id: 7 })
  nudges.reply(nudges.current.value.replies[0])
  realtime.handlers.AssistantNudgeCreated(nudge(2))
  realtime.handlers.AssistantNudgeCreated(nudge(3, 'outbid'))
  realtime.handlers.AssistantNudgeCreated(nudge(4, 'low_stock'))
  realtime.handlers.AssistantNudgeCreated(nudge(5, 'price_drop'))
  realtime.handlers.AssistantNudgeCreated(nudge(6, 'auction_ending'))
  expect(nudges.current.value).toBe(null)
  for (const [page, id] of [
    ['/b', '2'],
    ['/c', '3'],
    ['/d', '4'],
    ['/e', '5'],
  ]) {
    await nudges.pageChanged(page)
    expect(nudges.current.value.id).toBe(id)
  }
  await nudges.pageChanged('/f')
  // Five bubbles this visit: no sixth, but a reminder asked for with "Nhắc tôi" still shows.
  expect(nudges.current.value).toBe(null)
  realtime.handlers.AssistantNudgeCreated(nudge(7, 'auction_opened'))
  expect(nudges.current.value.id).toBe('7')
  await flushPromises()
  expect(calls('patch').map((config) => config.data.event)).toEqual([
    'shown',
    'clicked',
    'shown',
    'shown',
    'shown',
    'shown',
    'shown',
  ])
})

it('closing or "Để sau" rests that type for a day, in the browser and on the server', async () => {
  const nudges = await signIn()
  sessionStorage.setItem('passi-greeted', '1')
  await nudges.pageChanged('/a')
  nudges.offer(nudge(1, 'search_empty'))
  nudges.dismiss()
  await flushPromises()
  expect(calls('patch').at(-1).data).toEqual({ event: 'dismissed' })
  await nudges.pageChanged('/b')
  // The same type is neither asked for nor shown from the server.
  await nudges.searchedEmpty('đèn dầu')
  expect(calls('post')).toHaveLength(0)
  nudges.offer(nudge(5, 'search_empty'))
  expect(nudges.current.value).toBe(null)
  vi.useFakeTimers()
  vi.setSystemTime(Date.now() + 24 * 60 * 60 * 1000 + 1000)
  api.request.mockResolvedValueOnce({ data: { data: nudge(6, 'search_empty') } })
  await nudges.searchedEmpty('đèn dầu')
  expect(calls('post').at(-1)).toMatchObject({ data: { type: 'search_empty', keyword: 'đèn dầu' } })
  expect(nudges.current.value.id).toBe('6')
})

it('asks about an upcoming auction at once and after 8 seconds on a product page, not with the switch off', async () => {
  vi.useFakeTimers()
  const nudges = await signIn()
  sessionStorage.setItem('passi-greeted', '1')
  // No auction coming for this item (204), then the 8-second invitation.
  api.request.mockImplementation(async (config) =>
    config.method === 'post' && config.data.type === 'product_dwell'
      ? { data: { data: nudge(9, 'product_dwell') } }
      : { data: '' },
  )
  const dwell = () => calls('post').filter((config) => config.data.type === 'product_dwell')
  await nudges.pageChanged('/products/may-anh-phim')
  await flushPromises()
  expect(calls('post')[0]).toMatchObject({
    data: { type: 'auction_upcoming', slug: 'may-anh-phim' },
    headers: { 'X-Guest-Key': expect.any(String), 'X-Assistant-Session': expect.any(String) },
  })
  vi.advanceTimersByTime(DWELL_MS - 1)
  expect(dwell()).toHaveLength(0)
  vi.advanceTimersByTime(1)
  await flushPromises()
  expect(dwell()[0]).toMatchObject({
    url: '/api/v1/assistant/nudges',
    data: { type: 'product_dwell', slug: 'may-anh-phim' },
  })
  expect(nudges.current.value.id).toBe('9')
  // Leaving the page early: nothing.
  api.request.mockClear()
  nudges.pageChanged('/products/khac')
  await nudges.pageChanged('/orders')
  vi.advanceTimersByTime(DWELL_MS)
  await flushPromises()
  expect(dwell()).toHaveLength(0)

  auth.user = { id: 7, proactive_suggestions: false }
  await flushPromises()
  await nudges.pageChanged('/x')
  await nudges.searchedEmpty('máy ảnh')
  nudges.offer(nudge(10))
  expect(calls('post')).toHaveLength(0)
  expect(nudges.current.value).toBe(null)
})

it('says a situation an administrator made on its page after its seconds, to the people chosen, once a visit', async () => {
  vi.useFakeTimers()
  sessionStorage.setItem('passi-greeted', '1')
  const passi = [
    { id: '3', page: 'CART', delay_seconds: 7, audience: 'ALL' },
    { id: '4', page: 'CART', delay_seconds: 3, audience: 'GUESTS' },
    { id: '5', page: 'HOME', delay_seconds: 3, audience: 'ALL' },
  ]
  api.get.mockImplementation(async (url) =>
    url === '/api/v1/content/site' ? { data: { data: { announcement: null, slides: [], passi } } } : { data: {} },
  )
  refreshSiteContent()
  auth.user = { id: 7, proactive_suggestions: true }
  const nudges = useAssistantNudges()
  await flushPromises()
  api.request.mockImplementation(async (config) =>
    config.method === 'post' && config.data.type === 'custom' ? { data: { data: nudge(40, 'custom') } } : { data: '' },
  )
  const asked = () => calls('post').filter((config) => config.data.type === 'custom')

  await nudges.pageChanged('/cart')
  vi.advanceTimersByTime(6_999)
  await flushPromises()
  expect(asked()).toHaveLength(0)
  vi.advanceTimersByTime(1)
  await flushPromises()
  // Not the one for guests, not the one for the home page.
  expect(asked().map((config) => config.data)).toEqual([{ type: 'custom', situation: 3 }])
  expect(nudges.current.value.id).toBe('40')
  await nudges.pageChanged('/orders')
  await nudges.pageChanged('/cart')
  vi.advanceTimersByTime(10_000)
  await flushPromises()
  expect(asked()).toHaveLength(1)

  api.get.mockResolvedValue({ data: {} })
  refreshSiteContent()
  await flushPromises()
})

it('a situation is still said when the list arrives after the first page, and a guest one waits for the session check', async () => {
  vi.useFakeTimers()
  sessionStorage.setItem('passi-greeted', '1')
  let answer
  api.get.mockImplementation((url) =>
    url === '/api/v1/content/site' ? new Promise((resolve) => (answer = resolve)) : Promise.resolve({ data: {} }),
  )
  refreshSiteContent()
  auth.user = null
  auth.initialized = true
  const nudges = useAssistantNudges()
  api.request.mockImplementation(async (config) =>
    config.method === 'post' && config.data.type === 'custom' ? { data: { data: nudge(41, 'custom', { situation: '7' }) } } : { data: '' },
  )
  const asked = () => calls('post').filter((config) => config.data.type === 'custom').map((config) => config.data.situation)
  await nudges.pageChanged('/cart')
  answer({ data: { data: { announcement: null, slides: [], passi: [
    { id: '6', page: 'CART', delay_seconds: 4, audience: 'GUESTS' },
    { id: '7', page: 'CART', delay_seconds: 5, audience: 'ALL' },
  ] } } })
  await flushPromises()
  // Signed in while waiting: the guests' one is not asked for.
  auth.user = { id: 7, proactive_suggestions: true }
  vi.advanceTimersByTime(5_000)
  await flushPromises()
  expect(asked()).toEqual([7])
  // Closed: this situation rests, the others do not.
  nudges.dismiss()
  expect(Object.keys(JSON.parse(localStorage.getItem('passi-nudge-rest')))).toEqual(['custom:7'])

  api.get.mockResolvedValue({ data: {} })
  refreshSiteContent()
  await flushPromises()
})

it('introduces an auction 5 seconds into the home and listing pages, not on other pages or after leaving', async () => {
  vi.useFakeTimers()
  const nudges = await signIn()
  sessionStorage.setItem('passi-greeted', '1')
  api.request.mockImplementation(async (config) =>
    config.method === 'post' && config.data.type === 'auction_spotlight'
      ? { data: { data: nudge(30, 'auction_spotlight') } }
      : { data: '' },
  )
  const spot = () => calls('post').filter((config) => config.data.type === 'auction_spotlight')
  await nudges.pageChanged('/')
  vi.advanceTimersByTime(SPOTLIGHT_MS - 1)
  expect(spot()).toHaveLength(0)
  vi.advanceTimersByTime(1)
  await flushPromises()
  expect(spot()[0]).toMatchObject({
    url: '/api/v1/assistant/nudges',
    data: { type: 'auction_spotlight' },
  })
  expect(nudges.current.value.id).toBe('30')
  // Leaving before the 5 seconds, and a page that is not a listing: nothing asked.
  api.request.mockClear()
  nudges.pageChanged('/products')
  await nudges.pageChanged('/orders')
  vi.advanceTimersByTime(SPOTLIGHT_MS)
  await flushPromises()
  expect(spot()).toHaveLength(0)
  await nudges.pageChanged('/products')
  vi.advanceTimersByTime(SPOTLIGHT_MS)
  await flushPromises()
  expect(spot()).toHaveLength(1)
})

it('an invitation nobody answers closes after 15 seconds and another listing is offered on the same page', async () => {
  vi.useFakeTimers()
  const nudges = await signIn()
  sessionStorage.setItem('passi-greeted', '1')
  let next = 40
  api.request.mockImplementation(async (config) => {
    if (config.method !== 'post') return { data: '' }
    if (config.data.type === 'auction_spotlight') return { data: { data: nudge(30, 'auction_spotlight') } }
    if (config.data.type === 'product_spotlight') return { data: { data: nudge(++next, 'product_spotlight') } }
    return { data: '' }
  })
  const offers = () => calls('post').filter((config) => config.data.type === 'product_spotlight')
  await nudges.pageChanged('/')
  vi.advanceTimersByTime(SPOTLIGHT_MS)
  await flushPromises()
  expect(nudges.current.value.id).toBe('30')
  // Someone reading it (pointer or keyboard on the bubble) holds it open.
  nudges.hold(true)
  vi.advanceTimersByTime(IDLE_MS * 2)
  expect(nudges.current.value.id).toBe('30')
  nudges.hold(false)
  vi.advanceTimersByTime(IDLE_MS - 1)
  expect(nudges.current.value.id).toBe('30')
  vi.advanceTimersByTime(1)
  await flushPromises()
  // Closed by itself: not "dismissed" (no rest), and another listing is offered here.
  expect(calls('patch').some((config) => config.data.event === 'dismissed')).toBe(false)
  expect(offers()).toHaveLength(1)
  expect(offers()[0].data).toEqual({ type: 'product_spotlight' })
  expect(nudges.current.value.id).toBe('41')
  vi.advanceTimersByTime(IDLE_MS)
  await flushPromises()
  expect(nudges.current.value.id).toBe('42')
  // × stops it, and this kind rests for a day like the others.
  nudges.dismiss()
  vi.advanceTimersByTime(IDLE_MS * 2)
  await flushPromises()
  expect(offers()).toHaveLength(2)
  expect(nudges.current.value).toBe(null)
  await nudges.pageChanged('/products/may-anh-phim')
  nudges.offer(nudge(49))
  vi.advanceTimersByTime(IDLE_MS)
  await flushPromises()
  expect(offers()).toHaveLength(2)
  // A day later, on a product page: Passi sends the one on screen, so another is offered.
  localStorage.clear()
  await nudges.pageChanged('/products/may-anh-phim')
  sessionStorage.setItem('passi-nudges-shown', '0')
  nudges.offer(nudge(50))
  expect(nudges.current.value.id).toBe('50')
  vi.advanceTimersByTime(IDLE_MS)
  await flushPromises()
  expect(offers().at(-1).data).toEqual({ type: 'product_spotlight', slug: 'may-anh-phim' })
})

it('the bubble tells when someone is on it', async () => {
  const wrapper = mount(AssistantNudgeBubble, { props: { nudge: nudge(1) } })
  await wrapper.trigger('pointerenter')
  await wrapper.trigger('pointerleave')
  await wrapper.trigger('focusin')
  expect(wrapper.emitted('hold')).toEqual([[true], [false], [true]])
})

it('a quick reply opens the chat and asks Passi the question it carries', async () => {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/:p(.*)*', component: { template: '<div />' } }],
  })
  const nudges = await signIn()
  sessionStorage.setItem('passi-greeted', '1')
  const w = mount(AdvisorChat, { attachTo: document.body, global: { plugins: [router] } })
  await flushPromises()
  nudges.offer(nudge(11, 'outbid'))
  await flushPromises()
  expect(w.find('[data-advisor-bubble]').exists()).toBe(false)
  api.request.mockResolvedValueOnce({ data: {} })
  api.request.mockResolvedValueOnce({ data: { data: { answer: 'Nên trả thêm.', sources: [] } } })
  await w.get('[data-assistant-nudge-reply]').trigger('click')
  await flushPromises()
  expect(w.get('[data-advisor-toggle]').attributes('aria-expanded')).toBe('true')
  const chat = calls('post').find((config) => config.url === '/api/v1/advisor/chat')
  expect(chat.data.message).toBe('Câu hỏi 11')
  expect(w.find('[data-assistant-nudge]').exists()).toBe(false)
  w.unmount()
})

it('the account switch turns proactive suggestions off and back on', async () => {
  auth.user = { id: 7, name: 'An', proactive_suggestions: true }
  api.request.mockResolvedValueOnce({ data: { data: { id: 7, proactive_suggestions: false } } })
  const w = mount(ProactiveSuggestionsSetting)
  const input = w.get('#proactive-suggestions')
  expect(input.element.checked).toBe(true)
  input.element.checked = false
  await input.trigger('change')
  await flushPromises()
  expect(calls('patch')[0]).toMatchObject({
    url: '/api/v1/profile',
    data: { proactive_suggestions: false },
  })
  expect(auth.user.proactive_suggestions).toBe(false)
  api.request.mockRejectedValueOnce({ response: { status: 422, data: {} } })
  input.element.checked = true
  await input.trigger('change')
  await flushPromises()
  expect(input.element.checked).toBe(false)
  expect(w.get('[role="alert"]').text()).toContain('Vui lòng kiểm tra')
})

const chatRouter = () =>
  createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/:p(.*)*', component: { template: '<div />' } }],
  })
const greeting = (over = {}) => ({
  id: '21',
  type: 'greet_new',
  message: 'Chào bạn! Mình là trợ lý của sàn. Bạn đang tìm món gì? Mình gợi ý giúp nhé.',
  replies: [
    { label: 'Xem món mới', to: '/products?sort=newest' },
    { label: 'Tìm theo ngân sách', to: '/products?sort=price_asc' },
    { label: 'Mình muốn bán đồ', to: '/seller/shop' },
  ],
  ...over,
})

it('greets a guest once a visit, by itself, with three quick replies that open pages', async () => {
  auth.initialized = true
  api.get.mockImplementation(async (url) =>
    url === '/api/v1/assistant/greeting' ? { data: { data: greeting() } } : { data: {} },
  )
  const router = chatRouter()
  await router.push('/')
  const w = mount(AdvisorChat, { attachTo: document.body, global: { plugins: [router] } })
  await flushPromises()
  const asked = api.get.mock.calls.filter(([url]) => url === '/api/v1/assistant/greeting')
  expect(asked).toHaveLength(1)
  expect(asked[0][1].headers['X-Guest-Key']).toMatch(/^[A-Za-z0-9-]{16,64}$/)
  expect(w.get('[data-assistant-nudge="greet_new"]').text()).toContain('Chào bạn!')
  const replies = w.findAll('[data-assistant-nudge-reply]')
  expect(replies.map((button) => button.text())).toEqual([
    'Xem món mới',
    'Tìm theo ngân sách',
    'Mình muốn bán đồ',
  ])
  // The greeting is not one of the three invitations; it is recorded as clicked and opens the page.
  await replies[0].trigger('click')
  await flushPromises()
  expect(router.currentRoute.value.fullPath).toBe('/products?sort=newest')
  expect(calls('patch').at(-1)).toMatchObject({
    url: '/api/v1/assistant/nudges/21',
    data: { event: 'clicked' },
  })
  expect(sessionStorage.getItem('passi-nudges-shown')).toBe(null)
  // Once a visit: the next pages do not ask again.
  await router.push('/auctions')
  await flushPromises()
  expect(api.get.mock.calls.filter(([url]) => url === '/api/v1/assistant/greeting')).toHaveLength(1)
  // A guest who picks a question is asked to sign in first (Passi chats with accounts).
  useAssistantNudges().offer(nudge(22, 'search_empty'))
  await flushPromises()
  await w.get('[data-assistant-nudge-reply]').trigger('click')
  await flushPromises()
  expect(router.currentRoute.value.path).toBe('/login')
  expect(calls('post').some((config) => config.url === '/api/v1/advisor/chat')).toBe(false)
  w.unmount()
})

it('shows nothing while paying; what came waits for the next page', async () => {
  const nudges = await signIn()
  sessionStorage.setItem('passi-greeted', '1')
  await nudges.pageChanged('/checkout')
  realtime.handlers.AssistantNudgeCreated(nudge(31))
  expect(nudges.current.value).toBe(null)
  await nudges.searchedEmpty('đèn')
  expect(calls('post')).toHaveLength(0)
  await nudges.pageChanged('/auctions/4/checkout')
  expect(nudges.current.value).toBe(null)
  await nudges.pageChanged('/orders')
  expect(nudges.current.value.id).toBe('31')
})

it('shows nothing while the chat is open, and what came shows once it is closed', async () => {
  const nudges = await signIn()
  sessionStorage.setItem('passi-greeted', '1')
  await nudges.pageChanged('/orders')
  realtime.handlers.AssistantNudgeCreated(nudge(41))
  expect(nudges.current.value.id).toBe('41')
  // Opening the chat hides the bubble without counting it as dismissed.
  nudges.chatChanged(true)
  expect(nudges.current.value).toBe(null)
  expect(calls('patch').filter((c) => c.data?.event === 'dismissed')).toHaveLength(0)
  realtime.handlers.AssistantNudgeCreated(nudge(42))
  await nudges.searchedEmpty('đèn')
  expect(nudges.current.value).toBe(null)
  expect(calls('post')).toHaveLength(0)
  await nudges.pageChanged('/cart')
  expect(nudges.current.value).toBe(null)
  nudges.chatChanged(false)
  expect(nudges.current.value.id).toBe('42')
})

it('"Nhắc tôi" sets the reminder for the auction and Passi says so', async () => {
  const nudges = await signIn()
  sessionStorage.setItem('passi-greeted', '1')
  const router = chatRouter()
  const w = mount(AdvisorChat, { attachTo: document.body, global: { plugins: [router] } })
  await flushPromises()
  nudges.offer(
    nudge(41, 'auction_upcoming', {
      message: 'Món này sẽ lên sàn đấu giá lúc 19:00, giá khởi điểm 500.000 ₫.',
      replies: [{ label: 'Nhắc tôi', action: 'remind', auction_id: '8' }],
    }),
  )
  await flushPromises()
  api.request.mockResolvedValue({ data: { data: { reminded: true } } })
  await w.get('[data-assistant-nudge-reply]').trigger('click')
  await flushPromises()
  expect(calls('post').at(-1)).toMatchObject({ url: '/api/v1/auctions/8/reminder' })
  expect(w.get('[data-assistant-nudge="notice"]').text()).toContain('Mình sẽ nhắc bạn 15 phút')
  expect(w.find('[data-assistant-nudge-later]').exists()).toBe(false)
  await w.get('[data-assistant-nudge-close]').trigger('click')
  expect(w.find('[data-assistant-nudge]').exists()).toBe(false)
  w.unmount()
})

it('an auction not open yet can be reminded and the reminder cancelled from its page', async () => {
  auth.user = { id: 7, proactive_suggestions: true }
  api.get.mockImplementation(async (url) =>
    url.endsWith('/reminder')
      ? { data: { data: { reminded: false } } }
      : { data: { data: { watching: false, watchers_count: 2 } } },
  )
  const router = chatRouter()
  const w = mount(AuctionWatchBar, {
    props: { auctionId: '8', title: 'Bình gốm', scheduled: true },
    global: { plugins: [router] },
  })
  await flushPromises()
  const button = w.get('[data-remind]')
  expect(button.text()).toBe('Nhắc tôi khi mở')
  api.request.mockResolvedValueOnce({ data: { data: { reminded: true } } })
  await button.trigger('click')
  await flushPromises()
  expect(calls('post').at(-1).url).toBe('/api/v1/auctions/8/reminder')
  expect(w.get('[data-remind]').text()).toBe('Đã đặt nhắc')
  expect(w.text()).toContain('15 phút trước giờ mở')
  api.request.mockResolvedValueOnce({ data: { data: { reminded: false } } })
  await w.get('[data-remind]').trigger('click')
  await flushPromises()
  expect(calls('delete').at(-1).url).toBe('/api/v1/auctions/8/reminder')
  expect(w.text()).toContain('Đã hủy nhắc')
  // A live auction has nothing to remind.
  await w.setProps({ scheduled: false })
  expect(w.find('[data-remind]').exists()).toBe(false)
})

it('administrators see how often each greeting and invitation is clicked', async () => {
  api.get.mockResolvedValue({
    data: {
      data: {
        days: 30,
        types: [
          { type: 'greet_new', total: 10, shown: 10, clicked: 3, dismissed: 2, click_rate: '30.0' },
          { type: 'cart_combine', total: 0, shown: 0, clicked: 0, dismissed: 0, click_rate: '0.0' },
        ],
      },
    },
  })
  const w = mount(AdminAssistantView)
  await flushPromises()
  expect(api.get.mock.calls[0][0]).toBe('/api/v1/admin/assistant/nudges/stats')
  expect(api.get.mock.calls[0][1]).toEqual({ params: { days: 30 } })
  const greet = w.get('[data-nudge-type="greet_new"]')
  expect(greet.text()).toContain('Chào khách lần đầu')
  expect(greet.get('[data-click-rate]').text()).toBe('30,0%')
  expect(w.get('[data-nudge-type="cart_combine"] [data-click-rate]').text()).toBe('–')
  await w.get('#nudge-days').setValue('7')
  await flushPromises()
  expect(api.get.mock.calls.at(-1)[1]).toEqual({ params: { days: 7 } })
})
