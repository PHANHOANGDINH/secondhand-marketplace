import { mount, flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createRouter, createMemoryHistory } from 'vue-router'
import api from '../api/axios'
import AssistantNudgeBubble from '../components/advisor/AssistantNudgeBubble.vue'
import AdvisorChat from '../components/advisor/AdvisorChat.vue'
import ProactiveSuggestionsSetting from '../components/ProactiveSuggestionsSetting.vue'
import {
  DWELL_MS,
  resetAssistantNudges,
  useAssistantNudges,
} from '../composables/useAssistantNudges'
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

it('the bubble shows the message, at most two quick replies, and "Để sau"', async () => {
  const w = mount(AssistantNudgeBubble, { props: { nudge: nudge(1) } })
  expect(w.get('[data-assistant-nudge="price_drop"]').text()).toContain('Gợi ý 1')
  const replies = w.findAll('[data-assistant-nudge-reply]')
  expect(replies.map((button) => button.text())).toEqual(['Giá mới đã tốt chưa?', 'Câu thứ hai'])
  await replies[0].trigger('click')
  expect(w.emitted('reply')[0][0].question).toBe('Câu hỏi 1')
  await w.get('[data-assistant-nudge-later]').trigger('click')
  await w.get('[data-assistant-nudge-close]').trigger('click')
  expect(w.emitted('dismiss')).toHaveLength(2)
  expect(w.get('[data-assistant-nudge-close]').attributes('aria-label')).toBe(
    'Đóng gợi ý của Passi',
  )
})

it('shows one bubble a page and two a visit, the rest wait for the next page', async () => {
  const nudges = await signIn(undefined, [nudge(1)])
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
  expect(nudges.current.value).toBe(null)
  nudges.pageChanged('/b')
  expect(nudges.current.value.id).toBe('2')
  nudges.pageChanged('/c')
  await flushPromises()
  // Two bubbles this visit: no third.
  expect(nudges.current.value).toBe(null)
  expect(calls('patch').map((config) => config.data.event)).toEqual(['shown', 'clicked', 'shown'])
})

it('closing or "Để sau" rests that type for a day, in the browser and on the server', async () => {
  const nudges = await signIn()
  nudges.pageChanged('/a')
  nudges.offer(nudge(1, 'search_empty'))
  nudges.dismiss()
  await flushPromises()
  expect(calls('patch').at(-1).data).toEqual({ event: 'dismissed' })
  nudges.pageChanged('/b')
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

it('asks after 20 seconds on a product page, and not at all with the switch off', async () => {
  vi.useFakeTimers()
  const nudges = await signIn()
  api.request.mockResolvedValue({ data: { data: nudge(9, 'product_dwell') } })
  nudges.pageChanged('/products/may-anh-phim')
  vi.advanceTimersByTime(DWELL_MS - 1)
  expect(calls('post')).toHaveLength(0)
  vi.advanceTimersByTime(1)
  await flushPromises()
  expect(calls('post')[0]).toMatchObject({
    url: '/api/v1/assistant/nudges',
    data: { type: 'product_dwell', slug: 'may-anh-phim' },
  })
  expect(nudges.current.value.id).toBe('9')
  // Leaving the page early: nothing.
  api.request.mockClear()
  nudges.pageChanged('/products/khac')
  nudges.pageChanged('/products')
  vi.advanceTimersByTime(DWELL_MS)
  await flushPromises()
  expect(calls('post')).toHaveLength(0)

  auth.user = { id: 7, proactive_suggestions: false }
  await flushPromises()
  nudges.pageChanged('/x')
  await nudges.searchedEmpty('máy ảnh')
  nudges.offer(nudge(10))
  expect(calls('post')).toHaveLength(0)
  expect(nudges.current.value).toBe(null)
})

it('a quick reply opens the chat and asks Passi the question it carries', async () => {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/:p(.*)*', component: { template: '<div />' } }],
  })
  const nudges = await signIn()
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
