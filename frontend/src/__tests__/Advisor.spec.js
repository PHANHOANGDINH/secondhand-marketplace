import { mount, flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createRouter, createMemoryHistory } from 'vue-router'
import api from '../api/axios'
import { defineComponent } from 'vue'
import AdvisorChat from '../components/advisor/AdvisorChat.vue'
import PassiView from '../views/PassiView.vue'
import { providePassi } from '../composables/usePassi'
import { resetAssistantNudges } from '../composables/useAssistantNudges'
import { useAuthStore } from '../stores/auth'

const router = () =>
  createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/:p(.*)*', component: { template: '<div />' } }],
  })
const reply = (over = {}) => ({
  data: {
    data: {
      answer: 'Đã bán 3.500.000 ₫ [1]; đang bán [2]. Có phiên đấu giá [3] và [4].',
      documents: 12,
      sources: [
        {
          number: 1,
          kind: 'SOLD',
          product_name: 'Máy ảnh Canon AE-1',
          price: '3500000.00',
          quantity: 1,
          sold_month: '11/2026',
          route: null,
        },
        {
          number: 2,
          kind: 'LISTING',
          product_name: 'Máy ảnh Canon AE-1 Program',
          price: '3900000.00',
          route: '/products/canon-ae1-program',
          promoted: false,
        },
        {
          number: 3,
          kind: 'AUCTION',
          product_name: 'Máy ảnh Nikon D90',
          price: '2500000.00',
          route: '/auctions/7',
          starts_at: '2026-12-02T03:00:00Z',
          ends_at: '2026-12-08T03:00:00Z',
          running: false,
          promoted: false,
        },
        {
          number: 4,
          kind: 'AUCTION',
          product_name: 'Honda Super Cub 1958',
          price: '33000000.00',
          route: '/auctions/9',
          starts_at: '2026-11-30T08:00:00Z',
          ends_at: '2026-12-09T08:00:00Z',
          running: true,
          promoted: true,
        },
      ],
      ...over,
    },
  },
})
const wrappers = []
async function open() {
  const wrapper = mount(AdvisorChat, { attachTo: document.body, global: { plugins: [router()] } })
  wrappers.push(wrapper)
  await wrapper.get('[data-advisor-toggle]').trigger('click')
  return wrapper
}

// jsdom has no object URLs; the chat uses them to show a photo before and after it is sent.
URL.createObjectURL ??= () => ''
URL.revokeObjectURL ??= () => {}

beforeEach(() => {
  vi.restoreAllMocks()
  // Chatting needs an account; proactive suggestions are switched off here (AssistantNudges.spec covers them).
  setActivePinia(createPinia())
  useAuthStore().user = { id: 1, name: 'An', proactive_suggestions: false }
  resetAssistantNudges()
  vi.spyOn(api, 'get').mockResolvedValue({ data: {} })
  vi.spyOn(api, 'request')
})
afterEach(() => wrappers.splice(0).forEach((wrapper) => wrapper.unmount()))

it('answers with what sold, what is on sale and the auctions it introduces', async () => {
  api.request.mockResolvedValueOnce(reply())
  const w = await open()
  expect(w.get('[data-advisor-toggle]').attributes('aria-expanded')).toBe('true')
  await w.findAll('[data-advisor-suggestion]')[0].trigger('click')
  await flushPromises()
  expect(api.request.mock.calls[0][0]).toMatchObject({
    method: 'post',
    url: '/api/v1/advisor/chat',
    data: { message: 'Mình muốn mua máy ảnh film, có gì không?', history: [] },
  })
  expect(w.get('[data-advisor-turn="model"]').text()).toContain('3.500.000 ₫ [1]')
  // The items are listed with their links, without numbers.
  expect(w.get('[data-advisor-sources]').element.tagName).toBe('UL')
  const [sold, listing, auction, promoted] = w.findAll('[data-advisor-sources] li')
  // A sold item whose listing is gone is named without a link.
  expect(sold.find('a').exists()).toBe(false)
  expect(sold.text()).toContain('Đã bán')
  expect(sold.text()).toContain('đã bán 3.500.000 ₫ · tháng 11/2026')
  expect(listing.get('a').attributes('href')).toBe('/products/canon-ae1-program')
  expect(listing.text()).toContain('Đang bán')
  expect(listing.text()).toContain('giá 3.900.000 ₫')
  expect(auction.get('a').attributes('href')).toBe('/auctions/7')
  expect(auction.text()).toContain('giá khởi điểm 2.500.000 ₫')
  expect(auction.text()).toContain('bắt đầu')
  expect(promoted.get('.advisor-kind').text()).toBe('Gợi ý đấu giá')
  expect(promoted.get('.advisor-kind').classes()).toContain('is-promoted')
  expect(promoted.text()).toContain('đang đấu giá, giá hiện tại 33.000.000 ₫, kết thúc')
})

