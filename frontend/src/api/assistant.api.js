// Gọi API gợi ý chủ động của Passi.
import { mutate, read } from './domain.api'

/** Server nudges not shown yet (made while the user was away). */
export const pendingNudges = async () => (await read('assistant/nudges/pending')).data
/** Ask for a simple-rule nudge; null when it should not be shown (switch off, resting, nothing to say). */
export const requestNudge = async (body) =>
  (await mutate('post', 'assistant/nudges', body))?.data ?? null
/** Record "shown", "clicked" or "dismissed". */
export const markNudge = (id, event) => mutate('patch', `assistant/nudges/${id}`, { event })
