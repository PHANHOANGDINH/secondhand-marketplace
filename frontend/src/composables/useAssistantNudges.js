// Gợi ý chủ động của Passi: hàng đợi, giới hạn mỗi phiên/mỗi trang, thời gian nghỉ 24 giờ.
import { ref, watch } from 'vue'
import { markNudge, pendingNudges, requestNudge } from '../api/assistant.api'
import { useAuthStore } from '../stores/auth'

// A nudge is a short bubble by the chat button; only a click on a quick reply opens the chat and asks Passi.
// At most two bubbles a visit (browser session) and one a page. A type the user closed or put off rests for 24
// hours (the server keeps the same rule; this copy saves asking). The account switch turns all of it off.
export const SESSION_LIMIT = 2
export const DWELL_MS = 20_000
export const PRICE_PAUSE_MS = 1_500
export const REST_MS = 24 * 60 * 60 * 1000
const SHOWN_KEY = 'passi-nudges-shown'
const REST_KEY = 'passi-nudge-rest'
const PRODUCT_PATH = /^\/products\/([^/?#]+)\/?$/

let instance = null

function shownCount() {
  return Number(sessionStorage.getItem(SHOWN_KEY) || 0)
}
function restingTypes() {
  try {
    return JSON.parse(localStorage.getItem(REST_KEY) || '{}')
  } catch {
    return {}
  }
}

function createNudges() {
  const auth = useAuthStore()
  const current = ref(null)
  const queue = []
  let path = ''
  let shownOn = null
  let dwellTimer = null
  let priceTimer = null
  let release = () => {}

  const enabled = () => !!auth.user && auth.user.proactive_suggestions !== false
  const resting = (type) => (restingTypes()[type] || 0) > Date.now()
  // A bubble may show now on this page (none before the first page is known).
  const free = () =>
    enabled() && !!path && !current.value && shownOn !== path && shownCount() < SESSION_LIMIT

  function show(nudge, alreadyShown) {
    current.value = nudge
    shownOn = path
    sessionStorage.setItem(SHOWN_KEY, String(shownCount() + 1))
    if (!alreadyShown) markNudge(nudge.id, 'shown').catch(() => {})
  }
  // Server nudges wait in line for a page with room for a bubble.
  function offer(nudge) {
    if (!enabled() || resting(nudge.type)) return
    if (free()) show(nudge, false)
    else if (!queue.some((row) => row.id === nudge.id)) queue.push(nudge)
  }
  function next() {
    while (queue.length && free()) {
      const nudge = queue.shift()
      if (!resting(nudge.type)) show(nudge, false)
    }
  }
  // The browser's own rules: asked for only when a bubble could show and the type is not resting.
  async function ask(type, data, from = path) {
    if (!free() || resting(type)) return null
    try {
      const nudge = await requestNudge({ type, ...data })
      if (nudge && from === path && free()) show(nudge, true)
      return nudge
    } catch {
      return null
    }
  }
  function pageChanged(to) {
    path = to
    clearTimeout(dwellTimer)
    clearTimeout(priceTimer)
    // A bubble belongs to its page: leaving hides it without counting as "dismissed".
    current.value = null
    const slug = PRODUCT_PATH.exec(to)?.[1]
    if (slug)
      dwellTimer = setTimeout(() => {
        if (path === to && document.visibilityState !== 'hidden')
          ask('product_dwell', { slug: decodeURIComponent(slug) }, to)
      }, DWELL_MS)
    next()
  }
  const searchedEmpty = (keyword) =>
    keyword?.trim() ? ask('search_empty', { keyword: keyword.trim() }) : null
  // The seller stopped typing a price: compare it with similar items (once the category is known).
  function priceEntered(data) {
    clearTimeout(priceTimer)
    if (!data.category_id || !(Number(data.price) > 0)) return
    const from = path
    priceTimer = setTimeout(() => ask('price_hint', data, from), PRICE_PAUSE_MS)
  }
  function rest(type) {
    const rows = restingTypes()
    rows[type] = Date.now() + REST_MS
    localStorage.setItem(REST_KEY, JSON.stringify(rows))
  }
  // × or "Để sau": this type rests for 24 hours.
  function dismiss() {
    const nudge = current.value
    if (!nudge) return
    current.value = null
    rest(nudge.type)
    markNudge(nudge.id, 'dismissed').catch(() => {})
  }
  // A quick reply: returns the question to ask Passi.
  function reply(answer) {
    const nudge = current.value
    if (!nudge) return ''
    current.value = null
    markNudge(nudge.id, 'clicked').catch(() => {})
    return answer.question
  }
  // Signed in: listen on the user's private channel and fetch what arrived while away.
  watch(
    () => [auth.user?.id, auth.user?.proactive_suggestions],
    async ([id, on]) => {
      release()
      release = () => {}
      queue.length = 0
      if (!id || on === false) {
        current.value = null
        return
      }
      try {
        for (const nudge of (await pendingNudges()) || []) offer(nudge)
      } catch {
        // Optional: without them the site works the same.
      }
      const { subscribeRealtime } = await import('./auctionEcho')
      if (auth.user?.id !== id) return
      release = subscribeRealtime('private', id, { AssistantNudgeCreated: offer })
    },
    { immediate: true },
  )
  return { current, pageChanged, searchedEmpty, priceEntered, dismiss, reply, offer }
}

/** Shared by the chat bubble and the pages that trigger nudges. */
export function useAssistantNudges() {
  instance ??= createNudges()
  return instance
}

/** Tests only: forget the shared state. */
export function resetAssistantNudges() {
  instance = null
}