it('labels paid listings, found or introduced as well, as "Tin ưu tiên"', async () => {
  const listing = (number, over) => ({
    number,
    kind: 'LISTING',
    product_name: `Máy ảnh ${number}`,
    price: '3000000.00',
    route: `/products/may-anh-${number}`,
    promoted: false,
    sponsored: false,
    ...over,
  })
  api.request.mockResolvedValueOnce(
    reply({
      answer: 'Có [1] và [2]. Bạn cũng có thể xem thêm tin ưu tiên này trên sàn: [3]',
      sources: [listing(1, { sponsored: true }), listing(2), listing(3, { sponsored: true, promoted: true })],
    }),
  )
  const w = await open()
  await w.findAll('[data-advisor-suggestion]')[0].trigger('click')
  await flushPromises()
  const [paid, plain, introduced] = w.findAll('[data-advisor-sources] li')
  expect(paid.get('.advisor-kind').text()).toBe('Tin ưu tiên')
  expect(paid.get('.advisor-kind').classes()).toContain('is-promoted')
  expect(plain.get('.advisor-kind').text()).toBe('Đang bán')
  expect(introduced.get('.advisor-kind').text()).toBe('Tin ưu tiên')
  expect(introduced.get('a').attributes('href')).toBe('/products/may-anh-3')
})

it('sends the earlier turns with a follow-up and shows answers as plain text', async () => {
  api.request
    .mockResolvedValueOnce(reply({ sources: [] }))
    .mockResolvedValueOnce(
      reply({ answer: '<img src=x onerror=alert(1)> Không có đơn rẻ hơn.', sources: [] }),
    )
  const w = await open()
  await w.get('#advisor-input').setValue('Máy ảnh giá bao nhiêu?')
  await w.get('form').trigger('submit')
  await flushPromises()
  await w.get('#advisor-input').setValue('Còn loại rẻ hơn không?')
  await w.get('#advisor-input').trigger('keydown', { key: 'Enter' })
  await flushPromises()
  expect(api.request.mock.calls[1][0].data).toEqual({
    message: 'Còn loại rẻ hơn không?',
    history: [
      { role: 'user', text: 'Máy ảnh giá bao nhiêu?' },
      { role: 'model', text: 'Đã bán 3.500.000 ₫ [1]; đang bán [2]. Có phiên đấu giá [3] và [4].' },
    ],
  })
  const last = w.findAll('[data-advisor-turn="model"]')[1]
  expect(last.find('img').exists()).toBe(false)
  expect(last.text()).toContain('<img src=x onerror=alert(1)>')
})

it('explains why it cannot answer and keeps the question to send again', async () => {
  api.request
    .mockRejectedValueOnce({
      response: {
        status: 503,
        data: {
          message: 'Chatbot tư vấn chưa được cấu hình (thiếu khóa API Gemini).',
          code: 'NOT_CONFIGURED',
        },
      },
    })
    .mockRejectedValueOnce({ response: { status: 429, data: {} } })
  const w = await open()
  await w.get('#advisor-input').setValue('Máy ảnh giá bao nhiêu?')
  await w.get('form').trigger('submit')
  await flushPromises()
  expect(w.get('[data-advisor-error]').text()).toBe(
    'Chatbot tư vấn chưa được cấu hình (thiếu khóa API Gemini).',
  )
  expect(w.get('#advisor-input').element.value).toBe('Máy ảnh giá bao nhiêu?')
  expect(w.findAll('[data-advisor-turn]')).toHaveLength(0)
  await w.get('form').trigger('submit')
  await flushPromises()
  expect(w.get('[data-advisor-error]').text()).toContain('Bạn đã hỏi nhiều câu liên tiếp')
  // Too short: nothing is sent.
  await w.get('#advisor-input').setValue(' a ')
  expect(w.get('[data-advisor-send]').attributes('disabled')).toBeDefined()
  expect(api.request).toHaveBeenCalledTimes(2)
})

async function choose(w, file) {
  const input = w.get('[data-advisor-file]')
  Object.defineProperty(input.element, 'files', { value: [file], configurable: true })
  await input.trigger('change')
}
const picture = (name = 'may-anh.jpg', type = 'image/jpeg') => new File(['x'], name, { type })

