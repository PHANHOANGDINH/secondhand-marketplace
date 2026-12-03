// Gọi API tin nhắn.
import { read, mutate } from './domain.api'
export const listConversations = (params) => read('conversations', params)
export const startConversation = async (productId) =>
  (await mutate('post', 'conversations', { product_id: productId })).data
export const listMessages = (id, params) => read(`conversations/${id}/messages`, params)
/**
 * Gửi tin nhắn chữ hoặc kèm tệp.
 *
 * Text and/or files (up to 5 photos, or 1 video); files go as multipart form data.
 */
export async function sendMessage(id, body, files = []) {
  if (!files.length) return (await mutate('post', `conversations/${id}/messages`, { body })).data
  const form = new FormData()
  if (body) form.append('body', body)
  files.forEach((file) => form.append('attachments[]', file))
  return (await mutate('post', `conversations/${id}/messages`, form)).data
}
export const markConversationRead = async (id, lastMessageId) =>
  (await mutate('post', `conversations/${id}/read`, { last_message_id: lastMessageId })).data
