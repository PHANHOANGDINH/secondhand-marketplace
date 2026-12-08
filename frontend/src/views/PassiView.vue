<!-- Trang Hỏi Passi: chatbot tư vấn giá trên một trang riêng. -->
<script setup>
import { onMounted, onUnmounted, ref } from 'vue'
import AppIcon from '../components/ui/AppIcon.vue'
import AdvisorMascot from '../components/advisor/AdvisorMascot.vue'
import AdvisorConversation from '../components/advisor/AdvisorConversation.vue'
import { PASSI_HIDDEN, usePassi } from '../composables/usePassi'

// The same conversation as the floating robot (which steps aside on this page), with room to read the answers
// and what Passi can do beside it.
const passi = usePassi()
const { busy, turns } = passi
const conversation = ref(null)
const abilities = [
  ['tag', 'Đoán giá món đồ', 'Từ giá các món đã bán và tin đang bán trên sàn.'],
  ['image', 'Nhận ra món đồ qua ảnh', 'Gửi hoặc dán ảnh, có thể không cần gõ chữ.'],
  ['gavel', 'Giới thiệu phiên đấu giá', 'Những phiên đang chạy hoặc sắp mở có món bạn tìm.'],
]
// The robot sent away with its × stays away for the visit; from here it can be brought back.
const robotHidden = ref(sessionStorage.getItem(PASSI_HIDDEN) === '1')
function bringRobotBack() {
  sessionStorage.removeItem(PASSI_HIDDEN)
  robotHidden.value = false
}
function startOver() {
  passi.reset()
  conversation.value?.focus()
}
let stopViewing = null
onMounted(() => {
  stopViewing = passi.view()
  conversation.value?.scrollDown()
  conversation.value?.focus()
})
onUnmounted(() => stopViewing?.())
</script>
<template>
  <div class="passi-page">
    <aside class="passi-intro" aria-labelledby="passi-title">
      <div class="passi-intro-head">
        <AdvisorMascot class="passi-intro-mascot" :size="88" :mood="busy ? 'thinking' : 'wave'" />
        <div>
          <h1 id="passi-title" class="passi-title">Hỏi Passi</h1>
          <p class="passi-lead">Trợ lý tư vấn giá đồ cũ của Passdi.</p>
        </div>
        <button
          type="button"
          class="passi-new passi-new-compact"
          :disabled="busy || !turns.length"
          aria-label="Cuộc trò chuyện mới"
          title="Cuộc trò chuyện mới"
          @click="startOver"
        >
          <AppIcon name="refresh" :size="18" />
        </button>
      </div>
      <ul class="passi-abilities">
        <li v-for="[icon, title, text] in abilities" :key="title">
          <span class="passi-ability-icon"><AppIcon :name="icon" :size="18" /></span>
          <span
            ><strong>{{ title }}</strong
            ><small>{{ text }}</small></span
          >
        </li>
      </ul>
      <button
        type="button"
        class="passi-new"
        :disabled="busy || !turns.length"
        data-passi-new
        @click="startOver"
      >
        <AppIcon name="refresh" :size="18" />Cuộc trò chuyện mới
      </button>
      <p class="passi-note">
        Giá Passi đưa ra dựa trên dữ liệu của sàn, chỉ để tham khảo. Cuộc trò chuyện không được lưu
        lại khi bạn tải lại trang.
      </p>
      <p v-if="robotHidden" class="passi-note" data-passi-robot>
        Passi nổi đang ẩn.
        <button type="button" class="passi-link" @click="bringRobotBack">
          Hiện lại ở góc màn hình
        </button>
      </p>
    </aside>
    <section class="passi-chat" aria-label="Trò chuyện với Passi">
      <header class="passi-chat-head">
        <AdvisorMascot :size="40" :mood="busy ? 'thinking' : 'idle'" />
        <div>
          <strong>Passi</strong>
          <small>{{
            busy ? 'Đang tìm trong dữ liệu của sàn…' : 'Hỏi bằng chữ hoặc gửi ảnh món đồ'
          }}</small>
        </div>
      </header>
      <AdvisorConversation ref="conversation" input-id="passi-page-input" />
    </section>
  </div>
