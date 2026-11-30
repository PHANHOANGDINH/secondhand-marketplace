<script setup>
import { nextTick, ref } from 'vue'
import AppIcon from '../ui/AppIcon.vue'
import { askAdvisor } from '../../api/advisor.api'
import { domainError } from '../../api/domain.api'
import { formatPrice } from '../../composables/productPresentation'

// "Tư vấn giá": a chatbot that answers from items already sold on the marketplace (Gemini, RAG on the server).
// The conversation lives only in this page; answers are plain text, never HTML.
defineProps({ aboveTabbar: Boolean })
const open = ref(false)
const draft = ref('')
const turns = ref([])
const busy = ref(false)
const error = ref('')
const list = ref(null)
const input = ref(null)
const suggestions = [
  'Máy ảnh film cũ thường bán giá bao nhiêu?',
  'iPhone cũ trên sàn bán khoảng bao nhiêu?',
  'Đồ gia dụng nào đã bán được trên sàn?',
]

async function scrollDown() {
  await nextTick()
  if (list.value) list.value.scrollTop = list.value.scrollHeight
}
async function toggle() {
  open.value = !open.value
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
  if (status === 422) return 'Câu hỏi cần từ 2 đến 500 ký tự.'
  return domainError(err)
}
async function send(text = draft.value) {
  const message = text.trim()
  if (message.length < 2 || busy.value) return
  // Earlier turns give the context of follow-up questions ("còn loại rẻ hơn không?").
  const history = turns.value.slice(-6).map(({ role, text: said }) => ({ role, text: said }))
  turns.value.push({ role: 'user', text: message })
  draft.value = ''
  error.value = ''
  busy.value = true
  scrollDown()
  try {
    const reply = await askAdvisor(message, history)
    turns.value.push({
      role: 'model',
      text: reply.answer,
      sources: reply.sources,
      documents: reply.documents,
    })
  } catch (err) {
    error.value = failure(err)
    // The question can be sent again as it was.
    turns.value.pop()
    draft.value = message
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
      aria-label="Tư vấn giá đồ cũ"
      data-advisor-panel
      @keydown.esc="open = false"
    >
      <header class="advisor-head">
        <div>
          <strong>Tư vấn giá đồ cũ</strong>
          <small class="d-block text-secondary"
            >Dựa trên các đơn đã bán thành công trên sàn. Giá chỉ để tham khảo.</small
          >
        </div>
        <button type="button" class="btn btn-sm btn-link" aria-label="Đóng" @click="open = false">
          <AppIcon name="close" :size="18" />
        </button>
      </header>
      <div ref="list" class="advisor-list" aria-live="polite">
        <div v-if="!turns.length" class="advisor-empty">
          <p class="small text-secondary mb-2">
            Hỏi mình về giá đồ cũ, ví dụ món bạn định mua hay định bán thường có giá bao nhiêu.
          </p>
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
        <article
          v-for="(turn, index) in turns"
          :key="index"
          class="advisor-turn"
          :class="turn.role === 'user' ? 'is-user' : 'is-bot'"
          :data-advisor-turn="turn.role"
        >
          <p class="advisor-text">{{ turn.text }}</p>
          <ol v-if="turn.sources?.length" class="advisor-sources" data-advisor-sources>
            <li v-for="source in turn.sources" :key="source.number" :value="source.number">
              <RouterLink v-if="source.product_route" :to="source.product_route">{{
                source.product_name
              }}</RouterLink>
              <span v-else>{{ source.product_name }}</span>
              · {{ formatPrice(source.price)
              }}<template v-if="source.sold_month"> · bán {{ source.sold_month }}</template>
            </li>
          </ol>
        </article>
        <p v-if="busy" class="advisor-typing small text-secondary" data-advisor-busy>
          Đang tìm trong các đơn đã bán…
        </p>
      </div>
      <p v-if="error" class="alert alert-danger py-2 small m-2" role="alert" data-advisor-error>
        {{ error }}
      </p>
      <form class="advisor-form" @submit.prevent="send()">
        <label class="visually-hidden" for="advisor-input">Câu hỏi</label>
        <textarea
          id="advisor-input"
          ref="input"
          v-model="draft"
          class="form-control"
          rows="2"
          maxlength="500"
          placeholder="Nhập câu hỏi, Enter để gửi"
          :disabled="busy"
          @keydown="keydown"
        />
        <button
          type="submit"
          class="btn btn-primary"
          :disabled="busy || draft.trim().length < 2"
          aria-label="Gửi câu hỏi"
          data-advisor-send
        >
          <AppIcon name="send" :size="18" />
        </button>
      </form>
    </section>
    <button
      type="button"
      class="btn btn-primary advisor-launcher"
      :aria-expanded="open"
      aria-controls="advisor-panel"
      data-advisor-toggle
      @click="toggle"
    >
      <AppIcon :name="open ? 'close' : 'message'" :size="20" />
      <span>Tư vấn giá</span>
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
  display: inline-flex;
  align-items: center;
  gap: 0.4rem;
  border-radius: 999px;
  box-shadow: 0 6px 18px rgb(0 0 0 / 18%);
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
  align-items: flex-start;
  justify-content: space-between;
  gap: 0.5rem;
  padding: 0.75rem 0.75rem 0.5rem;
  border-bottom: 1px solid var(--border);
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
  max-width: 88%;
  padding: 0.5rem 0.7rem;
  border-radius: 0.75rem;
}
.advisor-turn.is-user {
  justify-self: end;
  background: var(--bs-primary);
  color: #fff;
}
.advisor-turn.is-bot {
  justify-self: start;
  background: var(--bs-tertiary-bg, #f2f4f3);
}
.advisor-text {
  margin: 0;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}
.advisor-sources {
  margin: 0.4rem 0 0;
  padding-left: 1.4rem;
  font-size: 0.8rem;
}
.advisor-typing {
  margin: 0;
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
@media (max-width: 767px) {
  .advisor.above-tabbar {
    bottom: calc(5.5rem + env(safe-area-inset-bottom));
  }
  .advisor-launcher span {
    display: none;
  }
}
</style>
