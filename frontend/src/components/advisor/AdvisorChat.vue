<!-- Khung chat tư vấn giá với Passi. -->
<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue'
import AppIcon from '../ui/AppIcon.vue'
import AdvisorMascot from './AdvisorMascot.vue'
import { useRoute } from 'vue-router'
import { askAdvisor } from '../../api/advisor.api'
import { getProduct } from '../../api/product.api'
import { domainError } from '../../api/domain.api'
import { conditionLabel, formatPrice } from '../../composables/productPresentation'
import { getStatusLabel } from '../../utils/labels'

// "Tư vấn giá" with Passi, the robot: a chatbot that answers from items sold on the marketplace, listings on sale now and upcoming or
// running auctions (Gemini, RAG on the server). A question may come with a photo of the item (not stored on the server).
// The conversation lives only in this page; answers are plain text.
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
const draft = ref('')
const turns = ref([])
const busy = ref(false)
const error = ref('')
const list = ref(null)
const input = ref(null)
const fileInput = ref(null)
// The photo waiting to be sent: { file, url } (url shows it here; the file goes to the server once).
const photo = ref(null)
const PHOTO_TYPES = ['image/jpeg', 'image/png', 'image/webp']
const PHOTO_MAX_MB = 5
function attach(file) {
  if (!file) return
  if (!PHOTO_TYPES.includes(file.type)) {
    error.value = 'Ảnh phải là JPG, PNG hoặc WebP.'
    return
  }
  if (file.size > PHOTO_MAX_MB * 1024 * 1024) {
    error.value = `Ảnh tối đa ${PHOTO_MAX_MB} MB.`
    return
  }
  dropPhoto()
  error.value = ''
  photo.value = { file, url: URL.createObjectURL(file) }
}
function pickPhoto(event) {
  attach(event.target.files?.[0])
  event.target.value = ''
}
// A screenshot or copied photo can be pasted into the question box.
function paste(event) {
  const file = [...(event.clipboardData?.files || [])].find((item) =>
    item.type.startsWith('image/'),
  )
  if (file) {
    event.preventDefault()
    attach(file)
  }
}
function dropPhoto() {
  if (photo.value) URL.revokeObjectURL(photo.value.url)
  photo.value = null
}
onUnmounted(() => {
  clearTimeout(nudgeTimer)
  clearTimeout(hideTimer)
  document.removeEventListener('dragstart', rememberDrag)
  document.removeEventListener('dragend', forgetDrag)
  dropPhoto()
  turns.value.forEach((turn) => turn.image?.startsWith('blob:') && URL.revokeObjectURL(turn.image))
})
const canSend = computed(() => !busy.value && (draft.value.trim().length >= 2 || !!photo.value))
const suggestions = [
  'Mình muốn mua máy ảnh film, có gì không?',
  'Nồi cơm điện cũ bán khoảng bao nhiêu?',
  'Có phiên đấu giá nào sắp diễn ra không?',
]
const KINDS = { SOLD: 'Đã bán', LISTING: 'Đang bán', AUCTION: 'Đấu giá' }
const when = (value) =>
  new Date(value).toLocaleString('vi-VN', { timeStyle: 'short', dateStyle: 'short' })
const kindLabel = (source) => (source.promoted ? 'Gợi ý đấu giá' : KINDS[source.kind] || '')
// The line under the name: what was paid, what it costs now, or where the auction stands.
function detail(source) {
  const price = formatPrice(source.price)
  if (source.kind === 'SOLD')
    return `đã bán ${price}${source.sold_month ? ` · tháng ${source.sold_month}` : ''}`
  if (source.kind === 'AUCTION')
    return source.running
      ? `đang đấu giá, giá hiện tại ${price}, kết thúc ${when(source.ends_at)}`
      : `bắt đầu ${when(source.starts_at)}, giá khởi điểm ${price}`
  return `giá ${price}`
}

