<!-- Khung chat tư vấn giá với Passi. -->
<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue'
import AppIcon from '../ui/AppIcon.vue'
import AdvisorMascot from './AdvisorMascot.vue'
import AdvisorConversation from './AdvisorConversation.vue'
import AssistantNudgeBubble from './AssistantNudgeBubble.vue'
import { useAssistantNudges } from '../../composables/useAssistantNudges'
import { useRoute, useRouter } from 'vue-router'
import { PASSI_HIDDEN, usePassi } from '../../composables/usePassi'
import { useAuthStore } from '../../stores/auth'
import { remindAuction } from '../../api/auction.api'
import { domainError } from '../../api/domain.api'

// "Tư vấn giá" with Passi, the robot: a chatbot that answers from items sold on the marketplace, listings on sale now and upcoming or
// running auctions (Gemini, RAG on the server). A question may come with a photo of the item (not stored on the server).
// The conversation is shared with the Passi page (usePassi); this file is the robot that floats over the site.
const props = defineProps({
  aboveTabbar: Boolean,
  // While the chat is closed Passi says hello: soon after the page opens (so newcomers find it), then every
  // 30–60 seconds, each time for a few seconds.
  nudgeFirst: { type: Number, default: 5_000 },
  nudgeMin: { type: Number, default: 30_000 },
  nudgeMax: { type: Number, default: 60_000 },
  nudgeFor: { type: Number, default: 10_000 },
})
const NUDGE_OFF = 'passi-nudge-off'
const open = ref(false)
const bubble = ref(false)
let nudgeTimer = null
let hideTimer = null
function scheduleNudge(first = false) {
  clearTimeout(nudgeTimer)
  if (sessionStorage.getItem(NUDGE_OFF)) return
  const wait = first
    ? props.nudgeFirst
    : props.nudgeMin + Math.random() * Math.max(0, props.nudgeMax - props.nudgeMin)
  nudgeTimer = setTimeout(() => {
    if (!open.value) {
      bubble.value = true
      clearTimeout(hideTimer)
      hideTimer = setTimeout(() => (bubble.value = false), props.nudgeFor)
    }
    scheduleNudge()
  }, wait)
}
// × on the bubble: no more hellos during this visit.
function dismissBubble() {
  bubble.value = false
  sessionStorage.setItem(NUDGE_OFF, '1')
  clearTimeout(nudgeTimer)
}
onMounted(() => scheduleNudge(true))
// The conversation: a list of turns, the question box and the answer on its way, shared with the Passi page.
const passi = usePassi()
const { busy, error, unread, attach, showProduct } = passi
const conversation = ref(null)
onUnmounted(() => {
  clearTimeout(nudgeTimer)
  clearTimeout(hideTimer)
  document.removeEventListener('dragstart', rememberDrag)
  document.removeEventListener('dragend', forgetDrag)
})