it('a photo of the item can be sent alone or with a question, and is remembered by what Passi saw', async () => {
  vi.spyOn(URL, 'createObjectURL').mockReturnValue('blob:photo-1')
  const revoke = vi.spyOn(URL, 'revokeObjectURL').mockImplementation(() => {})
  api.request
    .mockResolvedValueOnce(
      reply({ sources: [], image_description: 'Máy ảnh film Canon AE-1 màu bạc' }),
    )
    .mockResolvedValueOnce(reply({ sources: [], image_description: null }))
  const w = await open()
  expect(w.get('[data-advisor-attach]').attributes('aria-label')).toBe('Gửi ảnh món đồ')
  expect(w.get('[data-advisor-file]').attributes('accept')).toBe('image/jpeg,image/png,image/webp')

  // Not a photo, or too big: refused here with the reason.
  await choose(w, picture('giay.pdf', 'application/pdf'))
  expect(w.get('[data-advisor-error]').text()).toBe('Ảnh phải là JPG, PNG hoặc WebP.')
  const big = picture('lon.jpg')
  Object.defineProperty(big, 'size', { value: 6 * 1024 * 1024 })
  await choose(w, big)
  expect(w.get('[data-advisor-error]').text()).toBe('Ảnh tối đa 5 MB.')
  expect(w.find('[data-advisor-attached]').exists()).toBe(false)

  // A photo alone can be sent.
  const photo = picture()
  await choose(w, photo)
  expect(w.find('[data-advisor-error]').exists()).toBe(false)
  expect(w.get('[data-advisor-attached] img').attributes('src')).toBe('blob:photo-1')
  expect(w.get('[data-advisor-send]').attributes('disabled')).toBeUndefined()
  await w.get('form').trigger('submit')
  await flushPromises()
  const sent = api.request.mock.calls[0][0].data
  expect(sent).toBeInstanceOf(FormData)
  expect(sent.get('image')).toBe(photo)
  expect(sent.has('message')).toBe(false)
  expect(w.find('[data-advisor-attached]').exists()).toBe(false)
  expect(w.get('[data-advisor-turn="user"] [data-advisor-photo]').attributes('src')).toBe(
    'blob:photo-1',
  )

  // The follow-up carries the photo as text: what Passi saw in it.
  await w.get('#advisor-input').setValue('Còn hộp thì sao?')
  await w.get('form').trigger('submit')
  await flushPromises()
  expect(api.request.mock.calls[1][0].data).toEqual({
    message: 'Còn hộp thì sao?',
    history: [
      { role: 'user', text: '(Ảnh: Máy ảnh film Canon AE-1 màu bạc)' },
      { role: 'model', text: 'Đã bán 3.500.000 ₫ [1]; đang bán [2]. Có phiên đấu giá [3] và [4].' },
    ],
  })
  w.unmount()
  wrappers.splice(wrappers.indexOf(w), 1)
  expect(revoke).toHaveBeenCalledWith('blob:photo-1')
})

it('a refused photo stays attached to send again, with the reason', async () => {
  vi.spyOn(URL, 'createObjectURL').mockReturnValue('blob:photo-2')
  api.request.mockRejectedValueOnce({
    response: { status: 422, data: { errors: { image: ['The image field must be an image.'] } } },
  })
  const w = await open()
  await choose(w, picture('a.png', 'image/png'))
  await w.get('#advisor-input').setValue('Món này giá bao nhiêu?')
  await w.get('form').trigger('submit')
  await flushPromises()
  const sent = api.request.mock.calls[0][0].data
  expect(sent.get('message')).toBe('Món này giá bao nhiêu?')
  expect(w.get('[data-advisor-error]').text()).toBe('Ảnh phải là JPG, PNG hoặc WebP, tối đa 5 MB.')
  expect(w.get('[data-advisor-attached] img').attributes('src')).toBe('blob:photo-2')
  expect(w.get('#advisor-input').element.value).toBe('Món này giá bao nhiêu?')
  expect(w.findAll('[data-advisor-turn]')).toHaveLength(0)
})

