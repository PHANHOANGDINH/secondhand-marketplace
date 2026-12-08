// Gọi API chatbot tư vấn giá.
import { mutate } from './domain.api'

// The server asks Gemini up to three times (search, the photo, the answer), each allowed 30 s: the usual
// 10 s limit would give up on a slow but good answer.
export const ADVISOR_TIMEOUT_MS = 95_000
const slow = { timeout: ADVISOR_TIMEOUT_MS }
// Gửi câu hỏi (có thể kèm ảnh) cho chatbot.
// The advisor chatbot answers from marketplace data; `history` is the last turns ({ role: 'user'|'model', text }).
// With a photo of the item the question goes as multipart form data, and the text may be empty.
export async function askAdvisor(message, history = [], image = null) {
  if (!image) return (await mutate('post', 'advisor/chat', { message, history }, slow)).data
  const form = new FormData()
  if (message) form.append('message', message)
  history.forEach((turn, index) => {
    form.append(`history[${index}][role]`, turn.role)
    form.append(`history[${index}][text]`, turn.text)
  })
  form.append('image', image)
  return (await mutate('post', 'advisor/chat', form, slow)).data
}
