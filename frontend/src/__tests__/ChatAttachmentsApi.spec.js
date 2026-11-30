import api from '../api/axios'
import { sendMessage } from '../api/messaging.api'

beforeEach(() => {
  vi.restoreAllMocks()
  vi.spyOn(api, 'get').mockResolvedValue({})
  vi.spyOn(api, 'request').mockResolvedValue({ data: { data: { id: '1' } } })
})

it('sends text as JSON and files as multipart form data', async () => {
  await sendMessage('7', 'Xin chào')
  expect(api.request.mock.calls[0][0]).toMatchObject({
    method: 'post',
    url: '/api/v1/conversations/7/messages',
    data: { body: 'Xin chào' },
  })
  const file = new File(['x'], 'a.png', { type: 'image/png' })
  await sendMessage('7', '', [file])
  const form = api.request.mock.calls[1][0].data
  expect(form).toBeInstanceOf(FormData)
  expect(form.has('body')).toBe(false)
  expect(form.getAll('attachments[]')).toEqual([file])
})
