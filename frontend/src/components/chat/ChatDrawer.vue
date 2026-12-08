<!-- Khung tin nhắn nổi và bong bóng hội thoại. -->
<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue'
import { useMessaging } from '../../composables/useMessaging'
import EmptyState from '../ui/EmptyState.vue'
import AppIcon from '../ui/AppIcon.vue'
import { formatPrice } from '../../composables/productPresentation'
// Messages work like a messenger's chat heads (Zalo, Messenger on the web): a small window floats in the corner
// over the page, which stays usable, with the conversation list, then one conversation. Each conversation
// opened becomes a round bubble (the partner's initials, the unread count) in a row beside Passi: a tap opens
// or folds it, its × drops it. Leaving the page folds the window away; the bubbles stay for the visit.
const chat = useMessaging(),
  panel = ref(null),
  closeButton = ref(null),
  history = ref(null)
let previousFocus,
  previousOverflow,
  locked = false
const bodyLength = computed(() => Array.from(chat?.draft.value || '').length)
// Photos (up to 5, 5 MB each) or one video (50 MB); the server checks again.
const fileError = ref('')
function pickFiles(event) {
  const picked = Array.from(event.target.files || [])
  event.target.value = ''
  const videos = picked.filter((file) => file.type.startsWith('video/'))
  fileError.value =
    videos.length > 1 || (videos.length === 1 && picked.length > 1)
      ? 'Mỗi tin nhắn gửi 1 video, hoặc tối đa 5 ảnh.'
      : picked.length > 5
        ? 'Tối đa 5 ảnh mỗi tin nhắn.'
        : picked.some((file) => file.type.startsWith('image/') && file.size > 5 * 1024 * 1024)
          ? 'Mỗi ảnh tối đa 5 MB.'
          : videos.some((file) => file.size > 50 * 1024 * 1024)
            ? 'Video tối đa 50 MB.'
            : ''
  if (!fileError.value) chat.files.value = picked
}
const time = (value) =>
  value
    ? new Intl.DateTimeFormat('vi-VN', {
        day: '2-digit',
        month: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
      }).format(new Date(value))
    : ''
const clock = (value) =>
  new Intl.DateTimeFormat('vi-VN', { hour: '2-digit', minute: '2-digit' }).format(new Date(value))
function stampOf(value) {
  const day = new Date(value)
  const today = day.toDateString() === new Date().toDateString()
  return `${clock(value)} ${
    today ? 'Hôm nay' : new Intl.DateTimeFormat('vi-VN', { day: '2-digit', month: '2-digit' }).format(day)
  }`
}
// "Vũ Quang Huy" → "QH": the last two words, as a messenger's avatar does.
const initials = (name = '') =>
  name
    .trim()
    .split(/\s+/)
    .slice(-2)
    .map((word) => word[0] || '')
    .join('')
    .toUpperCase() || '?'
const partnerName = computed(() => chat?.active.value?.partner?.name || '')

// The thread reads like a messenger: runs from one side are grouped, the time and the partner's initials sit on
// the last message of a run, and a time chip opens the thread and any gap over ten minutes.
const RUN_BREAK = 10 * 60_000
const isMine = (message) => message.sender_id === String(chat?.auth.user?.id)
const thread = computed(() => {
  const list = chat?.messages.value || []
  return list.map((message, index) => {
    const before = list[index - 1]
    const after = list[index + 1]
    const at = Date.parse(message.created_at)
    const opens = !before || at - Date.parse(before.created_at) > RUN_BREAK
    const mine = isMine(message)
    return {
      message,
      mine,
      first: opens || isMine(before) !== mine,
      last: !after || isMine(after) !== mine || Date.parse(after.created_at) - at > RUN_BREAK,
      stamp: opens && Number.isFinite(at) ? stampOf(at) : '',
    }
  })
})