it('Passi greets, thinks while an answer is on its way, and explains a server error', async () => {
  let answer
  api.request
    .mockImplementationOnce(() => new Promise((resolve) => (answer = resolve)))
    .mockRejectedValueOnce({ response: { status: 500, data: { message: 'Server Error' } } })
  const w = mount(AdvisorChat, { attachTo: document.body, global: { plugins: [router()] } })
  wrappers.push(w)
  // The launcher shows the robot and its name.
  expect(w.get('[data-advisor-toggle]').attributes('aria-label')).toBe('Hỏi Passi')
  expect(w.find('[data-advisor-toggle] [data-passi]').exists()).toBe(true)
  await w.get('[data-advisor-toggle]').trigger('click')
  expect(w.get('[data-advisor-hello]').text()).toContain('Xin chào, mình là Passi')
  expect(w.get('[data-advisor-hello] [data-passi]').attributes('data-mood')).toBe('wave')
  await w.get('#advisor-input').setValue('Máy ảnh giá bao nhiêu?')
  await w.get('form').trigger('submit')
  await flushPromises()
  expect(w.get('[data-advisor-busy]').text()).toContain('Passi đang tìm')
  expect(w.get('[data-advisor-busy] [data-passi]').attributes('data-mood')).toBe('thinking')
  expect(w.get('.advisor-head [data-passi]').attributes('data-mood')).toBe('thinking')
  answer(reply({ sources: [] }))
  await flushPromises()
  expect(w.find('[data-advisor-busy]').exists()).toBe(false)
  expect(w.get('.advisor-head [data-passi]').attributes('data-mood')).toBe('idle')
  // Each answer comes with Passi next to it.
  expect(w.findAll('.advisor-row.is-bot [data-passi]')).toHaveLength(1)
  await w.get('#advisor-input').setValue('Còn gì nữa không?')
  await w.get('form').trigger('submit')
  await flushPromises()
  expect(w.get('[data-advisor-error]').text()).toBe(
    'Passi đang gặp sự cố, bạn thử lại sau ít phút nhé.',
  )
})

it('Passi waves, says hello soon after the page opens, then again every so often', async () => {
  vi.useFakeTimers()
  sessionStorage.clear()
  const w = mount(AdvisorChat, {
    props: { nudgeFirst: 5_000, nudgeMin: 30_000, nudgeMax: 30_000, nudgeFor: 10_000 },
    attachTo: document.body,
    global: { plugins: [router()] },
  })
  wrappers.push(w)
  const mood = () => w.get('[data-advisor-toggle] [data-passi]').attributes('data-mood')
  // Waving now and then on its own.
  expect(mood()).toBe('hello')
  expect(w.find('[data-advisor-bubble]').exists()).toBe(false)
  // The first hello comes after a few seconds, so newcomers know how to start.
  await vi.advanceTimersByTimeAsync(5_000)
  const bubble = w.get('[data-advisor-bubble]').text()
  expect(bubble).toContain('Mình tên là Passi, mình có thể giúp gì cho bạn?')
  expect(bubble).toContain('Bấm vào mình để hỏi giá bằng chữ hoặc gửi ảnh món đồ nhé!')
  expect(mood()).toBe('wave')
  await vi.advanceTimersByTimeAsync(10_000)
  expect(w.find('[data-advisor-bubble]').exists()).toBe(false)
  expect(mood()).toBe('hello')
  // It comes back half a minute later; clicking it opens the chat.
  await vi.advanceTimersByTimeAsync(20_000)
  await w.get('.advisor-bubble-text').trigger('click')
  expect(w.find('[data-advisor-panel]').exists()).toBe(true)
  expect(w.find('[data-advisor-bubble]').exists()).toBe(false)
  // While the chat is open, no hello.
  await vi.advanceTimersByTimeAsync(30_000)
  expect(w.find('[data-advisor-bubble]').exists()).toBe(false)
  // Closed again: the next hello can be hidden for the rest of the visit.
  await w.get('[data-advisor-toggle]').trigger('click')
  await vi.advanceTimersByTimeAsync(30_000)
  await w.get('[data-advisor-bubble-close]').trigger('click')
  expect(sessionStorage.getItem('passi-nudge-off')).toBe('1')
  await vi.advanceTimersByTimeAsync(300_000)
  expect(w.find('[data-advisor-bubble]').exists()).toBe(false)
  vi.useRealTimers()
  sessionStorage.clear()
})

it('a visitor who hid the hello is not greeted again on the next page', async () => {
  vi.useFakeTimers()
  sessionStorage.setItem('passi-nudge-off', '1')
  const w = mount(AdvisorChat, { attachTo: document.body, global: { plugins: [router()] } })
  wrappers.push(w)
  await vi.advanceTimersByTimeAsync(120_000)
  expect(w.find('[data-advisor-bubble]').exists()).toBe(false)
  vi.useRealTimers()
  sessionStorage.clear()
})

// Drag and drop: jsdom has no DataTransfer, so the events carry a small stand-in.
const transfer = ({ links = '', files = [] } = {}) => ({
  types: [...(links ? ['text/uri-list'] : []), ...(files.length ? ['Files'] : [])],
  files,
  getData: (type) => (type === 'text/uri-list' ? links : ''),
  dropEffect: 'none',
})
const organ = {
  slug: 'dan-organ-yamaha',
  name: 'Đàn organ Yamaha PSR-E363',
  price: '2100000.00',
  compare_at_price: '2500000.00',
  discount_percent: 16,
  condition: 'GOOD',
  primary_image: { url: '/img/organ.jpg' },
  shop: { name: 'Góc Nhạc', province_name: 'Vĩnh Long' },
  average_rating: 4.5,
  review_count: 2,
  stock_quantity: 1,
  description: 'Đàn chạy tốt,   kèm giá.',
}

