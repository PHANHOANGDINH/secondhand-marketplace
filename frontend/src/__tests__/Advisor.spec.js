import { mount, flushPromises } from '@vue/test-utils'
import { createRouter, createMemoryHistory } from 'vue-router'
import api from '../api/axios'
import AdvisorChat from '../components/advisor/AdvisorChat.vue'

const router = () =>
  createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/:p(.*)*', component: { template: '<div />' } }],
  })
const reply = (over = {}) => ({
  data: {
    data: {
      answer: 'Máy ảnh Canon AE-1 đã bán 3.500.000 ₫ [1].',
      documents: 12,
      sources: [
        {
          number: 1,
          product_name: 'Máy ảnh Canon AE-1',
          price: '3500000.00',
          quantity: 1,
          sold_month: '11/2026',
          product_route: '/products/canon-ae1',
          score: 0.91,
        },
        {
          number: 2,
          product_name: 'Máy ảnh Nikon D90',
          price: '4800000.00',
          quantity: 1,
          sold_month: '10/2026',
          product_route: null,
          score: 0.7,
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

beforeEach(() => {
  vi.restoreAllMocks()
  vi.spyOn(api, 'get').mockResolvedValue({ data: {} })
  vi.spyOn(api, 'request')
})
afterEach(() => wrappers.splice(0).forEach((wrapper) => wrapper.unmount()))

it('answers a suggested question with the sold items it used', async () => {
  api.request.mockResolvedValueOnce(reply())
  const w = await open()
  expect(w.get('[data-advisor-toggle]').attributes('aria-expanded')).toBe('true')
  await w.findAll('[data-advisor-suggestion]')[0].trigger('click')
  await flushPromises()
  expect(api.request.mock.calls[0][0]).toMatchObject({
    method: 'post',
    url: '/api/v1/advisor/chat',
    data: { message: 'Máy ảnh film cũ thường bán giá bao nhiêu?', history: [] },
  })
  expect(w.get('[data-advisor-turn="model"]').text()).toContain('3.500.000 ₫ [1]')
  const sources = w.get('[data-advisor-sources]')
  expect(sources.get('a').attributes('href')).toBe('/products/canon-ae1')
  expect(sources.text()).toContain('Máy ảnh Canon AE-1 · 3.500.000 ₫ · bán 11/2026')
  // A listing that is no longer public is named without a link.
  expect(sources.findAll('a')).toHaveLength(1)
  expect(sources.text()).toContain('Máy ảnh Nikon D90 · 4.800.000 ₫')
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
      { role: 'model', text: 'Máy ảnh Canon AE-1 đã bán 3.500.000 ₫ [1].' },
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
