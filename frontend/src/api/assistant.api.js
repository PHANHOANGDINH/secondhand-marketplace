// Gọi API lời chào và gợi ý chủ động của Passi.
import api from './axios'
import { mutate, read } from './domain.api'

const KEY = /^[A-Za-z0-9-]{16,64}$/
function randomKey() {
  if (globalThis.crypto?.randomUUID) return globalThis.crypto.randomUUID()
  return `${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 12)}-${Math.random().toString(36).slice(2, 12)}`
}
function kept(storage, name) {
  try {
    let value = storage.getItem(name)
    if (!KEY.test(value || '')) {
      value = randomKey()
      storage.setItem(name, value)
    }
    return value
  } catch {
    return ''
  }
}
// Who a guest is (kept in the browser, for the 24-hour rests) and this browser session (one greeting and three
// invitations each). Sent with every call: the server reads the account from the session when signed in.
export const visitorHeaders = () => ({
  'X-Guest-Key': kept(localStorage, 'passi-guest-key'),
  'X-Assistant-Session': kept(sessionStorage, 'passi-session-key'),
})

// A bubble needs words and its quick replies; anything else (204, an error page) shows nothing.
const asNudge = (value) =>
  value && typeof value.message === 'string' && Array.isArray(value.replies) ? value : null

/** The greeting when a visit starts; null when there is nothing to say (or already greeted this session). */
export const fetchGreeting = async () =>
  asNudge((await api.get('/api/v1/assistant/greeting', { headers: visitorHeaders() })).data?.data)
/** Server nudges not shown yet (made while the user was away). */
export const pendingNudges = async () =>
  ((await read('assistant/nudges/pending')).data || []).map(asNudge).filter(Boolean)
/** Ask for a simple-rule nudge; null when it should not be shown (switch off, resting, nothing to say). */
export const requestNudge = async (body) =>
  asNudge((await mutate('post', 'assistant/nudges', body, { headers: visitorHeaders() }))?.data)
/** Record "shown", "clicked" or "dismissed". */
export const markNudge = (id, event) =>
  mutate('patch', `assistant/nudges/${id}`, { event }, { headers: visitorHeaders() })
/** Administrators: how often each kind of invitation is clicked. */
export const nudgeStats = async (days) =>
  (await read('admin/assistant/nudges/stats', { days })).data