it('a listing dragged from the page onto the chat shows its details at once, and can be asked about', async () => {
  api.get.mockResolvedValue({ data: { data: organ } })
  const w = await open()
  // A product card on the page; the drag starts on its photo.
  const card = document.createElement('a')
  card.setAttribute('href', '/products/dan-organ-yamaha')
  card.innerHTML = '<img src="/img/organ.jpg" alt="">'
  document.body.append(card)
  card.querySelector('img').dispatchEvent(new Event('dragstart', { bubbles: true }))
  const panel = w.get('[data-advisor-panel]')
  await panel.trigger('dragover', { dataTransfer: transfer() })
  expect(w.find('[data-advisor-drop]').exists()).toBe(true)
  await panel.trigger('drop', { dataTransfer: transfer() })
  await flushPromises()
  card.remove()
  expect(api.get).toHaveBeenCalledWith('/api/v1/products/dan-organ-yamaha', expect.anything())
  expect(w.find('[data-advisor-drop]').exists()).toBe(false)
  expect(w.get('[data-advisor-photo]').attributes('alt')).toBe('Ảnh tin Đàn organ Yamaha PSR-E363')
  const listing = w.get('[data-advisor-listing]').text()
  for (const part of [
    'Đàn organ Yamaha PSR-E363',
    '-16%',
    'Tốt',
    'Góc Nhạc · Vĩnh Long',
    '4.5/5 (2 lượt)',
    '1 sản phẩm',
    'Đàn chạy tốt, kèm giá.',
  ])
    expect(listing).toContain(part)
  expect(listing).toMatch(/2\.100\.000/)
  expect(w.get('[data-advisor-listing] a').attributes('href')).toBe('/products/dan-organ-yamaha')
  // Nothing is sent to the chatbot until the price question is asked, with the listing spelled out.
  expect(api.request).not.toHaveBeenCalled()
  api.request.mockResolvedValueOnce(reply({ sources: [] }))
  await w.get('[data-advisor-listing-ask]').trigger('click')
  await flushPromises()
  const { message, history } = api.request.mock.calls.at(-1)[0].data
  expect(message).toMatch(
    /^Tin "Đàn organ Yamaha PSR-E363", tình trạng Tốt đang bán 2\.100\.000.*Giá này có hợp lý không\?$/,
  )
  expect(history).toEqual([
    { role: 'user', text: 'Mình thả tin "Đàn organ Yamaha PSR-E363" vào để xem thông tin.' },
    {
      role: 'model',
      text: expect.stringMatching(
        /^Tin "Đàn organ Yamaha PSR-E363": giá 2\.100\.000.*, tình trạng Tốt, gian hàng Góc Nhạc, Vĩnh Long\.$/,
      ),
    },
  ])
})

it('dropping a listing link on the closed robot opens the chat; other links and photo files are handled', async () => {
  api.get.mockResolvedValue({ data: { data: organ } })
  const w = mount(AdvisorChat, { attachTo: document.body, global: { plugins: [router()] } })
  wrappers.push(w)
  const robot = w.get('[data-advisor-toggle]')
  await robot.trigger('drop', {
    dataTransfer: transfer({ links: `${location.origin}/products/dan-organ-yamaha` }),
  })
  await flushPromises()
  expect(w.find('[data-advisor-panel]').exists()).toBe(true)
  expect(w.find('[data-advisor-listing]').exists()).toBe(true)

  const panel = w.get('[data-advisor-panel]')
  await panel.trigger('drop', {
    dataTransfer: transfer({ links: 'https://example.com/products/x' }),
  })
  expect(w.get('[data-advisor-error]').text()).toContain('tin đăng của Passdi hoặc ảnh từ máy bạn')

  vi.spyOn(URL, 'createObjectURL').mockReturnValue('blob:dropped')
  vi.spyOn(URL, 'revokeObjectURL').mockImplementation(() => {})
  const photo = new File(['x'], 'may.jpg', { type: 'image/jpeg' })
  await panel.trigger('drop', { dataTransfer: transfer({ files: [photo] }) })
  expect(w.find('[data-advisor-attached]').exists()).toBe(true)

  api.get.mockRejectedValue({ response: { status: 404 } })
  await panel.trigger('drop', { dataTransfer: transfer({ links: '/products/da-go' }) })
  await flushPromises()
  expect(w.get('[data-advisor-error]').text()).toBe('Tin này không còn trên sàn.')
})

