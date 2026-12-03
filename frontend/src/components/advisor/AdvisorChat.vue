<!-- Khung chat tư vấn giá với Passi. -->
<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref } from 'vue'
import AppIcon from '../ui/AppIcon.vue'
import AdvisorMascot from './AdvisorMascot.vue'
import { askAdvisor } from '../../api/advisor.api'
import { domainError } from '../../api/domain.api'
import { formatPrice } from '../../composables/productPresentation'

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
  dropPhoto()
  turns.value.forEach((turn) => turn.image && URL.revokeObjectURL(turn.image))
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

async function scrollDown() {
  await nextTick()
  if (list.value) list.value.scrollTop = list.value.scrollHeight
}
const launcherMood = computed(() => (busy.value ? 'thinking' : bubble.value ? 'wave' : 'hello'))
async function toggle() {
  open.value = !open.value
  bubble.value = false
  if (open.value) {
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
  turns.value.push({ role: 'user', text: message, image: sent?.url })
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
    turns.value.push({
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
  <div class="advisor" :class="{ 'above-tabbar': aboveTabbar }">
    <section
      v-if="open"
      id="advisor-panel"
      class="advisor-panel"
      role="dialog"
      aria-label="Passi, tư vấn giá đồ cũ"
      data-advisor-panel
      @keydown.esc="open = false"
    >
      <header class="advisor-head">
        <AdvisorMascot :size="40" :mood="busy ? 'thinking' : 'idle'" />
        <div class="advisor-title">
          <strong>Passi · Tư vấn giá đồ cũ</strong>
          <small class="d-block text-secondary"
            >Hỏi bằng chữ hoặc gửi ảnh món đồ. Giá dựa trên dữ liệu của sàn, chỉ để tham
            khảo.</small
          >
        </div>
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
        <div
          v-for="(turn, index) in turns"
          :key="index"
          class="advisor-row"
          :class="turn.role === 'user' ? 'is-user' : 'is-bot'"
        >
          <AdvisorMascot v-if="turn.role === 'model'" :size="28" />
          <article
            class="advisor-turn"
            :class="turn.role === 'user' ? 'is-user' : 'is-bot'"
            :data-advisor-turn="turn.role"
          >
            <img
              v-if="turn.image"
              :src="turn.image"
              alt="Ảnh món đồ bạn gửi"
              class="advisor-photo"
              data-advisor-photo
            />
            <p v-if="turn.text" class="advisor-text">{{ turn.text }}</p>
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
          </article>
        </div>
        <div v-if="busy" class="advisor-row is-bot" data-advisor-busy>
          <AdvisorMascot :size="28" mood="thinking" />
          <p class="advisor-typing small text-secondary">
            Passi đang tìm trong dữ liệu của sàn<span class="advisor-dots" aria-hidden="true"
              ><span>.</span><span>.</span><span>.</span></span
            >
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
    <div v-if="bubble && !open" class="advisor-bubble" role="status" data-advisor-bubble>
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
      type="button"
      class="advisor-launcher"
      :aria-expanded="open"
      aria-controls="advisor-panel"
      :aria-label="open ? 'Đóng khung tư vấn' : 'Hỏi Passi'"
      :title="open ? 'Đóng khung tư vấn' : 'Hỏi Passi'"
      data-advisor-toggle
      @click="toggle"
    >
      <AdvisorMascot :size="72" :mood="launcherMood" />
    </button>
  </div>
</template>
<style scoped>
.advisor {
  position: fixed;
  right: 1rem;
  bottom: 1rem;
  z-index: 1040;
  display: grid;
  justify-items: end;
  gap: 0.75rem;
}
.advisor-launcher {
  padding: 0;
  border: 0;
  background: none;
  line-height: 0;
  filter: drop-shadow(0 6px 10px rgb(0 0 0 / 22%));
  transition: transform 0.15s ease;
}
.advisor-launcher:hover {
  transform: scale(1.06);
}
.advisor-launcher:focus-visible {
  outline: 3px solid var(--bs-primary);
  outline-offset: 4px;
  border-radius: 50%;
}
.advisor-bubble {
  position: relative;
  display: flex;
  align-items: flex-start;
  gap: 0.25rem;
  max-width: min(16rem, calc(100vw - 2rem));
  margin-right: 1.25rem;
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
  max-width: 92%;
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
  padding: 0.75rem;
  display: grid;
  align-content: start;
  gap: 0.6rem;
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
  padding: 0.5rem 0.7rem;
  border-radius: 0.75rem;
}
.advisor-turn.is-user {
  background: var(--bs-primary);
  color: #fff;
}
.advisor-turn.is-bot {
  background: var(--bs-tertiary-bg, #f2f4f3);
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
  margin: 0;
}
.advisor-dots span {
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
    opacity: 0.2;
  }
  30% {
    opacity: 1;
  }
}
@media (prefers-reduced-motion: reduce) {
  .advisor-dots span {
    animation: none;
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
