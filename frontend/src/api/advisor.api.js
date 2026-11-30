import { mutate } from './domain.api'

// The advisor chatbot answers from completed orders; `history` is the last turns ({ role: 'user'|'model', text }).
export const askAdvisor = async (message, history = []) =>
  (await mutate('post', 'advisor/chat', { message, history })).data