// The bubbles: the conversations opened in this visit, newest first, kept per account for the visit.
const HEADS_MAX = 4
const heads = ref([])
const headsKey = () => `chat-heads:${chat?.auth.user?.id || ''}`
function loadHeads() {
  try {
    heads.value = (chat?.auth.user && JSON.parse(sessionStorage.getItem(headsKey()))) || []
  } catch {
    heads.value = []
  }
}
const saveHeads = () => sessionStorage.setItem(headsKey(), JSON.stringify(heads.value))
// Enough of a conversation to open it again before the list has loaded.
const snapshot = (conversation) => ({
  id: conversation.id,
  partner: { name: conversation.partner?.name || '' },
  product: conversation.product
    ? { name: conversation.product.name, slug: conversation.product.slug, price: conversation.product.price }
    : null,
  product_unavailable: Boolean(conversation.product_unavailable),
})
watch(() => chat?.auth.user?.id, loadHeads, { immediate: true })
watch(
  () => chat?.active.value?.id,
  (id) => {
    if (!id) return
    heads.value = [snapshot(chat.active.value), ...heads.value.filter((head) => head.id !== id)].slice(
      0,
      HEADS_MAX,
    )
    saveHeads()
  },
)
const showing = (head) => chat?.opened.value && chat.active.value?.id === head.id
const unreadOf = (head) =>
  showing(head) ? 0 : chat?.conversations.value.find((row) => row.id === head.id)?.unread_count || 0
function headLabel(head) {
  const unread = unreadOf(head)
  const product = head.product?.name ? ` về ${head.product.name}` : ''
  return `${showing(head) ? 'Thu nhỏ' : 'Mở'} hội thoại với ${head.partner.name}${product}${
    unread ? `, ${unread} tin chưa đọc` : ''
  }`
}
function openHead(head) {
  if (showing(head)) {
    chat.close()
    return
  }
  if (chat.active.value?.id === head.id) {
    void chat.open()
    return
  }
  void chat.selectConversation(chat.conversations.value.find((row) => row.id === head.id) || head)
}
function dropHead(head) {
  heads.value = heads.value.filter((row) => row.id !== head.id)
  saveHeads()
  if (chat.active.value?.id !== head.id) return
  chat.close()
  chat.back()
}
// × on the window: the conversation's bubble goes too. "–" folds the window and keeps the bubble.
function closeWindow() {
  const active = chat.active.value
  if (active) dropHead(active)
  else chat.close()
}

// The bubbles can be dragged anywhere, like Passi: let go and they line up one above the other on the nearer
// side of the screen, at that height, kept for the next visit. Until then they sit in their row beside Passi.
// The window opens on the side they are on.
const HEADS_SPOT = 'chat-heads-spot'
const EDGE = 8
const FACE = 52
const STEP = FACE + 12
const viewport = ref({ width: window.innerWidth, height: window.innerHeight })
function readHeadsSpot() {
  try {
    const saved = JSON.parse(localStorage.getItem(HEADS_SPOT))
    if (saved && ['left', 'right'].includes(saved.side) && saved.ry >= 0 && saved.ry <= 1) return saved
  } catch {
    /* no remembered spot */
  }
  return null
}
const headsSpot = ref(readHeadsSpot())
const headsDrag = ref(null)
const headsSnapping = ref(false)
const clamp = (value, low, high) => Math.min(Math.max(value, low), Math.max(low, high))
// The tab bar of a phone stays clear.
const usableHeight = () => viewport.value.height - (viewport.value.width < 768 ? 88 : 0)
const stackHeight = () => heads.value.length * STEP - 12
const headsStyle = computed(() => {
  if (headsDrag.value) return { left: `${headsDrag.value.x}px`, top: `${headsDrag.value.y}px` }
  if (!headsSpot.value) return null
  const room = Math.max(0, usableHeight() - stackHeight() - 2 * EDGE)
  const left = headsSpot.value.side === 'left' ? EDGE : viewport.value.width - FACE - EDGE
  return { left: `${left}px`, top: `${Math.round(EDGE + headsSpot.value.ry * room)}px` }
})
let headPress = null
let swallowHeadClick = false
function headPressStart(event, index) {
  if (event.button !== 0) return
  const box = event.currentTarget.getBoundingClientRect()
  headPress = {
    id: event.pointerId,
    sx: event.clientX,
    sy: event.clientY,
    // Where the bubble was taken, so the stack hangs from the pointer at that bubble.
    dx: event.clientX - box.left,
    dy: event.clientY - box.top + index * STEP,
    moved: false,
  }
  window.addEventListener('pointermove', headPressMove)
  window.addEventListener('pointerup', headPressEnd)
  window.addEventListener('pointercancel', headPressEnd)
}
function headPressMove(event) {
  if (!headPress || event.pointerId !== headPress.id) return
  if (!headPress.moved && Math.hypot(event.clientX - headPress.sx, event.clientY - headPress.sy) < 6)
    return
  headPress.moved = true
  event.preventDefault?.()
  headsDrag.value = {
    x: Math.round(clamp(event.clientX - headPress.dx, EDGE, viewport.value.width - FACE - EDGE)),
    y: Math.round(clamp(event.clientY - headPress.dy, EDGE, usableHeight() - stackHeight() - EDGE)),
  }
}
function headPressEnd() {
  window.removeEventListener('pointermove', headPressMove)
  window.removeEventListener('pointerup', headPressEnd)
  window.removeEventListener('pointercancel', headPressEnd)
  const drag = headsDrag.value
  if (headPress?.moved && drag) {
    // The click that ends a drag does not open the conversation.
    swallowHeadClick = true
    setTimeout(() => (swallowHeadClick = false))
    const room = Math.max(1, usableHeight() - stackHeight() - 2 * EDGE)
    headsSpot.value = {
      side: drag.x + FACE / 2 < viewport.value.width / 2 ? 'left' : 'right',
      ry: clamp((drag.y - EDGE) / room, 0, 1),
    }
    localStorage.setItem(HEADS_SPOT, JSON.stringify(headsSpot.value))
    headsSnapping.value = true
    setTimeout(() => (headsSnapping.value = false), 350)
  }
  headPress = null
  headsDrag.value = null
}
function headClick(head) {
  if (swallowHeadClick) {
    swallowHeadClick = false
    return
  }
  openHead(head)
}
// Back to the row beside Passi.
function resetHeads() {
  headsSpot.value = null
  localStorage.removeItem(HEADS_SPOT)
}
const measure = () =>
  (viewport.value = { width: window.innerWidth, height: window.innerHeight })