</template>
<style scoped>
.passi-page {
  display: grid;
  grid-template-columns: minmax(15rem, 19rem) minmax(0, 1fr);
  gap: 1.5rem;
  align-items: start;
}
.passi-intro {
  position: sticky;
  top: calc(72px + 1.5rem);
  display: grid;
  gap: 1.1rem;
  padding: 1.5rem;
  border: 1px solid var(--border);
  border-radius: var(--radius-lg);
  background: var(--surface);
}
.passi-intro-head {
  display: grid;
  gap: 0.75rem;
}
.passi-title {
  margin: 0;
  font-size: 1.9rem;
  font-weight: 800;
  line-height: 1.1;
}
.passi-lead {
  margin: 0.3rem 0 0;
  color: var(--muted);
}
.passi-abilities {
  display: grid;
  gap: 0.85rem;
  margin: 0;
  padding: 0;
  list-style: none;
}
.passi-abilities li {
  display: flex;
  gap: 0.7rem;
  align-items: flex-start;
}
.passi-ability-icon {
  display: grid;
  flex: none;
  place-items: center;
  width: 36px;
  height: 36px;
  border-radius: 50%;
  background: var(--primary-soft);
  color: var(--primary-ink);
}
.passi-abilities strong {
  display: block;
  font-size: 0.92rem;
}
.passi-abilities small {
  display: block;
  color: var(--muted);
  font-size: 0.8rem;
  line-height: 1.4;
}
.passi-new {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 0.45rem;
  min-height: 44px;
  padding: 0 1rem;
  border: 1px solid var(--border);
  border-radius: var(--radius-pill);
  background: var(--surface);
  color: var(--text);
  font-weight: 700;
  transition: border-color var(--transition-fast);
}
.passi-new:hover:not(:disabled) {
  border-color: var(--primary);
  color: var(--primary);
}
.passi-new:disabled {
  opacity: 0.55;
}
.passi-new:focus-visible,
.passi-link:focus-visible {
  outline: var(--focus-ring);
  outline-offset: 2px;
}
.passi-new-compact {
  display: none;
}
.passi-note {
  margin: 0;
  color: var(--muted);
  font-size: 0.78rem;
  line-height: 1.45;
}
.passi-link {
  padding: 0;
  border: 0;
  background: none;
  color: var(--primary);
  font-weight: 700;
  text-decoration: underline;
}
.passi-chat {
  display: flex;
  flex-direction: column;
  height: min(52rem, calc(100dvh - 72px - 3rem));
  min-height: 28rem;
  overflow: hidden;
  border: 1px solid var(--border);
  border-radius: var(--radius-lg);
  background: var(--surface);
  box-shadow: 0 8px 24px rgb(var(--shadow-rgb) / 8%);
}
.passi-chat-head {
  display: flex;
  align-items: center;
  gap: 0.65rem;
  padding: 0.7rem 1rem;
  border-bottom: 1px solid var(--border);
}
.passi-chat-head strong,
.passi-chat-head small {
  display: block;
}
.passi-chat-head small {
  color: var(--muted);
  font-size: 0.78rem;
}
/* Phones and tablets: a short title row over the chat, which takes the rest of the screen. */
@media (max-width: 991px) {
  .passi-page {
    grid-template-columns: minmax(0, 1fr);
    gap: 0.75rem;
  }
  .passi-intro {
    position: static;
    padding: 0;
    border: 0;
    background: none;
  }
  .passi-intro-head {
    grid-template-columns: auto minmax(0, 1fr) auto;
    align-items: center;
  }
  .passi-intro-mascot {
    width: 52px;
    height: 52px;
  }
  .passi-title {
    font-size: 1.35rem;
  }
  .passi-lead {
    font-size: 0.85rem;
  }
  .passi-abilities,
  .passi-intro > .passi-new,
  .passi-note:not([data-passi-robot]) {
    display: none;
  }
  .passi-new-compact {
    display: inline-grid;
    width: 44px;
    padding: 0;
  }
  .passi-chat-head {
    display: none;
  }
  .passi-chat {
    height: calc(100dvh - 15.5rem);
    min-height: 24rem;
    box-shadow: none;
  }
}
@media (max-width: 767px) {
  .passi-chat {
    height: calc(100dvh - 17rem - env(safe-area-inset-bottom));
  }
}
</style>