// Drag a listing onto Passi (its photo or card from any page, or a listing link from another tab), and its
// details show in the chat at once, read from the public product page. A photo file from the computer is
// attached like the photo button does. Dropping on the robot while the chat is closed opens it first.
const route = useRoute()
const PRODUCT_PATH = /^\/products\/([^/?#]+)\/?$/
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
// The listing as a card in the chat; `context` is what Passi remembers of it for follow-up questions.
function listingCard(product) {
  const discount = Number(product.discount_percent)
  const photo =
    product.primary_image?.url ||
    product.images?.find((image) => image.is_primary)?.url ||
    product.images?.[0]?.url ||
    ''
  return {
    slug: product.slug,
    name: product.name,
    photo,
    price: formatPrice(product.auction?.current_price || product.price),
    compare: product.compare_at_price && discount > 0 ? formatPrice(product.compare_at_price) : '',
    discount: discount > 0 ? Math.round(discount) : 0,
    condition: product.condition ? conditionLabel(product.condition) : '',
    auction: product.auction ? getStatusLabel(product.auction.status, 'auction') : '',
    shop: product.shop?.name || '',
    place: product.shop?.province_name || '',
    rating: Number(product.average_rating) > 0 ? Number(product.average_rating).toFixed(1) : '',
    reviews: Number(product.review_count) || 0,
    stock: Number.isFinite(Number(product.stock_quantity)) ? Number(product.stock_quantity) : null,
    about: String(product.description || '')
      .replace(/\s+/g, ' ')
      .trim()
      .slice(0, 160),
  }
}
async function showProduct(slug) {
  if (busy.value) return
  error.value = ''
  busy.value = true
  scrollDown()
  try {
    const card = listingCard(await getProduct(slug))
    const facts = [
      `giá ${card.price}`,
      card.condition && `tình trạng ${card.condition}`,
      card.shop && `gian hàng ${card.shop}`,
      card.place,
    ].filter(Boolean)
    addTurn({
      role: 'user',
      text: '',
      image: card.photo,
      imageAlt: `Ảnh tin ${card.name}`,
      context: `Mình thả tin "${card.name}" vào để xem thông tin.`,
    })
    addTurn({
      role: 'model',
      text: 'Thông tin tin đăng bạn vừa thả vào:',
      listing: card,
      context: `Tin "${card.name}": ${facts.join(', ')}.`,
    })
  } catch (err) {
    error.value = err.response?.status === 404 ? 'Tin này không còn trên sàn.' : domainError(err)
  } finally {
    busy.value = false
    scrollDown()
  }
}
// The follow-up asks with the listing spelled out, so the answer does not depend on the history alone.
const askAbout = (card) =>
  send(
    `Tin "${card.name}"${card.condition ? `, tình trạng ${card.condition}` : ''} đang bán ${card.price}. Giá này có hợp lý không?`,
  )

async function scrollDown() {
  await nextTick()
  if (list.value) list.value.scrollTop = list.value.scrollHeight
}
const launcherMood = computed(() => (busy.value ? 'thinking' : bubble.value ? 'wave' : 'hello'))
// The conversation reads like a messenger (Zalo): runs of turns from one side are grouped, Passi's face and the
// time show on the last turn of a run, a time chip opens the chat and any gap over ten minutes, and the latest
// question says whether Passi has answered it. Answers that arrive while the chat is closed are counted on
// the robot.
const RUN_BREAK = 10 * 60_000
const unread = ref(0)
function addTurn(turn) {
  turns.value.push({ at: Date.now(), ...turn })
  if (turn.role === 'model' && !open.value) unread.value++
}
const clock = (at) =>
  new Date(at).toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' })
function stampOf(at) {
  const day = new Date(at)
  const today = day.toDateString() === new Date().toDateString()
  return `${clock(at)} ${today ? 'Hôm nay' : day.toLocaleDateString('vi-VN', { day: '2-digit', month: '2-digit' })}`
}
const thread = computed(() => {
  const list = turns.value
  let lastQuestion = -1
  list.forEach((turn, index) => turn.role === 'user' && (lastQuestion = index))
  return list.map((turn, index) => {
    const before = list[index - 1]
    const after = list[index + 1]
    const opens = !before || turn.at - before.at > RUN_BREAK
    const last = !after || after.role !== turn.role || after.at - turn.at > RUN_BREAK
    let status = ''
    if (index === lastQuestion) status = index === list.length - 1 ? 'Đã gửi' : 'Đã xem'
    return {
      turn,
      index,
      first: opens || before.role !== turn.role,
      last,
      stamp: opens ? stampOf(turn.at) : '',
      time: last ? clock(turn.at) : '',
      iso: new Date(turn.at).toISOString(),
      status,
    }
  })
})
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
const HIDE = 'passi-hidden'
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
watch(open, (now) => {
  if (now) unread.value = 0
  else snap()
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
})
async function toggle() {
  open.value = !open.value
  bubble.value = false
  if (open.value) {
    placePanel()
    await nextTick()
    input.value?.focus()
  }
}
function failure(err) {
  const status = err.response?.status
  if (status === 503)
    return err.response?.data?.message || 'Chatbot tư vấn tạm thời không trả lời được.'
  if (status === 429) return 'Bạn đã hỏi nhiều câu liên tiếp. Vui lòng chờ một lúc rồi hỏi tiếp.'
  if (status === 422)
    return err.response?.data?.errors?.image
      ? `Ảnh phải là JPG, PNG hoặc WebP, tối đa ${PHOTO_MAX_MB} MB.`
      : 'Câu hỏi cần từ 2 đến 500 ký tự.'
  // The server answered with an error: not a connection problem.
  if (status >= 500) return 'Passi đang gặp sự cố, bạn thử lại sau ít phút nhé.'
  return domainError(err)
}
async function send(text = draft.value) {
  const message = text.trim()
  const sent = photo.value
  if ((message.length < 2 && !sent) || busy.value) return
  // Earlier turns give the context of follow-up questions ("còn loại rẻ hơn không?"); a photo is
  // remembered by what Passi saw in it.
  const history = turns.value
    .slice(-6)
    .map(({ role, text: said, context }) => ({ role, text: context || said }))
  addTurn({ role: 'user', text: message, image: sent?.url })
  draft.value = ''
  photo.value = null
  error.value = ''
  busy.value = true
  scrollDown()
  try {
    const reply = await askAdvisor(message, history, sent?.file)
    if (sent) {
      const seen = reply.image_description
        ? `(Ảnh: ${reply.image_description})`
        : '(Ảnh một món đồ)'
      turns.value[turns.value.length - 1].context = message ? `${message}\n${seen}` : seen
    }
    addTurn({
      role: 'model',
      text: reply.answer,
      sources: reply.sources,
      documents: reply.documents,
    })
  } catch (err) {
    error.value = failure(err)
    // The question can be sent again as it was, photo included.
    turns.value.pop()
    draft.value = message
    if (sent) {
      dropPhoto()
      photo.value = sent
    }
  } finally {
    busy.value = false
    scrollDown()
  }
}
function keydown(event) {
  if (event.key === 'Enter' && !event.shiftKey) {
    event.preventDefault()
    send()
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
        <div class="advisor-title">
          <strong>Passi · Tư vấn giá đồ cũ</strong>
          <small class="d-block text-secondary"
            >Hỏi bằng chữ hoặc gửi ảnh món đồ. Giá dựa trên dữ liệu của sàn, chỉ để tham
            khảo.</small
          >
        </div>
        <button
          v-if="spot"
          type="button"
          class="btn btn-sm btn-link"
          aria-label="Đưa Passi về góc màn hình"
          title="Đưa Passi về góc màn hình"
          data-advisor-reset
          @click="resetSpot"
        >
          <AppIcon name="refresh" :size="16" />
        </button>
        <button type="button" class="btn btn-sm btn-link" aria-label="Đóng" @click="open = false">
          <AppIcon name="close" :size="18" />
        </button>
      </header>
      <div ref="list" class="advisor-list" aria-live="polite">
        <div v-if="!turns.length" class="advisor-empty">
          <div class="advisor-hello" data-advisor-hello>
            <AdvisorMascot :size="64" mood="wave" />
            <p class="advisor-turn is-bot mb-0">
              Xin chào, mình là <strong>Passi</strong>, trợ lý tư vấn của Passdi! Bạn nhập tên món
              đồ hoặc gửi ảnh, mình sẽ dự đoán giá từ các món đã bán, tin đang bán và phiên đấu giá
              của sàn.
            </p>
          </div>
          <button
            v-for="text in suggestions"
            :key="text"
            type="button"
            class="btn btn-sm btn-outline-secondary advisor-chip"
            data-advisor-suggestion
            @click="send(text)"
          >
            {{ text }}
          </button>
        </div>
        <template
          v-for="{ turn, index, first, last, stamp, time, iso, status } in thread"
          :key="index"
        >
          <p v-if="stamp" class="advisor-stamp" data-advisor-stamp>{{ stamp }}</p>
          <div
            class="advisor-row"
            :class="[
              turn.role === 'user' ? 'is-user' : 'is-bot',
              { 'is-first': first, 'is-last': last },
            ]"
          >
            <span v-if="turn.role === 'model'" class="advisor-avatar"
              ><AdvisorMascot v-if="last" :size="28"
            /></span>
            <article
              class="advisor-turn"
              :class="turn.role === 'user' ? 'is-user' : 'is-bot'"
              :data-advisor-turn="turn.role"
            >
              <img
                v-if="turn.image"
                :src="turn.image"
                :alt="turn.imageAlt || 'Ảnh món đồ bạn gửi'"
                class="advisor-photo"
                data-advisor-photo
              />
              <p v-if="turn.text" class="advisor-text">{{ turn.text }}</p>
              <!-- a listing dropped onto the chat: its details, a link and a price question -->
              <div v-if="turn.listing" class="advisor-listing" data-advisor-listing>
                <RouterLink :to="`/products/${turn.listing.slug}`" class="advisor-listing-head">
                  <img v-if="turn.listing.photo" :src="turn.listing.photo" alt="" />
                  <span>
                    <strong>{{ turn.listing.name }}</strong>
                    <span class="advisor-listing-price"
                      >{{ turn.listing.price
                      }}<s v-if="turn.listing.compare">{{ turn.listing.compare }}</s
                      ><em v-if="turn.listing.discount">-{{ turn.listing.discount }}%</em></span
                    >
                  </span>
                </RouterLink>
                <dl class="advisor-listing-facts">
                  <template v-if="turn.listing.condition">
                    <dt>Tình trạng</dt>
                    <dd>{{ turn.listing.condition }}</dd>
                  </template>
                  <template v-if="turn.listing.auction">
                    <dt>Đấu giá</dt>
                    <dd>{{ turn.listing.auction }}</dd>
                  </template>
                  <template v-if="turn.listing.shop">
                    <dt>Gian hàng</dt>
                    <dd>
                      {{ turn.listing.shop
                      }}<template v-if="turn.listing.place"> · {{ turn.listing.place }}</template>
                    </dd>
                  </template>
                  <template v-if="turn.listing.rating">
                    <dt>Đánh giá</dt>
                    <dd>{{ turn.listing.rating }}/5 ({{ turn.listing.reviews }} lượt)</dd>
                  </template>
                  <template v-if="turn.listing.stock !== null">
                    <dt>Còn</dt>
                    <dd>{{ turn.listing.stock }} sản phẩm</dd>
                  </template>
                </dl>
                <p v-if="turn.listing.about" class="advisor-listing-about">
                  {{ turn.listing.about }}
                </p>
                <div class="advisor-listing-actions">
                  <RouterLink :to="`/products/${turn.listing.slug}`" class="btn btn-sm btn-primary"
                    >Xem tin</RouterLink
                  >
                  <button
                    type="button"
                    class="btn btn-sm btn-outline-secondary"
                    :disabled="busy"
                    data-advisor-listing-ask
                    @click="askAbout(turn.listing)"
                  >
                    Giá này có hợp lý không?
                  </button>
                </div>
              </div>
              <!-- the items the answer mentions, without numbers: each with its link -->
              <ul v-if="turn.sources?.length" class="advisor-sources" data-advisor-sources>
                <li
                  v-for="source in turn.sources"
                  :key="source.number"
                  :data-source-kind="source.kind"
                >
                  <span class="advisor-kind" :class="{ 'is-promoted': source.promoted }">{{
                    kindLabel(source)
                  }}</span>
                  <RouterLink v-if="source.route" :to="source.route">{{
                    source.product_name
                  }}</RouterLink>
                  <span v-else>{{ source.product_name }}</span>
                  <small class="d-block text-secondary">{{ detail(source) }}</small>
                </li>
              </ul>
              <time v-if="time" class="advisor-time" :datetime="iso" data-advisor-time>{{
                time
              }}</time>
            </article>
          </div>
          <p v-if="status" class="advisor-status" data-advisor-status>{{ status }}</p>
        </template>
        <div v-if="busy" class="advisor-row is-bot is-first is-last" data-advisor-busy>
          <span class="advisor-avatar"><AdvisorMascot :size="28" mood="thinking" /></span>
          <p class="advisor-turn is-bot advisor-typing">
            <span class="advisor-dots" aria-hidden="true"
              ><span></span><span></span><span></span
            ></span>
            <span>Passi đang tìm trong dữ liệu của sàn…</span>
          </p>
        </div>
      </div>
      <p v-if="error" class="alert alert-danger py-2 small m-2" role="alert" data-advisor-error>
        {{ error }}
      </p>
      <div v-if="photo" class="advisor-attached" data-advisor-attached>
        <img :src="photo.url" alt="Ảnh món đồ sắp gửi" />
        <span class="small text-secondary flex-grow-1"
          >Ảnh món đồ, gửi kèm câu hỏi (có thể bỏ trống)</span
        >
        <button
          type="button"
          class="btn btn-sm btn-link"
          aria-label="Bỏ ảnh"
          data-advisor-photo-remove
          :disabled="busy"
          @click="dropPhoto"
        >
          <AppIcon name="close" :size="16" />
        </button>
      </div>
      <form class="advisor-form" @submit.prevent="send()">
        <input
          ref="fileInput"
          type="file"
          class="d-none"
          accept="image/jpeg,image/png,image/webp"
          data-advisor-file
          @change="pickPhoto"
        />
        <button
          type="button"
          class="btn btn-outline-secondary"
          :disabled="busy"
          aria-label="Gửi ảnh món đồ"
          title="Gửi ảnh món đồ (JPG, PNG, WebP, tối đa 5 MB)"
          data-advisor-attach
          @click="fileInput?.click()"
        >
          <AppIcon name="image" :size="18" />
        </button>
        <label class="visually-hidden" for="advisor-input">Câu hỏi</label>
        <textarea
          id="advisor-input"
          ref="input"
          v-model="draft"
          class="form-control"
          rows="2"
          maxlength="500"
          placeholder="Nhập câu hỏi hoặc gửi ảnh, Enter để gửi"
          :disabled="busy"
          @keydown="keydown"
          @paste="paste"
        />
        <button
          type="submit"
          class="btn btn-primary"
          :disabled="!canSend"
          aria-label="Gửi câu hỏi"
          data-advisor-send
        >
          <AppIcon name="send" :size="18" />
        </button>
      </form>
    </section>
    <div
      v-if="bubble && !open"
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
.advisor-listing {
  display: grid;
  gap: 0.5rem;
  margin-top: 0.5rem;
  padding: 0.6rem;
  border: 1px solid var(--border);
  border-radius: 0.85rem;
  background: var(--surface);
}
.advisor-listing-head {
  display: flex;
  gap: 0.6rem;
  align-items: center;
  color: var(--text);
  text-decoration: none;
}
.advisor-listing-head img {
  flex: none;
  width: 56px;
  height: 56px;
  border-radius: 0.6rem;
  object-fit: cover;
}
.advisor-listing-head strong {
  display: block;
  line-height: 1.3;
}
.advisor-listing-head:hover strong {
  text-decoration: underline;
}
.advisor-listing-price {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 0.4rem;
  color: var(--price);
  font-weight: 800;
}
.advisor-listing-price s {
  color: var(--muted);
  font-size: 0.85em;
  font-weight: 500;
}
.advisor-listing-price em {
  padding: 0 0.35rem;
  border-radius: var(--radius-pill);
  background: var(--primary);
  color: var(--on-primary);
  font-size: 0.75em;
  font-style: normal;
}
.advisor-listing-facts {
  display: grid;
  grid-template-columns: auto 1fr;
  gap: 0.15rem 0.6rem;
  margin: 0;
  font-size: var(--font-size-small);
}
.advisor-listing-facts dt {
  color: var(--muted);
  font-weight: 500;
}
.advisor-listing-facts dd {
  margin: 0;
}
.advisor-listing-about {
  margin: 0;
  color: var(--muted);
  font-size: var(--font-size-small);
}
.advisor-listing-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 0.4rem;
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
  gap: 0.6rem;
  padding: 0.6rem 0.75rem 0.5rem;
  border-bottom: 1px solid var(--border);
}
.advisor-title {
  flex: 1;
  min-width: 0;
}
.advisor-hello {
  display: flex;
  align-items: flex-end;
  gap: 0.5rem;
  margin-bottom: 0.4rem;
}
.advisor-row {
  display: flex;
  align-items: flex-end;
  gap: 0.4rem;
  max-width: 88%;
}
.advisor-row.is-first {
  margin-top: 0.6rem;
}
.advisor-avatar {
  flex: none;
  width: 28px;
  line-height: 0;
}
.advisor-row.is-user {
  justify-self: end;
}
.advisor-row.is-bot {
  justify-self: start;
}
.advisor-list {
  flex: 1;
  overflow-y: auto;
  padding: 0.5rem 0.75rem 1rem;
  display: grid;
  align-content: start;
  gap: 3px;
  background: var(--surface-2);
}
.advisor-empty {
  display: grid;
  gap: 0.4rem;
}
.advisor-chip {
  text-align: left;
  white-space: normal;
}
.advisor-turn {
  min-width: 0;
  padding: 0.5rem 0.75rem;
  border: 1px solid transparent;
  border-radius: 14px;
  box-shadow: 0 1px 2px rgb(var(--shadow-rgb) / 10%);
}
.advisor-turn.is-user {
  border-color: color-mix(in srgb, var(--primary) 18%, transparent);
  background: var(--primary-soft);
  color: var(--primary-ink);
}
.advisor-turn.is-bot {
  border-color: var(--border);
  background: var(--surface);
  color: var(--text);
}
/* Inside a run the corners on the speaker's side tighten, as in a messenger. */
.advisor-row.is-bot:not(.is-first) .advisor-turn {
  border-top-left-radius: 4px;
}
.advisor-row.is-bot:not(.is-last) .advisor-turn {
  border-bottom-left-radius: 4px;
}
.advisor-row.is-user:not(.is-first) .advisor-turn {
  border-top-right-radius: 4px;
}
.advisor-row.is-user:not(.is-last) .advisor-turn {
  border-bottom-right-radius: 4px;
}
.advisor-time {
  display: block;
  margin-top: 0.25rem;
  font-size: 0.7rem;
  opacity: 0.75;
}
.advisor-stamp {
  justify-self: center;
  margin: 0.75rem 0 0;
  padding: 0.15rem 0.7rem;
  border-radius: var(--radius-pill);
  background: color-mix(in srgb, var(--text) 9%, transparent);
  color: var(--text);
  font-size: 0.7rem;
  font-weight: 600;
}
.advisor-status {
  justify-self: end;
  margin: 0.15rem 0.2rem 0;
  color: var(--muted);
  font-size: 0.7rem;
}
.advisor-text {
  margin: 0;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}
.advisor-sources {
  margin: 0.4rem 0 0;
  padding: 0;
  list-style: none;
  font-size: 0.8rem;
}
.advisor-sources li {
  padding-top: 0.3rem;
  border-top: 1px solid var(--border, #dfe5e2);
}
.advisor-sources li + li {
  margin-top: 0.3rem;
}
.advisor-kind {
  display: inline-block;
  margin-right: 0.3rem;
  padding: 0 0.35rem;
  border-radius: 999px;
  background: var(--bs-secondary-bg, #e9ecef);
  font-size: 0.7rem;
}
.advisor-kind.is-promoted {
  background: var(--bs-warning-bg-subtle, #fff4d6);
  color: var(--bs-warning-text-emphasis, #6b4e00);
}
.advisor-typing {
  display: flex;
  align-items: center;
  gap: 0.55rem;
  margin: 0;
  color: var(--muted);
  font-size: var(--font-size-small);
}
.advisor-dots {
  display: inline-flex;
  gap: 3px;
}
.advisor-dots span {
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background: currentColor;
  animation: advisor-dot 1.2s infinite;
}
.advisor-dots span:nth-child(2) {
  animation-delay: 0.2s;
}
.advisor-dots span:nth-child(3) {
  animation-delay: 0.4s;
}
@keyframes advisor-dot {
  0%,
  60%,
  100% {
    opacity: 0.3;
    transform: none;
  }
  30% {
    opacity: 1;
    transform: translateY(-3px);
  }
}
@media (prefers-reduced-motion: reduce) {
  .advisor-dots span,
  .advisor-trash,
  .advisor-undo {
    animation: none;
  }
  .advisor.is-snapping,
  .advisor-trash {
    transition: none;
  }
}
.advisor-form {
  display: flex;
  gap: 0.5rem;
  padding: 0.6rem;
  border-top: 1px solid var(--border);
}
.advisor-form textarea {
  resize: none;
}
.advisor-form > .btn {
  align-self: stretch;
}
.advisor-photo {
  display: block;
  max-width: 100%;
  max-height: 10rem;
  margin-bottom: 0.35rem;
  border-radius: 0.5rem;
  object-fit: cover;
}
.advisor-attached {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  padding: 0.4rem 0.6rem 0;
}
.advisor-attached img {
  width: 3rem;
  height: 3rem;
  border-radius: 0.4rem;
  object-fit: cover;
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