const pointer = (type, x, y, target = window) =>
  target.dispatchEvent(new MouseEvent(type, { clientX: x, clientY: y, button: 0, bubbles: true }))
const tick = () => new Promise((resolve) => setTimeout(resolve))

it('Passi is a chat head: dragged anywhere, it slides to the nearer side, keeps its spot and can go back to the corner', async () => {
  localStorage.clear()
  const wrapper = mount(AdvisorChat, { attachTo: document.body, global: { plugins: [router()] } })
  wrappers.push(wrapper)
  const robot = wrapper.get('[data-advisor-toggle]')
  // jsdom lays nothing out: the robot reads as a 64 px circle at the top left of a 1024 × 768 window.
  pointer('pointerdown', 10, 10, robot.element)
  pointer('pointermove', 12, 12)
  expect(wrapper.get('.advisor').classes()).not.toContain('is-dragging')
  pointer('pointermove', 210, 110)
  await wrapper.vm.$nextTick()
  expect(wrapper.get('.advisor').classes()).toContain('is-dragging')
  expect(wrapper.get('.advisor').attributes('style')).toContain('left: 200px; top: 100px')
  // While it is dragged, the × to drop it on waits at the bottom.
  expect(wrapper.find('[data-advisor-trash]').exists()).toBe(true)
  pointer('pointerup', 210, 110)
  await wrapper.vm.$nextTick()
  // Let go on the left half: it slides to the left edge.
  expect(wrapper.find('[data-advisor-trash]').exists()).toBe(false)
  expect(wrapper.get('.advisor').classes()).toContain('is-snapping')
  expect(wrapper.get('.advisor').attributes('style')).toContain('left: 8px; top: 100px')
  const saved = JSON.parse(localStorage.getItem('passi-spot'))
  expect(saved.rx).toBe(0)
  expect(saved.ry).toBeCloseTo(92 / (768 - 80))
  // The click that ends a drag does not open the chat.
  await robot.trigger('click')
  expect(wrapper.find('[data-advisor-panel]').exists()).toBe(false)
  // Near the top, the chat opens below the robot and stays on screen.
  await tick()
  await robot.trigger('click')
  expect(wrapper.get('[data-advisor-panel]').attributes('style')).toContain('top: 76px')
  // Dragged past the right edge, it stops at the edge and stays on the right.
  pointer('pointerdown', 20, 110, robot.element)
  pointer('pointermove', 5000, 300)
  pointer('pointerup', 5000, 300)
  await wrapper.vm.$nextTick()
  expect(wrapper.get('.advisor').attributes('style')).toContain('left: 952px; top: 190px')
  // Another visit finds it where it was left.
  const again = mount(AdvisorChat, { attachTo: document.body, global: { plugins: [router()] } })
  wrappers.push(again)
  expect(again.get('.advisor').attributes('style')).toContain('left: 952px; top: 190px')
  // The keyboard way back: the button in the chat's header.
  await wrapper.get('[data-advisor-reset]').trigger('click')
  expect(wrapper.get('.advisor').attributes('style')).toBeUndefined()
  expect(localStorage.getItem('passi-spot')).toBeNull()
  expect(wrapper.find('[data-advisor-reset]').exists()).toBe(false)
})

it('dropping the robot on the × hides Passi for this visit, with an undo', async () => {
  localStorage.clear()
  sessionStorage.removeItem('passi-hidden')
  const wrapper = mount(AdvisorChat, { attachTo: document.body, global: { plugins: [router()] } })
  wrappers.push(wrapper)
  // The × sits at the bottom middle (512, 704); near it, the robot settles on it.
  pointer('pointerdown', 0, 0, wrapper.get('[data-advisor-toggle]').element)
  pointer('pointermove', 470, 650)
  await wrapper.vm.$nextTick()
  expect(wrapper.get('[data-advisor-trash]').classes()).toContain('is-over')
  expect(wrapper.get('.advisor').attributes('style')).toContain('left: 480px; top: 672px')
  pointer('pointerup', 470, 650)
  await wrapper.vm.$nextTick()
  expect(wrapper.find('.advisor').exists()).toBe(false)
  expect(wrapper.get('[data-advisor-undo]').text()).toContain('Đã ẩn Passi')
  expect(sessionStorage.getItem('passi-hidden')).toBe('1')
  // Its old spot is kept for when it comes back.
  expect(localStorage.getItem('passi-spot')).toBeNull()
  // Other pages of this visit have no Passi.
  const elsewhere = mount(AdvisorChat, { attachTo: document.body, global: { plugins: [router()] } })
  wrappers.push(elsewhere)
  expect(elsewhere.find('.advisor').exists()).toBe(false)
  expect(elsewhere.find('[data-advisor-undo]').exists()).toBe(false)
  await wrapper.get('[data-advisor-show]').trigger('click')
  expect(wrapper.find('[data-advisor-toggle]').exists()).toBe(true)
  expect(wrapper.get('.advisor').attributes('style')).toBeUndefined()
  expect(sessionStorage.getItem('passi-hidden')).toBeNull()
})