onMounted(() => window.addEventListener('resize', measure))
onUnmounted(() => {
  window.removeEventListener('resize', measure)
  headPressEnd()
})

// The window is not modal: on a computer the page behind stays usable. A phone shows it full screen, with
// the page behind held still.
const phone = () => window.matchMedia?.('(max-width: 767px)').matches
function release() {
  if (locked) {
    document.body.style.overflow = previousOverflow
    locked = false
  }
  if (previousFocus?.isConnected) previousFocus.focus()
  previousFocus = null
}
watch(
  () => chat?.opened.value,
  async (opened) => {
    if (!opened) {
      release()
      return
    }
    previousFocus = document.activeElement
    if (phone()) {
      previousOverflow = document.body.style.overflow
      document.body.style.overflow = 'hidden'
      locked = true
    }
    await nextTick()
    closeButton.value?.focus()
  },
)
watch(
  () => chat?.messages.value.at(-1)?.id,
  async () => {
    const atBottom =
      !history.value ||
      history.value.scrollHeight - history.value.scrollTop - history.value.clientHeight < 80
    await nextTick()
    if (atBottom && history.value) history.value.scrollTop = history.value.scrollHeight
  },
)
function keyboard(event) {
  if (event.key !== 'Escape') return
  event.preventDefault()
  chat.close()
}
onUnmounted(release)
</script>
<template>
  <Teleport to="body">
    <nav
      v-if="chat?.auth.isAuthenticated && heads.length"
      class="chat-heads"
      :class="{
        'is-covered': chat.opened.value,
        'is-docked': headsSpot || headsDrag,
        'is-dragging': headsDrag,
        'is-snapping': headsSnapping,
      }"
      :style="headsStyle"
      aria-label="Bong bóng hội thoại"
      data-chat-heads
    >
      <div
        v-for="(head, index) in heads"
        :key="head.id"
        class="chat-head"
        :class="{ 'is-open': showing(head) }"
        data-chat-head
      >
        <button
          type="button"
          class="chat-head-face"
          :aria-label="headLabel(head)"
          :aria-pressed="showing(head)"
          :title="`${head.partner.name} · kéo để đổi chỗ`"
          data-chat-head-open
          @pointerdown="headPressStart($event, index)"
          @click="headClick(head)"
          @keydown.home.prevent="resetHeads"
        >
          {{ initials(head.partner.name) }}
        </button>
        <span v-if="unreadOf(head)" class="chat-head-unread" aria-hidden="true" data-chat-head-unread>{{
          unreadOf(head) > 9 ? '9+' : unreadOf(head)
        }}</span>
        <button
          type="button"
          class="chat-head-close"
          :aria-label="`Đóng bong bóng hội thoại với ${head.partner.name}`"
          data-chat-head-close
          @click="dropHead(head)"
        >
          <AppIcon name="close" :size="12" />
        </button>
      </div>
    </nav>
    <section
      v-if="chat?.opened.value"
      id="marketplace-chat"
      ref="panel"
      class="chat-drawer"
      :class="{ 'is-left': headsSpot?.side === 'left' }"
      role="dialog"
      aria-modal="false"
      aria-labelledby="chat-title"
      @keydown="keyboard"
    >
      <header class="chat-topbar">
        <button
          v-if="chat.active.value"
          type="button"
          class="chat-icon-button chat-list-back"
          aria-label="Về danh sách hội thoại"
          @click="chat.back"
        >
          <AppIcon name="arrowLeft" :size="18" />
        </button>
        <span v-if="chat.active.value" class="chat-avatar" aria-hidden="true">{{
          initials(partnerName)
        }}</span>
        <div class="chat-topbar-text">
          <h2 id="chat-title" class="chat-title">
            {{ chat.active.value ? partnerName : 'Tin nhắn' }}
          </h2>
          <small>{{
            chat.active.value ? 'Hội thoại trực tiếp' : 'Trao đổi trực tiếp với người mua và người bán'
          }}</small>
        </div>
        <button
          type="button"
          class="chat-icon-button"
          aria-label="Thu nhỏ tin nhắn"
          title="Thu nhỏ"
          data-chat-minimize
          @click="chat.close"
        >
          <AppIcon name="minus" :size="18" />
        </button>
        <button
          ref="closeButton"
          type="button"
          class="chat-icon-button"
          aria-label="Đóng tin nhắn"
          title="Đóng"
          data-chat-close
          @click="closeWindow"
        >
          <AppIcon name="close" :size="18" />
        </button>
      </header>
      <div class="chat-workspace" :class="{ 'has-conversation': chat.active.value }">
        <aside class="chat-conversations" aria-label="Danh sách hội thoại">
          <p v-if="chat.listBusy.value && !chat.conversations.value.length" role="status">
            Đang tải hội thoại…
          </p>
          <div v-else-if="chat.listError.value" class="alert alert-danger" role="alert">
            {{ chat.listError.value }}
            <button class="btn btn-sm btn-outline-danger" @click="chat.refreshList()">
              Thử lại
            </button>
          </div>
          <EmptyState
            v-else-if="!chat.conversations.value.length"
            title="Chưa có hội thoại"
            description="Mở một sản phẩm và chọn Nhắn người bán để bắt đầu."
          />
          <button
            v-for="conversation in chat.conversations.value"
            :key="conversation.id"
            class="chat-conversation"
            :class="{ selected: conversation.id === chat.active.value?.id, unread: conversation.unread_count }"
            :aria-pressed="conversation.id === chat.active.value?.id"
            @click="chat.selectConversation(conversation)"
          >
            <span class="chat-avatar" aria-hidden="true">{{ initials(conversation.partner.name) }}</span>
            <span class="chat-conversation-text">
              <span class="chat-conversation-top"
                ><strong>{{ conversation.partner.name }}</strong
                ><small v-if="conversation.last_message_at">{{
                  time(conversation.last_message_at)
                }}</small></span
              >
              <span class="chat-context-name">{{
                conversation.product?.name ||
                (conversation.product_unavailable
                  ? 'Sản phẩm không còn công khai'
                  : 'Hội thoại trực tiếp')
              }}</span>
              <span class="chat-conversation-top"
                ><span class="chat-preview">{{
                  conversation.last_message?.body || 'Bắt đầu cuộc trò chuyện'
                }}</span
                ><span v-if="conversation.unread_count" class="badge text-bg-primary">{{
                  conversation.unread_count
                }}</span></span
              >
            </span>
          </button>
          <button
            v-if="chat.hasMore.value"
            class="btn btn-outline-secondary m-3"
            :disabled="chat.listBusy.value"
            @click="chat.refreshList(true)"
          >
            Thêm hội thoại
          </button>
        </aside>
        <div class="chat-current">
          <template v-if="chat.active.value">
            <header class="chat-context">
              <RouterLink
                v-if="chat.active.value.product"
                :to="`/products/${chat.active.value.product.slug}`"
                ><AppIcon name="tag" :size="14" />{{ chat.active.value.product.name }} ·
                <strong>{{ formatPrice(chat.active.value.product.price) }}</strong></RouterLink
              >
              <small v-else-if="chat.active.value.product_unavailable" class="text-muted"
                >Sản phẩm không còn công khai. Bạn vẫn có thể trao đổi tại đây.</small
              >
            </header>
            <div
              ref="history"
              class="chat-history"
              role="log"
              aria-label="Lịch sử tin nhắn"
              aria-live="polite"
              :aria-busy="chat.historyBusy.value"
            >
              <button
                v-if="chat.hasOlder.value"
                class="btn btn-sm btn-outline-secondary align-self-center"
                :disabled="chat.historyBusy.value"
                @click="chat.refreshMessages('older')"
              >
                Tin nhắn trước đó
              </button>
              <p v-if="chat.historyBusy.value && !chat.messages.value.length" role="status">
                Đang tải tin nhắn…
              </p>
              <p
                v-else-if="!chat.messages.value.length && !chat.error.value"
                class="text-muted text-center my-auto"
              >
                Gửi lời chào để bắt đầu cuộc trò chuyện.
              </p>
              <template v-for="{ message, mine, first, last, stamp } in thread" :key="message.id">
                <p v-if="stamp" class="chat-stamp" data-chat-stamp>{{ stamp }}</p>
                <div class="chat-row" :class="{ mine, 'is-first': first, 'is-last': last }">
                  <span v-if="!mine" class="chat-row-avatar" aria-hidden="true">{{
                    last ? initials(partnerName) : ''
                  }}</span>
                  <article class="chat-bubble" :class="{ mine }">
                    <p v-if="message.body">{{ message.body }}</p>
                    <div v-if="message.attachments?.length" class="chat-files">
                      <template v-for="file in message.attachments" :key="file.id">
                        <video
                          v-if="file.kind === 'VIDEO'"
                          :src="file.url"
                          controls
                          preload="metadata"
                          class="chat-file-video"
                        />
                        <a v-else :href="file.url" target="_blank" rel="noopener"
                          ><img :src="file.url" alt="Ảnh trong tin nhắn" loading="lazy" class="chat-file-image"
                        /></a>
                      </template>
                    </div>
                    <time v-if="last" :datetime="message.created_at">{{ clock(message.created_at) }}</time>
                  </article>
                </div>
              </template>
            </div>
            <div v-if="chat.error.value" class="alert alert-danger mx-3 mb-0" role="alert">
              {{ chat.error.value }}
              <button class="btn btn-sm btn-outline-danger" @click="chat.refreshMessages('poll')">
                Tải lại
              </button>
            </div>
            <form class="chat-compose" @submit.prevent="chat.send">
              <label for="chat-body" class="visually-hidden">Nội dung tin nhắn</label>
              <ul v-if="chat.files.value.length" class="chat-picked" aria-label="Tệp sẽ gửi">
                <li v-for="(file, index) in chat.files.value" :key="index">
                  {{ file.name }}
                  <button
                    type="button"
                    class="btn btn-link btn-sm p-0"
                    :aria-label="`Bỏ ${file.name}`"
                    @click="chat.files.value = chat.files.value.filter((_, i) => i !== index)"
                  >
                    ×
                  </button>
                </li>
              </ul>
              <p v-if="fileError" class="text-danger small mb-0" role="alert">{{ fileError }}</p>
              <div class="chat-compose-row">
                <label class="chat-icon-button chat-attach" title="Gửi ảnh hoặc video">
                  <AppIcon name="image" :size="18" /><span class="visually-hidden">Đính kèm ảnh hoặc video</span>
                  <input
                    type="file"
                    class="visually-hidden"
                    accept="image/jpeg,image/png,image/webp,video/mp4,video/webm"
                    multiple
                    data-chat-files
                    :disabled="chat.sending.value || chat.historyBusy.value"
                    @change="pickFiles"
                  />
                </label>
                <textarea
                  id="chat-body"
                  v-model="chat.draft.value"
                  class="form-control"
                  rows="1"
                  maxlength="1000"
                  placeholder="Viết tin nhắn…"
                  :disabled="chat.sending.value || chat.historyBusy.value"
                  :aria-describedby="'chat-body-help'"
                />
                <button
                  class="btn btn-primary chat-send"
                  type="submit"
                  :disabled="
                    chat.sending.value ||
                    chat.historyBusy.value ||
                    (!chat.draft.value.trim() && !chat.files.value.length) ||
                    bodyLength > 1000
                  "
                >
                  {{ chat.sending.value ? 'Đang gửi…' : 'Gửi' }}
                </button>
              </div>
              <small id="chat-body-help" class="text-muted">{{ bodyLength }}/1000 · Tối đa 5 ảnh hoặc 1 video</small>
            </form>
          </template>
        </div>
      </div>
    </section>
  </Teleport>