// Drag a listing onto Passi (its photo or card from any page, or a listing link from another tab), and its
// details show in the chat at once, read from the public product page. A photo file from the computer is
// attached like the photo button does. Dropping on the robot while the chat is closed opens it first.
const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const PRODUCT_PATH = /^\/products\/([^/?#]+)\/?$/
// Greeting and proactive suggestions: one greeting a visit, five invitations a visit, one bubble a page; the
// hello bubble waits while one is up.
const nudges = useAssistantNudges()
const nudge = nudges.current
watch(() => route.path, nudges.pageChanged, { immediate: true })
watch(open, nudges.chatChanged)
// Guests see Passi's greeting and invitations; chatting needs an account.
const toLogin = () => router.push({ path: '/login', query: { redirect: route.fullPath || '/' } })
// A quick reply opens a page, sets "Nhắc tôi", or opens the chat and asks Passi the question it carries (only
// then is Gemini asked).
async function replyNudge(answer) {
  const chosen = nudges.reply(answer)
  if (!chosen) return
  if (chosen.to) return router.push(chosen.to)
  if (chosen.action === 'remind') {
    if (!auth.user) return toLogin()
    try {
      await remindAuction(chosen.auction_id)
      nudges.notice('Mình sẽ nhắc bạn 15 phút trước giờ mở và lúc phiên mở nhé.')
    } catch (failure) {
      nudges.notice(domainError(failure))
    }
    return
  }
  if (!chosen.question) return
  if (!auth.user) return toLogin()
  if (!open.value) await toggle()
  passi.send(chosen.question)
}
const dropping = ref(false)
let draggedSlug = ''
function slugFrom(href) {
  try {
    const url = new URL(href, window.location.origin)
    if (url.origin !== window.location.origin) return ''
    return decodeURIComponent(url.pathname.match(PRODUCT_PATH)?.[1] || '')
  } catch {
    return ''
  }
}
// A drag that starts on a listing link, or on the photo of the listing page being viewed, carries its slug.
function rememberDrag(event) {
  const link = event.target?.closest?.('a[href]')
  if (link) draggedSlug = slugFrom(link.getAttribute('href'))
  else if (event.target?.tagName === 'IMG') draggedSlug = slugFrom(route?.path || '')
  else draggedSlug = ''
}
function forgetDrag() {
  draggedSlug = ''
  dropping.value = false
}
onMounted(() => {
  document.addEventListener('dragstart', rememberDrag)
  document.addEventListener('dragend', forgetDrag)
})
function dragOver(event) {
  const types = [...(event.dataTransfer?.types || [])]
  if (!draggedSlug && !types.includes('Files') && !types.includes('text/uri-list')) return
  event.preventDefault()
  if (event.dataTransfer) event.dataTransfer.dropEffect = 'copy'
  dropping.value = true
}
function dragLeave(event) {
  if (!event.currentTarget.contains(event.relatedTarget)) dropping.value = false
}
async function dropOn(event) {
  event.preventDefault()
  dropping.value = false
  if (!auth.user) return toLogin()
  const data = event.dataTransfer
  const link = (data?.getData('text/uri-list') || '')
    .split(/\r?\n/)
    .find((line) => line && !line.startsWith('#'))
  const slug = draggedSlug || slugFrom(link || '')
  draggedSlug = ''
  const file = [...(data?.files || [])].find((item) => item.type.startsWith('image/'))
  if (!open.value) await toggle()
  if (slug) return showProduct(slug)
  if (file) return attach(file)
  error.value = 'Passi chỉ đọc được tin đăng của Passdi hoặc ảnh từ máy bạn.'
}

const launcherMood = computed(() =>
  busy.value ? 'thinking' : bubble.value || nudge.value ? 'wave' : 'hello',
)
// Passi can be dragged anywhere on the screen, by the robot or by the chat's header. The spot is kept as a share
// of the free width and height, so it survives a resize and the next visit. The chat and the hello bubble open
// on the side of the robot that has room; dragging the chat by its header moves it in one piece, kept on screen.
const SPOT = 'passi-spot'
const EDGE = 8
const GAP = 12
const launcher = ref(null)
const panel = ref(null)
const clamp = (value, low, high) => Math.min(Math.max(value, low), Math.max(low, high))
function readSpot() {
  try {
    const saved = JSON.parse(localStorage.getItem(SPOT))
    return Number.isFinite(saved?.rx) && Number.isFinite(saved?.ry)
      ? { rx: clamp(saved.rx, 0, 1), ry: clamp(saved.ry, 0, 1) }
      : null
  } catch {
    return null
  }
}
const spot = ref(readSpot())
const viewport = ref({ width: window.innerWidth, height: window.innerHeight })
const dragging = ref(false)
// Where the open chat sits, relative to the robot; set when it opens or the robot moves, not while the chat
// itself is dragged.
const panelPlace = ref(null)
const size = () => launcher.value?.offsetWidth || 64
// On a phone the tab bar takes the bottom of the screen: Passi and its chat stay above it.
const floor = () => (props.aboveTabbar && viewport.value.width < 768 ? 88 : 0)
const usable = () => viewport.value.height - floor()
// Like a messenger chat head: let go of the robot and it slides to the nearer side of the screen; while it is
// dragged a × waits at the bottom, and dropping the robot on it hides Passi for this visit (with an undo).
const HIDE = PASSI_HIDDEN
const hidden = ref(sessionStorage.getItem(HIDE) === '1')
const undoShown = ref(false)
const snapping = ref(false)
const trash = ref(null)
const overTrash = ref(false)
let snapTimer = null
let undoTimer = null
function snap() {
  if (!where.value) return
  const rx = where.value.x + size() / 2 > viewport.value.width / 2 ? 1 : 0
  if (spot.value.rx === rx) return
  snapping.value = true
  spot.value = { ...spot.value, rx }
  localStorage.setItem(SPOT, JSON.stringify(spot.value))
  clearTimeout(snapTimer)
  snapTimer = setTimeout(() => (snapping.value = false), 350)
  if (open.value) placePanel()
}
function hidePassi(before) {
  spot.value = before
  if (before) localStorage.setItem(SPOT, JSON.stringify(before))
  else localStorage.removeItem(SPOT)
  open.value = false
  bubble.value = false
  hidden.value = true
  sessionStorage.setItem(HIDE, '1')
  undoShown.value = true
  clearTimeout(undoTimer)
  undoTimer = setTimeout(() => (undoShown.value = false), 8000)
}
function showPassi() {
  hidden.value = false
  undoShown.value = false
  sessionStorage.removeItem(HIDE)
}
// While the chat is open its answers are read as they come; closed, it slides to the nearer side.
let stopViewing = null
watch(open, (now) => {
  if (now) stopViewing = passi.view()
  else {
    stopViewing?.()
    stopViewing = null
    snap()
  }
})
const where = computed(() => {
  if (!spot.value) return null
  const room = (length) => Math.max(0, length - size() - 2 * EDGE)
  return {
    x: Math.round(EDGE + spot.value.rx * room(viewport.value.width)),
    y: Math.round(EDGE + spot.value.ry * room(usable())),
  }
})
function moveTo(x, y) {
  const room = (length) => Math.max(1, length - size() - 2 * EDGE)
  spot.value = {
    rx: clamp((x - EDGE) / room(viewport.value.width), 0, 1),
    ry: clamp((y - EDGE) / room(usable()), 0, 1),
  }
}
// Left offset, from the robot, of a box `width` wide: under the robot's outer edge, kept on screen.
function alongside(width) {
  const { x } = where.value
  const right = x + size() / 2 > viewport.value.width / 2
  return clamp(right ? x + size() - width : x, EDGE, viewport.value.width - EDGE - width) - x
}
function placePanel() {
  if (!where.value) return (panelPlace.value = null)
  const { y } = where.value
  const { width: vw } = viewport.value
  const vh = usable()
  const width = Math.min(384, vw - 32)
  const tallest = Math.min(544, vh - 112)
  const above = y - GAP - EDGE
  const below = vh - y - size() - GAP - EDGE
  const up = above >= tallest || above >= below
  const height = Math.min(tallest, up ? above : below)
  panelPlace.value = {
    left: alongside(width),
    top: up ? -(GAP + height) : size() + GAP,
    width,
    height,
  }
}
const rootStyle = computed(() =>
  where.value
    ? { left: `${where.value.x}px`, top: `${where.value.y}px`, right: 'auto', bottom: 'auto' }
    : null,
)
const panelStyle = computed(() => {
  const place = panelPlace.value
  return place && where.value
    ? {
        left: `${place.left}px`,
        top: `${place.top}px`,
        right: 'auto',
        bottom: 'auto',
        width: `${place.width}px`,
        height: `${place.height}px`,
      }
    : null
})
// The hello bubble: above the robot unless it is near the top; its tail keeps pointing at the robot.
const bubblePlace = computed(() => {
  if (!where.value) return null
  const width = Math.min(256, viewport.value.width - 32)
  const left = alongside(width)
  const below = where.value.y < 140
  return {
    below,
    style: {
      left: `${left}px`,
      right: 'auto',
      ...(below ? { top: `${size() + GAP}px`, bottom: 'auto' } : { bottom: `${size() + GAP}px` }),
      '--tail': `${clamp(size() / 2 - left, 18, width - 18)}px`,
    },
  }
})
let press = null
let swallowClick = false
function pressStart(event, from) {
  if (event.button !== 0 || !launcher.value) return
  if (from === 'head' && event.target.closest('button, a, input, textarea')) return
  const start = launcher.value.getBoundingClientRect()
  // Dragging the open chat: the room it may move in is what keeps the chat and the robot both on screen.
  let reach = null
  if (from === 'head' && panel.value) {
    const box = panel.value.getBoundingClientRect()
    reach = {
      left: Math.min(0, box.left - start.left),
      top: Math.min(0, box.top - start.top),
      right: Math.max(size(), box.right - start.left),
      bottom: Math.max(size(), box.bottom - start.top),
    }
  }
  press = {
    id: event.pointerId,
    sx: event.clientX,
    sy: event.clientY,
    x: start.left,
    y: start.top,
    reach,
    moved: false,
    before: spot.value,
  }
  window.addEventListener('pointermove', pressMove)
  window.addEventListener('pointerup', pressEnd)
  window.addEventListener('pointercancel', pressEnd)
}
function pressMove(event) {
  if (!press || event.pointerId !== press.id) return
  const dx = event.clientX - press.sx
  const dy = event.clientY - press.sy
  if (!press.moved && Math.hypot(dx, dy) < 6) return
  press.moved = true
  dragging.value = true
  event.preventDefault?.()
  let x = press.x + dx
  let y = press.y + dy
  const vw = viewport.value.width
  const vh = usable()
  if (press.reach) {
    x = clamp(x, EDGE - press.reach.left, vw - EDGE - press.reach.right)
    y = clamp(y, EDGE - press.reach.top, vh - EDGE - press.reach.bottom)
  }
  if (!press.reach) {
    trash.value = { x: vw / 2, y: vh - 64 }
    const centre = size() / 2
    overTrash.value = Math.hypot(x + centre - trash.value.x, y + centre - trash.value.y) < 72
    // Close to the ×, the robot settles on it.
    if (overTrash.value) {
      x = trash.value.x - centre
      y = trash.value.y - centre
    }
  }
  moveTo(x, y)
  if (!press.reach && open.value) placePanel()
}
function pressEnd() {
  window.removeEventListener('pointermove', pressMove)
  window.removeEventListener('pointerup', pressEnd)
  window.removeEventListener('pointercancel', pressEnd)
  if (press?.moved) {
    // The click that ends a drag of the robot does not open or close the chat.
    swallowClick = true
    setTimeout(() => (swallowClick = false))
    localStorage.setItem(SPOT, JSON.stringify(spot.value))
    if (overTrash.value) hidePassi(press.before)
    else if (!press.reach) snap()
  }
  press = null
  dragging.value = false
  trash.value = null
  overTrash.value = false
}
function launcherClick() {
  if (swallowClick) {
    swallowClick = false
    return
  }
  toggle()
}
// Back to the corner it started in: the keyboard way to undo a drag.
function resetSpot() {
  spot.value = null
  panelPlace.value = null
  localStorage.removeItem(SPOT)
}
function measure() {
  viewport.value = { width: window.innerWidth, height: window.innerHeight }
  if (open.value) placePanel()
}
onMounted(() => window.addEventListener('resize', measure))
onUnmounted(() => {
  window.removeEventListener('resize', measure)
  pressEnd()
  clearTimeout(snapTimer)
  clearTimeout(undoTimer)
  stopViewing?.()
})
async function toggle() {
  if (!open.value && !auth.user) return toLogin()
  open.value = !open.value
  bubble.value = false
  if (open.value) {
    placePanel()
    await nextTick()
    conversation.value?.focus()
  }
}
</script>
<template>
  <div
    v-if="!hidden"
    class="advisor"
    :class="{
      'above-tabbar': aboveTabbar,
      'is-moved': spot,
      'is-dragging': dragging,
      'is-snapping': snapping,
    }"
    :style="rootStyle"
  >
    <div
      v-if="trash"
      class="advisor-trash"
      :class="{ 'is-over': overTrash }"
      :style="{ top: `${trash.y - 28}px` }"
      aria-hidden="true"
      data-advisor-trash
    >
      <AppIcon name="close" :size="22" />
    </div>
    <section
      v-if="open"
      id="advisor-panel"
      ref="panel"
      class="advisor-panel"
      :style="panelStyle"
      role="dialog"
      aria-label="Passi, tư vấn giá đồ cũ"
      data-advisor-panel
      :class="{ 'is-dropping': dropping }"
      @keydown.esc="open = false"
      @dragover="dragOver"
      @dragleave="dragLeave"
      @drop="dropOn"
    >
      <div v-if="dropping" class="advisor-drop" aria-hidden="true" data-advisor-drop>
        <AppIcon name="image" :size="28" />
        <strong>Thả vào đây</strong>
        <span>Passi sẽ hiện thông tin món đồ ngay</span>
      </div>
      <header class="advisor-head" data-advisor-handle @pointerdown="pressStart($event, 'head')">
        <AdvisorMascot :size="40" :mood="busy ? 'thinking' : 'idle'" />
        <strong class="advisor-title" title="Passi · Tư vấn giá đồ cũ"
          >Passi · Tư vấn giá<span class="advisor-title-more"> đồ cũ</span></strong
        >
        <button
          v-if="spot"
          type="button"
          class="btn btn-sm btn-link advisor-action"
          aria-label="Đưa Passi về góc màn hình"
          title="Đưa Passi về góc màn hình"
          data-advisor-reset
          @click="resetSpot"
        >
          <AppIcon name="refresh" :size="16" />
        </button>
        <RouterLink
          to="/passi"
          class="btn btn-sm btn-link advisor-action"
          aria-label="Mở trang Hỏi Passi"
          title="Mở trang Hỏi Passi"
          data-advisor-page
          ><AppIcon name="expand" :size="16"
        /></RouterLink>
        <button
          type="button"
          class="btn btn-sm btn-link advisor-action"
          aria-label="Đóng"
          @click="open = false"
        >
          <AppIcon name="close" :size="18" />
        </button>
      </header>
      <AdvisorConversation ref="conversation" />
    </section>
    <div
      v-if="nudge && !open"
      class="advisor-bubble advisor-nudge"
      :class="{ 'is-placed': bubblePlace, 'is-below': bubblePlace?.below }"
      :style="bubblePlace?.style"
    >
      <AssistantNudgeBubble
        :nudge="nudge"
        @reply="replyNudge"
        @dismiss="nudges.dismiss()"
        @hold="nudges.hold"
      />
    </div>
    <div
      v-if="bubble && !open && !nudge"
      class="advisor-bubble"
      :class="{ 'is-placed': bubblePlace, 'is-below': bubblePlace?.below }"
      :style="bubblePlace?.style"
      role="status"
      data-advisor-bubble
    >
      <button type="button" class="advisor-bubble-text" @click="toggle">
        Mình tên là <strong>Passi</strong>, mình có thể giúp gì cho bạn?
        <small class="d-block text-secondary mt-1"
          >Bấm vào mình để hỏi giá bằng chữ hoặc gửi ảnh món đồ nhé!</small
        >
      </button>
      <button
        type="button"
        class="advisor-bubble-close"
        aria-label="Ẩn lời chào của Passi"
        data-advisor-bubble-close
        @click="dismissBubble"
      >
        <AppIcon name="close" :size="14" />
      </button>
    </div>
    <button
      ref="launcher"
      type="button"
      class="advisor-launcher"
      :aria-expanded="open"
      aria-controls="advisor-panel"
      :aria-label="
        open ? 'Đóng khung tư vấn' : unread ? `Hỏi Passi, ${unread} trả lời mới` : 'Hỏi Passi'
      "
      :title="open ? 'Đóng khung tư vấn' : 'Hỏi Passi · kéo để đổi chỗ'"
      data-advisor-toggle
      @pointerdown="pressStart($event, 'robot')"
      @click="launcherClick"
      @dragover="dragOver"
      @dragleave="dragLeave"
      @drop="dropOn"
    >
      <AdvisorMascot :size="52" :mood="launcherMood" />
      <span v-if="unread && !open" class="advisor-unread" aria-hidden="true" data-advisor-unread>{{
        unread
      }}</span>
    </button>
    <!-- × on the robot, like a chat head's: Passi goes away for this visit (the Passi page still answers). -->
    <button
      v-if="!open && !dragging"
      type="button"
      class="advisor-dismiss"
      aria-label="Ẩn Passi"
      title="Ẩn Passi trong lần truy cập này"
      data-advisor-dismiss
      @click="hidePassi(spot)"
    >
      <AppIcon name="close" :size="12" />
    </button>
  </div>
  <div
    v-else-if="undoShown"
    class="advisor-undo"
    :class="{ 'above-tabbar': aboveTabbar }"
    role="status"
    data-advisor-undo
  >
    Đã ẩn Passi trong lần truy cập này.
    <button type="button" data-advisor-show @click="showPassi">Hiện lại</button>
  </div>
</template>
<style scoped>
.advisor {
  position: fixed;
  right: 1rem;
  bottom: 1rem;
  z-index: 1040;
}
/* The chat and the bubble hang off the robot, so they move with it. */
.advisor-panel,
.advisor-bubble {
  position: absolute;
  right: 0;
  bottom: calc(100% + 0.75rem);
}
.advisor.is-dragging,
.advisor.is-dragging * {
  cursor: grabbing !important;
  user-select: none;
}
.advisor-panel.is-dropping {
  outline: 3px dashed var(--primary);
  outline-offset: -6px;
}
/* Shown while something is dragged over the chat. */
.advisor-drop {
  position: absolute;
  inset: 0;
  z-index: 5;
  display: grid;
  place-content: center;
  justify-items: center;
  gap: 0.35rem;
  border-radius: inherit;
  background: color-mix(in srgb, var(--surface) 96%, transparent);
  color: var(--primary-ink);
  text-align: center;
  pointer-events: none;
}
.advisor-drop span {
  color: var(--muted);
  font-size: var(--font-size-small);
}
.advisor-launcher {
  cursor: grab;
  touch-action: none;
  position: relative;
  display: grid;
  place-items: center;
  width: 64px;
  height: 64px;
  padding: 0;
  border: 3px solid var(--surface);
  border-radius: 50%;
  background: var(--primary-soft);
  line-height: 0;
  box-shadow: 0 6px 18px rgb(var(--shadow-rgb) / 28%);
  transition:
    transform 0.15s ease,
    box-shadow 0.15s ease;
}
/* Answers that came while the chat was closed. */
.advisor-unread {
  position: absolute;
  top: -4px;
  right: -4px;
  min-width: 22px;
  height: 22px;
  padding: 0 6px;
  border: 2px solid var(--surface);
  border-radius: var(--radius-pill);
  background: var(--danger);
  color: var(--on-danger);
  font-size: 0.72rem;
  font-weight: 800;
  line-height: 18px;
  text-align: center;
}
.advisor.is-snapping {
  transition:
    left 0.32s cubic-bezier(0.3, 1.35, 0.5, 1),
    top 0.32s ease;
}
/* The × that a dragged robot can be dropped on. */
.advisor-trash {
  position: fixed;
  left: 50%;
  display: grid;
  place-items: center;
  width: 56px;
  height: 56px;
  margin-left: -28px;
  border: 2px solid rgb(255 255 255 / 70%);
  border-radius: 50%;
  background: var(--scrim);
  color: #fff;
  box-shadow: 0 8px 24px rgb(0 0 0 / 25%);
  pointer-events: none;
  transition:
    transform 0.15s ease,
    background-color 0.15s ease;
  animation: advisor-pop 0.2s ease-out;
}
.advisor-trash.is-over {
  background: var(--danger);
  transform: scale(1.25);
}
.advisor-undo {
  position: fixed;
  left: 50%;
  bottom: 1rem;
  z-index: 1040;
  display: flex;
  align-items: center;
  gap: 0.75rem;
  max-width: calc(100vw - 2rem);
  padding: 0.5rem 0.6rem 0.5rem 1rem;
  border-radius: var(--radius-pill);
  background: var(--inverse);
  color: var(--on-inverse);
  box-shadow: 0 8px 24px rgb(0 0 0 / 25%);
  font-size: 0.88rem;
  transform: translateX(-50%);
  animation: advisor-pop 0.3s ease-out;
}
.advisor-undo button {
  min-height: 36px;
  padding: 0 0.75rem;
  border: 0;
  border-radius: var(--radius-pill);
  background: var(--surface);
  color: var(--text);
  font-weight: 800;
}
/* × shows on hover or focus; a touch screen always shows it. */
.advisor-dismiss {
  position: absolute;
  top: -6px;
  left: -6px;
  display: grid;
  place-items: center;
  width: 24px;
  height: 24px;
  padding: 0;
  border: 2px solid var(--surface);
  border-radius: 50%;
  background: var(--inverse);
  color: var(--on-inverse);
  opacity: 0;
  transition: opacity 0.15s ease;
}
.advisor:hover .advisor-dismiss,
.advisor-dismiss:focus-visible {
  opacity: 1;
}
.advisor-dismiss:focus-visible {
  outline: var(--focus-ring);
  outline-offset: 2px;
}
@media (hover: none) {
  .advisor-dismiss {
    opacity: 1;
  }
}
.advisor-launcher:hover {
  transform: scale(1.06);
}
.advisor.is-dragging .advisor-launcher {
  transform: scale(1.1);
  box-shadow: 0 14px 28px rgb(var(--shadow-rgb) / 34%);
}
.advisor-launcher:focus-visible {
  outline: 3px solid var(--bs-primary);
  outline-offset: 4px;
  border-radius: 50%;
}
.advisor-bubble {
  display: flex;
  align-items: flex-start;
  gap: 0.25rem;
  width: min(16rem, calc(100vw - 2rem));
  right: 1.25rem;
  padding: 0.55rem 0.5rem 0.55rem 0.8rem;
  border-radius: 1rem;
  background: var(--bs-body-bg);
  color: var(--bs-body-color);
  box-shadow: 0 8px 24px rgb(0 0 0 / 18%);
  animation: advisor-pop 0.3s ease-out;
}
/* the tail points down at Passi */
.advisor-bubble::after {
  content: '';
  position: absolute;
  right: 1.4rem;
  bottom: -0.45rem;
  width: 0.9rem;
  height: 0.9rem;
  background: inherit;
  transform: rotate(45deg);
}
.advisor-bubble.is-placed::after {
  right: auto;
  left: calc(var(--tail) - 0.45rem);
}
.advisor-bubble.is-below::after {
  top: -0.45rem;
  bottom: auto;
}
.advisor-bubble.advisor-nudge {
  display: block;
  padding: 0;
}
.advisor-bubble-text {
  padding: 0;
  border: 0;
  background: none;
  color: inherit;
  text-align: left;
  font-size: 0.9rem;
}
.advisor-bubble-close {
  display: inline-flex;
  padding: 0.15rem;
  border: 0;
  border-radius: 50%;
  background: none;
  color: var(--bs-secondary-color);
}
@keyframes advisor-pop {
  from {
    opacity: 0;
    transform: translateY(6px) scale(0.95);
  }
}
.advisor-panel {
  container: advisor-panel / inline-size;
  display: flex;
  flex-direction: column;
  width: min(24rem, calc(100vw - 2rem));
  height: min(34rem, calc(100vh - 7rem));
  overflow: hidden;
  border: 1px solid var(--border);
  border-radius: var(--radius-md, 0.75rem);
  background: var(--bs-body-bg);
  box-shadow: 0 12px 32px rgb(0 0 0 / 20%);
}
.advisor-head {
  cursor: grab;
  touch-action: none;
  display: flex;
  align-items: center;
  gap: 0.15rem;
  padding: 0.5rem 0.4rem 0.5rem 0.75rem;
  border-bottom: 1px solid var(--border);
}
/* One line beside the buttons: on a narrow chat the end of the title gives way, never a second line. */
.advisor-title {
  flex: 1;
  min-width: 0;
  margin-left: 0.45rem;
  overflow: hidden;
  font-size: 0.95rem;
  text-overflow: ellipsis;
  white-space: nowrap;
}
/* A narrow chat (a phone) says it shorter rather than cut it. */
@container advisor-panel (max-width: 370px) {
  .advisor-title-more {
    display: none;
  }
}
.advisor-action {
  display: inline-grid;
  flex: none;
  place-items: center;
  width: 34px;
  height: 34px;
  padding: 0;
}
@media (prefers-reduced-motion: reduce) {
  .advisor-trash,
  .advisor-undo {
    animation: none;
  }
  .advisor.is-snapping,
  .advisor-trash {
    transition: none;
  }
}
@media (max-width: 767px) {
  .advisor-undo.above-tabbar {
    bottom: calc(5.5rem + env(safe-area-inset-bottom));
  }
  .advisor.above-tabbar {
    bottom: calc(5.5rem + env(safe-area-inset-bottom));
  }
}
@media (prefers-reduced-motion: reduce) {
  .advisor-bubble {
    animation: none;
  }
}
</style>