it('the chat reads like a messenger: time chips, times, seen marks and a count of new answers', async () => {
  vi.useFakeTimers({ toFake: ['Date'] })
  vi.setSystemTime(new Date(2026, 11, 8, 9, 41))
  try {
    let answer
    api.request
      .mockImplementationOnce(() => new Promise((resolve) => (answer = resolve)))
      .mockImplementationOnce(() => new Promise((resolve) => (answer = resolve)))
    const w = await open()
    await w.get('#advisor-input').setValue('Máy ảnh giá bao nhiêu?')
    await w.get('form').trigger('submit')
    await flushPromises()
    expect(w.findAll('[data-advisor-stamp]').map((chip) => chip.text())).toEqual(['09:41 Hôm nay'])
    expect(w.get('[data-advisor-status]').text()).toBe('Đã gửi')
    answer(reply({ sources: [] }))
    await flushPromises()
    expect(w.get('[data-advisor-status]').text()).toBe('Đã xem')
    expect(w.findAll('[data-advisor-time]').map((time) => time.text())).toEqual(['09:41', '09:41'])
    // Eleven minutes later the next question opens with a new time chip.
    vi.setSystemTime(new Date(2026, 11, 8, 9, 52))
    await w.get('#advisor-input').setValue('Còn loại rẻ hơn không?')
    await w.get('form').trigger('submit')
    await flushPromises()
    expect(w.findAll('[data-advisor-stamp]').map((chip) => chip.text())).toEqual([
      '09:41 Hôm nay',
      '09:52 Hôm nay',
    ])
    // Closed before the answer comes: the robot counts it.
    await w.get('[data-advisor-toggle]').trigger('click')
    answer(reply({ sources: [] }))
    await flushPromises()
    const robot = w.get('[data-advisor-toggle]')
    expect(w.get('[data-advisor-unread]').text()).toBe('1')
    expect(robot.attributes('aria-label')).toBe('Hỏi Passi, 1 trả lời mới')
    await robot.trigger('click')
    expect(w.find('[data-advisor-unread]').exists()).toBe(false)
    expect(w.findAll('[data-advisor-turn]')).toHaveLength(4)
  } finally {
    vi.useRealTimers()
  }
})

it('the × on the robot hides Passi for this visit, and the chat links to the Passi page', async () => {
  localStorage.clear()
  sessionStorage.removeItem('passi-hidden')
  const w = await open()
  expect(w.get('[data-advisor-page]').attributes('href')).toBe('/passi')
  // While the chat is open the × steps aside.
  expect(w.find('[data-advisor-dismiss]').exists()).toBe(false)
  await w.get('[data-advisor-toggle]').trigger('click')
  expect(w.get('[data-advisor-dismiss]').attributes('aria-label')).toBe('Ẩn Passi')
  await w.get('[data-advisor-dismiss]').trigger('click')
  expect(w.find('.advisor').exists()).toBe(false)
  expect(w.get('[data-advisor-undo]').text()).toContain('Đã ẩn Passi')
  expect(sessionStorage.getItem('passi-hidden')).toBe('1')
  await w.get('[data-advisor-show]').trigger('click')
  expect(w.find('[data-advisor-toggle]').exists()).toBe(true)
  expect(sessionStorage.getItem('passi-hidden')).toBeNull()
})

