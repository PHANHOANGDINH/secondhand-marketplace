// Lời chào và gợi ý chủ động của Passi: hàng đợi, giới hạn mỗi phiên/mỗi trang, thời gian nghỉ 24 giờ.
import { ref, watch } from 'vue'
import { fetchGreeting, markNudge, pendingNudges, requestNudge } from '../api/assistant.api'
import { useAuthStore } from '../stores/auth'

// A nudge is a short bubble by the chat button with quick replies (a page to open, "Nhắc tôi", or a question for
// Passi: only that one asks Gemini). Passi greets once a visit (browser session), then makes at most five
// invitations a visit and one a page; never on the payment pages. A type the visitor closed or put off rests for
// 24 hours (the server keeps the same rules; this copy saves asking). Guests are greeted too (the server knows
// them by a key kept in the browser). Reminders asked for with "Nhắc tôi" always show. The account switch turns
// all of it off.
export const SESSION_LIMIT = 5
export const DWELL_MS = 8_000
export const PRICE_PAUSE_MS = 1_500
export const CART_PAUSE_MS = 1_500
// Home and listing pages: a few seconds in, an auction running now or opening soon.
export const SPOTLIGHT_MS = 5_000
const SPOTLIGHT_PATHS = ['/', '/products']
export const REST_MS = 24 * 60 * 60 * 1000
const SHOWN_KEY = 'passi-nudges-shown'
const GREETED_KEY = 'passi-greeted'
const REST_KEY = 'passi-nudge-rest'
const PRODUCT_PATH = /^\/products\/([^/?#]+)\/?$/
// Paying: no bubble at all (it waits for the next page).
const PAYING_PATH = /^\/(?:checkout|auctions\/[^/]+\/checkout)\/?$/
// Asked for with "Nhắc tôi": not counted, not resting.
const ASKED = ['auction_reminder', 'auction_opened']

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
  let greeting = false
  // The chat panel is open: the person is reading or typing, so no bubble interrupts them.
  let chatting = false
  let dwellTimer = null
  let priceTimer = null
  let cartTimer = null
  let spotTimer = null
  let release = () => {}

  // Signed in with the switch on, or a guest once the session check is done.
  const enabled = () => (auth.user ? auth.user.proactive_suggestions !== false : !!auth.initialized)
  const resting = (type) => !ASKED.includes(type) && (restingTypes()[type] || 0) > Date.now()
  const paying = () => PAYING_PATH.test(path)
  // A bubble may show now on this page (none before the first page is known, none while paying, none while
  // the chat is open).
  const room = () =>
    enabled() && !!path && !paying() && !chatting && !current.value && shownOn !== path
  const free = (type) => room() && (ASKED.includes(type) || shownCount() < SESSION_LIMIT)

  function show(nudge, alreadyShown, counted = true) {
    current.value = nudge
    shownOn = path
    if (counted && !ASKED.includes(nudge.type))
      sessionStorage.setItem(SHOWN_KEY, String(shownCount() + 1))
    if (!alreadyShown && nudge.id) markNudge(nudge.id, 'shown').catch(() => {})
  }
  // Server nudges wait in line for a page with room for a bubble.
  function offer(nudge) {
    if (!enabled() || resting(nudge.type)) return
    if (free(nudge.type)) show(nudge, false)
    else if (!queue.some((row) => row.id === nudge.id)) queue.push(nudge)
  }
  function next() {
    for (let i = 0; i < queue.length && room();) {
      const nudge = queue[i]
      if (resting(nudge.type)) queue.splice(i, 1)
      else if (free(nudge.type)) {
        queue.splice(i, 1)
        show(nudge, false)
      } else i++
    }
  }
  // The browser's own rules: asked for only when a bubble could show and the type is not resting.
  async function ask(type, data, from = path) {
    if (!free(type) || resting(type)) return null
    try {
      const nudge = await requestNudge({ type, ...data })
      if (nudge && from === path && free(type)) show(nudge, true)
      return nudge
    } catch {
      return null
    }
  }
  // Once a visit, on the first page where a bubble may show (not counted in the three invitations).
  async function greet(from) {
    if (greeting || sessionStorage.getItem(GREETED_KEY) || !room()) return false
    greeting = true
    try {
      const nudge = await fetchGreeting()
      sessionStorage.setItem(GREETED_KEY, '1')
      if (nudge && from === path && room() && !resting(nudge.type)) {
        show(nudge, true, false)
        return true
      }
    } catch {
      // Without a greeting the site works the same; try again on the next page.
    } finally {
      greeting = false
    }
    return false
  }
  async function pageChanged(to) {
    path = to
    clearTimeout(dwellTimer)
    clearTimeout(priceTimer)
    clearTimeout(cartTimer)
    clearTimeout(spotTimer)
    // A bubble belongs to its page: leaving hides it without counting as "dismissed".
    current.value = null
    if (await greet(to)) return
    if (path !== to) return
    next()
    const slug = PRODUCT_PATH.exec(to)?.[1]
    if (slug) {
      const product = decodeURIComponent(slug)
      ask('auction_upcoming', { slug: product }, to)
      dwellTimer = setTimeout(() => {
        if (path === to && document.visibilityState !== 'hidden')
          ask('product_dwell', { slug: product }, to)
      }, DWELL_MS)
    } else if (to === '/cart' && auth.user)
      cartTimer = setTimeout(() => path === to && ask('cart_combine', {}, to), CART_PAUSE_MS)
    else if (SPOTLIGHT_PATHS.includes(to))
      spotTimer = setTimeout(() => {
        if (path === to && document.visibilityState !== 'hidden') ask('auction_spotlight', {}, to)
      }, SPOTLIGHT_MS)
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
  // × or "Để sau": this type rests for 24 hours. A notice of Passi's own just closes.
  function dismiss() {
    const nudge = current.value
    if (!nudge) return
    current.value = null
    if (!nudge.id) return
    rest(nudge.type)
    markNudge(nudge.id, 'dismissed').catch(() => {})
  }
  // A quick reply: recorded as clicked; the caller opens the page, sets the reminder or asks Passi.
  function reply(answer) {
    const nudge = current.value
    if (!nudge) return null
    current.value = null
    if (nudge.id) markNudge(nudge.id, 'clicked').catch(() => {})
    return answer
  }
  // Opening the chat hides the bubble (not counted as "dismissed"); closing it lets the greeting or a waiting
  // invitation come, on a page that has not had one.
  function chatChanged(open) {
    chatting = open
    if (open) {
      if (current.value?.type !== 'notice') current.value = null
      return
    }
    if (path && !sessionStorage.getItem(GREETED_KEY)) greet(path)
    else next()
  }
  // A short line from Passi after a quick reply (for example "Đã đặt nhắc"), on the same page.
  function notice(message) {
    current.value = { id: null, type: 'notice', message, replies: [] }
  }
  // Signed in: listen on the user's private channel and fetch what arrived while away.
  watch(
    () => [auth.user?.id, auth.user?.proactive_suggestions],
    async ([id, on]) => {
      release()
      release = () => {}
      queue.length = 0
      if (!id || on === false) {
        if (on === false) current.value = null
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
  // A guest's first page may come before the session check: greet once it is done.
  watch(
    () => auth.initialized,
    (ready) => ready && path && !current.value && greet(path),
  )
  return {
    current,
    pageChanged,
    searchedEmpty,
    priceEntered,
    dismiss,
    reply,
    offer,
    notice,
    chatChanged,
  }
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
