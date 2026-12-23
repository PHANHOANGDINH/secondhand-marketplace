<!-- Danh sách tin và ô hỏi Passi, dùng trong khung chat nổi và trang Hỏi Passi. -->
<script setup>
import { nextTick, ref, watch } from 'vue'
import AppIcon from '../ui/AppIcon.vue'
import AdvisorMascot from './AdvisorMascot.vue'
import { formatPrice } from '../../composables/productPresentation'
import { suggestions, usePassi } from '../../composables/usePassi'

// The thread with Passi and the question box. The conversation itself is shared (usePassi): the floating chat
// and the Passi page show the same one.
defineProps({ inputId: { type: String, default: 'advisor-input' } })
const passi = usePassi()
const { draft, turns, busy, error, photo, canSend, thread, send, askAbout, dropPhoto, attach } =
  passi
const list = ref(null)
const input = ref(null)
const fileInput = ref(null)

const KINDS = { SOLD: 'Đã bán', LISTING: 'Đang bán', AUCTION: 'Đấu giá' }
const when = (value) =>
  new Date(value).toLocaleString('vi-VN', { timeStyle: 'short', dateStyle: 'short' })
// A paid listing (Tin ưu tiên, Tin nổi bật, Gian hàng Mall) says so, found or introduced as well.
const kindLabel = (source) =>
  source.sponsored ? 'Tin ưu tiên' : source.promoted ? 'Gợi ý đấu giá' : KINDS[source.kind] || ''
// The line under the name: what was paid, what it costs now, or where the auction stands.
function detail(source) {
  const condition = source.condition ? ` · tình trạng ${source.condition}` : ''
  return describe(source) + condition
}
function describe(source) {
  const price = formatPrice(source.price)
  if (source.kind === 'SOLD')
    return `đã bán ${price}${source.sold_month ? ` · tháng ${source.sold_month}` : ''}`
  if (source.kind === 'AUCTION')
    return source.running
      ? `đang đấu giá, giá hiện tại ${price}, kết thúc ${when(source.ends_at)}`
      : `bắt đầu ${when(source.starts_at)}, giá khởi điểm ${price}`
  return `giá ${price}`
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
function keydown(event) {
  if (event.key === 'Enter' && !event.shiftKey) {
    event.preventDefault()
    send()
  }
}
// A new turn or Passi starting to think: the latest line comes into view.
async function scrollDown() {
  await nextTick()
  if (list.value) list.value.scrollTop = list.value.scrollHeight
}
watch([() => turns.value.length, busy], scrollDown)
defineExpose({ focus: () => input.value?.focus(), scrollDown })
</script>
<template>
  <div class="advisor-conversation">
    <div ref="list" class="advisor-list" aria-live="polite">
      <div v-if="!turns.length" class="advisor-empty">
        <div class="advisor-hello" data-advisor-hello>
          <AdvisorMascot :size="64" mood="wave" />
          <p class="advisor-turn is-bot mb-0">
            Xin chào, mình là <strong>Passi</strong>, trợ lý tư vấn của Passdi! Bạn nhập tên món đồ
            hoặc gửi ảnh, mình sẽ dự đoán giá từ các món đã bán, tin đang bán và phiên đấu giá của
            sàn.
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
            <p v-if="turn.note" class="advisor-note" data-advisor-note>
              <AppIcon name="flag" :size="14" /><span>{{ turn.note }}</span>
            </p>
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
                <!-- the photo leads to the same page as the name beside it -->
                <RouterLink
                  v-if="source.route"
                  :to="source.route"
                  class="advisor-source-photo"
                  tabindex="-1"
                  aria-hidden="true"
                  ><img
                    v-if="source.image"
                    :src="source.image"
                    alt=""
                    loading="lazy"
                    data-source-image /><AppIcon v-else name="image" :size="18"
                /></RouterLink>
                <span v-else class="advisor-source-photo" aria-hidden="true"
                  ><img
                    v-if="source.image"
                    :src="source.image"
                    alt=""
                    loading="lazy"
                    data-source-image /><AppIcon v-else name="image" :size="18"
                /></span>
                <span class="advisor-source-body">
                  <span class="advisor-kind" :class="{ 'is-promoted': source.promoted || source.sponsored }">{{
                    kindLabel(source)
                  }}</span>
                  <RouterLink v-if="source.route" :to="source.route">{{
                    source.product_name
                  }}</RouterLink>
                  <span v-else>{{ source.product_name }}</span>
                  <small class="d-block text-secondary">{{ detail(source) }}</small>
                </span>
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
      <label class="visually-hidden" :for="inputId">Câu hỏi</label>
      <textarea
        :id="inputId"
        ref="input"
        v-model="draft"
        class="form-control"
        rows="2"
        maxlength="500"
        placeholder="Hỏi giá món đồ…"
        title="Enter để gửi, Shift + Enter để xuống dòng"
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
  </div>
</template>
<style scoped>
.advisor-conversation {
  display: flex;
  flex: 1;
  flex-direction: column;
  min-height: 0;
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
/* Under an answer from general knowledge: the question is outside Passi's data. */
.advisor-note {
  display: flex;
  gap: 0.4rem;
  align-items: flex-start;
  margin: 0.45rem 0 0;
  padding: 0.4rem 0.55rem;
  border-left: 3px solid var(--primary);
  border-radius: 6px;
  background: var(--surface-2);
  color: var(--muted);
  font-size: 0.78rem;
  line-height: 1.4;
}
.advisor-note svg {
  flex: none;
  margin-top: 0.1rem;
  color: var(--primary);
}
.advisor-sources {
  margin: 0.4rem 0 0;
  padding: 0;
  list-style: none;
  font-size: 0.8rem;
}
.advisor-sources li {
  display: flex;
  gap: 0.55rem;
  align-items: flex-start;
  padding-top: 0.4rem;
  border-top: 1px solid var(--border, #dfe5e2);
}
.advisor-sources li + li {
  margin-top: 0.4rem;
}
/* Each item the answer introduces, with its photo. */
.advisor-source-photo {
  display: grid;
  flex: none;
  place-items: center;
  width: 52px;
  height: 52px;
  overflow: hidden;
  border: 1px solid var(--border);
  border-radius: 10px;
  background: var(--surface-2);
  color: var(--muted);
}
.advisor-source-photo img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}
.advisor-source-body {
  min-width: 0;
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
/* The hint stays on one line however narrow the box. */
.advisor-form textarea::placeholder {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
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
</style>
