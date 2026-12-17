<!-- Công tắc gợi ý chủ động của Passi. -->
<script setup>
import { ref } from 'vue'
import { updateProfile } from '../api/profile.api'
import { domainError } from '../api/domain.api'
import { useAuthStore } from '../stores/auth'

// Off: Passi no longer pops up suggestions by the chat button (the chat itself and normal notifications stay).
const auth = useAuthStore()
const busy = ref(false),
  error = ref('')
async function change(event) {
  const on = event.target.checked
  busy.value = true
  error.value = ''
  try {
    auth.user = await updateProfile({ proactive_suggestions: on })
  } catch (failure) {
    event.target.checked = !on
    error.value = domainError(failure)
  } finally {
    busy.value = false
  }
}
</script>
<template>
  <section class="workspace-panel" aria-labelledby="proactive-title" data-proactive-setting>
    <h2 id="proactive-title" class="h5">Trợ lý Passi</h2>
    <div class="form-check form-switch">
      <input
        id="proactive-suggestions"
        class="form-check-input"
        type="checkbox"
        role="switch"
        :checked="auth.user?.proactive_suggestions !== false"
        :disabled="busy"
        @change="change"
      />
      <label class="form-check-label" for="proactive-suggestions">Passi chủ động</label>
    </div>
    <p class="form-text mb-0">
      Passi tự chào khi bạn vào sàn và hiện một bong bóng nhỏ cạnh nút chat khi có điều đáng xem:
      món bạn quan tâm giảm giá, bị trả giá cao hơn, giỏ hàng còn chờ… Tắt đi thì Passi chỉ trả lời
      khi bạn hỏi; lời nhắc phiên đấu giá bạn đã bấm "Nhắc tôi" và thông báo thường vẫn giữ nguyên.
    </p>
    <p v-if="error" class="text-danger small mb-0" role="alert">{{ error }}</p>
  </section>
</template>
