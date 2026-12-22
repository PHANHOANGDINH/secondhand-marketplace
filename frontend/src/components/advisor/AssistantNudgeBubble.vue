<!-- Bong bóng gợi ý chủ động của Passi. -->
<script setup>
import AppIcon from '../ui/AppIcon.vue'

// One short message and up to three quick replies. A reply opens a page, sets "Nhắc tôi" or opens the chat with
// the question filled in; "Để sau" and × put this kind of suggestion to rest for a day. A notice of Passi's own
// (no id) only has ×. "hold" tells when the pointer or the keyboard is on it (an unanswered one closes by itself).
defineProps({ nudge: { type: Object, required: true } })
const emit = defineEmits(['reply', 'dismiss', 'hold'])
</script>
<template>
  <div
    class="assistant-nudge"
    role="status"
    aria-live="polite"
    :data-assistant-nudge="nudge.type"
    @pointerenter="emit('hold', true)"
    @pointerleave="emit('hold', false)"
    @focusin="emit('hold', true)"
    @focusout="emit('hold', false)"
  >
    <p class="assistant-nudge-text">{{ nudge.message }}</p>
    <div class="assistant-nudge-actions">
      <button
        v-for="answer in nudge.replies.slice(0, 3)"
        :key="answer.label"
        type="button"
        class="btn btn-sm btn-primary assistant-nudge-reply"
        data-assistant-nudge-reply
        @click="emit('reply', answer)"
      >
        {{ answer.label }}
      </button>
      <button
        v-if="nudge.id"
        type="button"
        class="btn btn-sm btn-link assistant-nudge-later"
        data-assistant-nudge-later
        @click="emit('dismiss')"
      >
        Để sau
      </button>
    </div>
    <button
      type="button"
      class="assistant-nudge-close"
      aria-label="Đóng gợi ý của Passi"
      data-assistant-nudge-close
      @click="emit('dismiss')"
    >
      <AppIcon name="close" :size="14" />
    </button>
  </div>
</template>
<style scoped>
.assistant-nudge {
  position: relative;
  padding: 0.6rem 1.9rem 0.6rem 0.8rem;
}
.assistant-nudge-text {
  margin: 0 0 0.5rem;
  font-size: 0.9rem;
}
.assistant-nudge-actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.35rem;
}
.assistant-nudge-reply {
  min-height: 2.25rem;
  border-radius: var(--radius-pill);
  font-size: 0.8rem;
}
.assistant-nudge-later {
  min-height: 2.25rem;
  padding-inline: 0.4rem;
  font-size: 0.8rem;
}
.assistant-nudge-close {
  position: absolute;
  top: 0.35rem;
  right: 0.35rem;
  display: inline-flex;
  padding: 0.25rem;
  border: 0;
  border-radius: 50%;
  background: none;
  color: var(--bs-secondary-color);
}
.assistant-nudge-close:focus-visible,
.assistant-nudge-reply:focus-visible,
.assistant-nudge-later:focus-visible {
  outline: var(--focus-ring);
  outline-offset: 2px;
}
</style>
