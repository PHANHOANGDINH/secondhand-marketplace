// Gọi API chatbot tư vấn giá.
import { mutate } from './domain.api'

// Gửi câu hỏi (có thể kèm ảnh) cho chatbot.
// The advisor chatbot answers from marketplace data; `history` is the last turns ({ role: 'user'|'model', text }).
// With a photo of the item the question goes as multipart form data, and the text may be empty.
export async function askAdvisor(message, history = [], image = null) {
  if (!image) return (await mutate('post', 'advisor/chat', { message, history })).data
  const form = new FormData()
  if (message) form.append('message', message)
  history.forEach((turn, index) => {
    form.append(`history[${index}][role]`, turn.role)
    form.append(`history[${index}][text]`, turn.text)
  })
  form.append('image', image)
  return (await mutate('post', 'advisor/chat', form)).data
}