it('the Passi page and the robot share one conversation; the page starts a new one and can bring the robot back', async () => {
  sessionStorage.setItem('passi-hidden', '1')
  api.request.mockResolvedValueOnce(reply({ sources: [] }))
  const Host = defineComponent({
    components: { AdvisorChat, PassiView },
    props: { page: Boolean },
    setup() {
      providePassi()
    },
    template: '<PassiView v-if="page" /><AdvisorChat v-else />',
  })
  const w = mount(Host, {
    props: { page: true },
    attachTo: document.body,
    global: { plugins: [router()] },
  })
  wrappers.push(w)
  // The robot sent away earlier can be brought back from here.
  await w.get('[data-passi-robot] button').trigger('click')
  expect(sessionStorage.getItem('passi-hidden')).toBeNull()
  expect(w.find('[data-passi-robot]').exists()).toBe(false)
  expect(w.get('[data-passi-new]').attributes('disabled')).toBeDefined()
  await w.get('#passi-page-input').setValue('Máy ảnh film giá bao nhiêu?')
  await w.get('form').trigger('submit')
  await flushPromises()
  expect(w.findAll('[data-advisor-turn]')).toHaveLength(2)
  // Away from the page, the robot has the same conversation, with no answer left unread.
  await w.setProps({ page: false })
  expect(w.find('[data-advisor-unread]').exists()).toBe(false)
  await w.get('[data-advisor-toggle]').trigger('click')
  expect(w.get('[data-advisor-turn="user"]').text()).toContain('Máy ảnh film giá bao nhiêu?')
  // Back on the page, "Cuộc trò chuyện mới" clears it.
  await w.setProps({ page: true })
  expect(w.findAll('[data-advisor-turn]')).toHaveLength(2)
  await w.get('[data-passi-new]').trigger('click')
  expect(w.findAll('[data-advisor-turn]')).toHaveLength(0)
  expect(w.find('[data-advisor-hello]').exists()).toBe(true)
})

it('a question outside the data of Passi is still answered, with a note that says so', async () => {
  const note =
    'Câu hỏi này không nằm trong dữ liệu của Passi (đơn đã bán, tin đang bán và phiên đấu giá trên Passdi), nên câu trả lời trên dựa vào hiểu biết chung và chỉ để tham khảo.'
  api.request
    .mockResolvedValueOnce(
      reply({
        answer: 'Mình không có dữ liệu thời tiết hôm nay.',
        sources: [],
        outside_data: true,
        note,
      }),
    )
    .mockResolvedValueOnce(reply({ sources: [] }))
  const w = await open()
  await w.get('#advisor-input').setValue('Hôm nay trời mưa không?')
  await w.get('form').trigger('submit')
  await flushPromises()
  expect(w.get('[data-advisor-turn="model"] .advisor-text').text()).toBe(
    'Mình không có dữ liệu thời tiết hôm nay.',
  )
  expect(w.get('[data-advisor-note]').text()).toBe(note)
  // An answer from the marketplace's data has no note.
  await w.get('#advisor-input').setValue('Máy ảnh giá bao nhiêu?')
  await w.get('form').trigger('submit')
  await flushPromises()
  expect(w.findAll('[data-advisor-note]')).toHaveLength(1)
})

it('the items under an answer show their photo and condition, and a slow answer is waited for', async () => {
  api.request.mockResolvedValueOnce(
    reply({
      sources: [
        {
          number: 1,
          kind: 'LISTING',
          product_name: 'Máy ảnh Canon AE-1 Program',
          price: '3900000.00',
          route: '/products/canon-ae1-program',
          promoted: false,
          condition: 'tốt',
          image: 'http://localhost:8000/storage/products/ae1.jpg',
        },
        {
          number: 2,
          kind: 'SOLD',
          product_name: 'Máy ảnh Canon AE-1',
          price: '3500000.00',
          sold_month: '11/2026',
          route: null,
          image: null,
        },
      ],
    }),
  )
  const w = await open()
  await w.findAll('[data-advisor-suggestion]')[0].trigger('click')
  await flushPromises()
  // Passi may take a while: the question is waited on longer than other requests.
  expect(api.request.mock.calls[0][0].timeout).toBe(95000)
  const [listing, sold] = w.findAll('[data-advisor-sources] li')
  expect(listing.get('[data-source-image]').attributes('src')).toBe(
    'http://localhost:8000/storage/products/ae1.jpg',
  )
  expect(listing.get('.advisor-source-photo').attributes('href')).toBe(
    '/products/canon-ae1-program',
  )
  expect(listing.text()).toContain('giá 3.900.000 ₫ · tình trạng tốt')
  // No photo: a plain frame, no broken image.
  expect(sold.find('[data-source-image]').exists()).toBe(false)
  expect(sold.find('.advisor-source-photo svg').exists()).toBe(true)

  // Given up after waiting the whole time: said plainly, the question kept to send again.
  api.request.mockRejectedValueOnce(Object.assign(new Error('timeout'), { code: 'ECONNABORTED' }))
  await w.get('#advisor-input').setValue('Còn loại rẻ hơn không?')
  await w.get('form').trigger('submit')
  await flushPromises()
  expect(w.get('[data-advisor-error]').text()).toBe(
    'Passi trả lời lâu quá nên mình dừng chờ. Bạn gửi lại câu hỏi nhé.',
  )
  expect(w.get('#advisor-input').element.value).toBe('Còn loại rẻ hơn không?')
})