</template>
<style scoped>
/* The window: bottom right, above the row of bubbles and beside Passi, whose own chat opens above it. */
.chat-drawer {
  position: fixed;
  right: calc(1rem + 64px + 1rem);
  bottom: calc(1rem + 64px + 0.75rem);
  z-index: 1060;
  display: flex;
  flex-direction: column;
  width: min(23rem, calc(100vw - 2rem));
  height: min(36rem, calc(100dvh - 6.75rem));
  overflow: hidden;
  border: 1px solid var(--border);
  border-radius: var(--radius-lg);
  background: var(--surface);
  color: var(--text);
  box-shadow: var(--shadow-dialog);
  animation: chat-pop 0.2s ease-out;
}
@keyframes chat-pop {
  from {
    opacity: 0;
    transform: translateY(10px) scale(0.97);
  }
}
.chat-topbar {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  padding: 0.6rem 0.5rem 0.6rem 0.9rem;
  border-bottom: 1px solid var(--border);
}
.chat-topbar-text {
  flex: 1;
  min-width: 0;
}
.chat-title {
  margin: 0;
  overflow: hidden;
  font-size: 1rem;
  font-weight: 800;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.chat-topbar small {
  display: block;
  overflow: hidden;
  color: var(--muted);
  font-size: 0.75rem;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.chat-icon-button {
  display: inline-grid;
  flex: none;
  place-items: center;
  width: 36px;
  height: 36px;
  margin: 0;
  padding: 0;
  border: 0;
  border-radius: 50%;
  background: transparent;
  color: var(--muted);
  cursor: pointer;
}
.chat-icon-button:hover {
  background: var(--surface-2);
  color: var(--primary);
}
.chat-icon-button:focus-visible,
.chat-head button:focus-visible {
  outline: var(--focus-ring);
  outline-offset: 2px;
}
.chat-avatar,
.chat-row-avatar {
  display: grid;
  flex: none;
  place-items: center;
  border-radius: 50%;
  background: var(--primary-soft);
  color: var(--primary-ink);
  font-weight: 800;
}
.chat-avatar {
  width: 36px;
  height: 36px;
  font-size: 0.8rem;
}
.chat-row-avatar {
  width: 26px;
  height: 26px;
  font-size: 0.62rem;
}
.chat-row-avatar:empty {
  background: transparent;
}
/* One column: the list, or the conversation with a way back. */
.chat-workspace {
  display: flex;
  flex: 1;
  min-height: 0;
}
.chat-conversations {
  width: 100%;
  min-width: 0;
  overflow-y: auto;
}
.chat-workspace.has-conversation .chat-conversations {
  display: none;
}
.chat-conversations > [role='status'],
.chat-conversations > .alert {
  margin: 1rem;
}
.chat-conversation {
  display: flex;
  align-items: center;
  gap: 0.7rem;
  width: 100%;
  padding: 0.7rem 0.9rem;
  border: 0;
  border-bottom: 1px solid var(--border);
  background: transparent;
  color: inherit;
  text-align: left;
  transition: background-color var(--transition-fast);
}
.chat-conversation .chat-avatar {
  width: 44px;
  height: 44px;
  font-size: 0.9rem;
}
.chat-conversation:hover {
  background: var(--surface-2);
}
.chat-conversation.selected {
  background: var(--primary-soft);
}
.chat-conversation-text {
  display: grid;
  flex: 1;
  gap: 0.1rem;
  min-width: 0;
}
.chat-conversation-top {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.5rem;
  min-width: 0;
}
.chat-conversation-top strong {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.chat-conversation-top small {
  flex: none;
  color: var(--muted);
  font-size: 0.72rem;
}
.chat-context-name,
.chat-preview {
  display: block;
  min-width: 0;
  overflow: hidden;
  color: var(--muted);
  font-size: 0.82rem;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.chat-conversation.unread .chat-preview {
  color: var(--text);
  font-weight: 700;
}
.chat-current {
  display: none;
  flex-direction: column;
  width: 100%;
  min-width: 0;
  min-height: 0;
}
.chat-workspace.has-conversation .chat-current {
  display: flex;
}
/* The listing the conversation is about, pinned under the title. */
.chat-context {
  padding: 0.45rem 0.9rem;
  border-bottom: 1px solid var(--border);
  font-size: 0.8rem;
}
.chat-context:empty {
  display: none;
}
.chat-context a {
  display: flex;
  align-items: center;
  gap: 0.35rem;
  overflow: hidden;
  color: var(--text);
  text-decoration: none;
  white-space: nowrap;
}
.chat-context a strong {
  color: var(--price);
}
.chat-context a:hover {
  color: var(--primary);
}
.chat-context small {
  display: block;
  overflow-wrap: anywhere;
}
.chat-history {
  display: flex;
  flex: 1;
  flex-direction: column;
  gap: 3px;
  min-height: 0;
  padding: 0.5rem 0.75rem 1rem;
  overflow-y: auto;
  overscroll-behavior: contain;
  background: var(--surface-2);
}
.chat-stamp {
  align-self: center;
  margin: 0.75rem 0 0;
  padding: 0.15rem 0.7rem;
  border-radius: var(--radius-pill);
  background: color-mix(in srgb, var(--text) 9%, transparent);
  color: var(--text);
  font-size: 0.7rem;
  font-weight: 600;
}
.chat-row {
  display: flex;
  align-items: flex-end;
  gap: 0.4rem;
  max-width: 85%;
}
.chat-row.is-first {
  margin-top: 0.6rem;
}
.chat-row.mine {
  align-self: flex-end;
}
.chat-bubble {
  min-width: 0;
  padding: 0.5rem 0.75rem;
  border: 1px solid var(--border);
  border-radius: 14px;
  background: var(--surface);
  color: var(--text);
  box-shadow: 0 1px 2px rgb(var(--shadow-rgb) / 10%);
}
.chat-bubble.mine {
  border-color: color-mix(in srgb, var(--primary) 18%, transparent);
  background: var(--primary-soft);
  color: var(--primary-ink);
}
/* Inside a run the corners on the speaker's side tighten. */
.chat-row:not(.mine):not(.is-first) .chat-bubble {
  border-top-left-radius: 4px;
}
.chat-row:not(.mine):not(.is-last) .chat-bubble {
  border-bottom-left-radius: 4px;
}
.chat-row.mine:not(.is-first) .chat-bubble {
  border-top-right-radius: 4px;
}
.chat-row.mine:not(.is-last) .chat-bubble {
  border-bottom-right-radius: 4px;
}
.chat-bubble p {
  margin: 0;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}
.chat-bubble time {
  display: block;
  margin-top: 0.25rem;
  font-size: 0.7rem;
  opacity: 0.75;
}
.chat-files {
  display: flex;
  flex-wrap: wrap;
  gap: 0.35rem;
  margin: 0.25rem 0;
}
.chat-file-image {
  width: 96px;
  height: 96px;
  object-fit: cover;
  border-radius: var(--radius-sm);
}
.chat-file-video {
  width: 220px;
  max-width: 100%;
  border-radius: var(--radius-sm);
}
.chat-compose {
  display: grid;
  gap: 0.35rem;
  padding: 0.6rem;
  border-top: 1px solid var(--border);
}
.chat-compose-row {
  display: flex;
  align-items: flex-end;
  gap: 0.4rem;
}
.chat-compose textarea {
  min-height: 40px;
  max-height: 7rem;
  resize: none;
  border-radius: 20px;
  field-sizing: content;
}
.chat-send {
  flex: none;
  min-height: 40px;
  border-radius: var(--radius-pill);
}
.chat-compose > small {
  padding-left: 2.75rem;
  font-size: 0.7rem;
}
.chat-attach {
  width: 40px;
  height: 40px;
}
.chat-picked {
  display: flex;
  flex-wrap: wrap;
  gap: 0.35rem;
  margin: 0;
  padding: 0;
  list-style: none;
  font-size: 0.8rem;
}
.chat-picked li {
  max-width: 100%;
  padding: 0 0.4rem;
  border-radius: var(--radius-pill);
  background: var(--surface-2);
  overflow-wrap: anywhere;
}
/* The bubbles, in a row to the left of Passi at its height: Passi's hello and chat open above it, clear of them. */
.chat-heads {
  position: fixed;
  right: calc(1rem + 64px + 0.85rem);
  bottom: calc(1rem + 6px);
  z-index: 1039;
  display: flex;
  flex-direction: row-reverse;
  gap: 0.7rem;
}
/* Dragged, then docked on a side: one above the other. */
.chat-heads.is-docked {
  right: auto;
  bottom: auto;
  flex-direction: column;
  gap: 12px;
}
.chat-heads.is-dragging,
.chat-heads.is-dragging * {
  cursor: grabbing !important;
  user-select: none;
}
.chat-heads.is-snapping {
  transition:
    left 0.32s cubic-bezier(0.3, 1.35, 0.5, 1),
    top 0.32s ease;
}
.chat-heads.is-dragging .chat-head-face {
  transform: scale(1.08);
}
.chat-heads.is-dragging .chat-head-close {
  opacity: 0;
}
.chat-head {
  position: relative;
  width: 52px;
  height: 52px;
  animation: chat-pop 0.2s ease-out;
}
.chat-head-face {
  cursor: grab;
  touch-action: none;
  display: grid;
  place-items: center;
  width: 100%;
  height: 100%;
  padding: 0;
  border: 3px solid var(--surface);
  border-radius: 50%;
  background: var(--primary);
  color: var(--on-primary);
  font-size: 1rem;
  font-weight: 800;
  box-shadow: 0 6px 16px rgb(var(--shadow-rgb) / 26%);
  transition: transform 0.15s ease;
}
.chat-head-face:hover {
  transform: scale(1.06);
}
.chat-head.is-open .chat-head-face {
  outline: 3px solid var(--primary-soft);
}
.chat-head-unread {
  position: absolute;
  top: -4px;
  right: -4px;
  min-width: 20px;
  height: 20px;
  padding: 0 5px;
  border: 2px solid var(--surface);
  border-radius: var(--radius-pill);
  background: var(--danger);
  color: var(--on-danger);
  font-size: 0.68rem;
  font-weight: 800;
  line-height: 16px;
  text-align: center;
  pointer-events: none;
}
/* × shows on hover or focus; a touch screen always shows it. */
.chat-head-close {
  position: absolute;
  top: -6px;
  left: -6px;
  display: grid;
  place-items: center;
  width: 22px;
  height: 22px;
  padding: 0;
  border: 2px solid var(--surface);
  border-radius: 50%;
  background: var(--inverse);
  color: var(--on-inverse);
  opacity: 0;
  transition: opacity 0.15s ease;
}
.chat-head:hover .chat-head-close,
.chat-head:focus-within .chat-head-close {
  opacity: 1;
}
@media (hover: none) {
  .chat-head-close {
    opacity: 1;
  }
}
/* Bubbles docked on the left: the window opens beside them. */
.chat-drawer.is-left {
  right: auto;
  left: calc(8px + 52px + 1rem);
}
@media (max-width: 767px) {
  .chat-drawer,
  .chat-drawer.is-left {
    inset: 0;
    width: 100%;
    height: 100dvh;
    border: 0;
    border-radius: 0;
  }
  .chat-heads:not(.is-docked) {
    bottom: calc(5.5rem + env(safe-area-inset-bottom) + 6px);
  }
  .chat-heads.is-covered {
    display: none;
  }
}
@media (prefers-reduced-motion: reduce) {
  .chat-drawer,
  .chat-head {
    animation: none;
  }
  .chat-heads.is-snapping {
    transition: none;
  }
  .chat-head-face,
  .chat-head-close {
    transition: none;
  }
}
</style>
