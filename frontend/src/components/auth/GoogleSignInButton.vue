<!-- Nút đăng nhập bằng Google. -->
<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { googleClientId, loadGoogleIdentity } from '../../utils/googleIdentity'

// Always the same "Tiếp tục với Google" button (never Google's personalised one): a click opens
// Google's account chooser, so the visitor can pick or switch accounts every time.
const props = defineProps({ registration: Boolean, disabled: Boolean })
// `token`: the access token for the API. `error`: Google could not open or finish the chooser.
const emit = defineEmits(['token', 'error'])
const clientId = googleClientId()
const state = ref(clientId ? 'loading' : 'unconfigured')
// Without a client id the button only shows while developing, as a reminder to set it up.
const visible = computed(() => state.value !== 'unconfigured' || import.meta.env.DEV)
const label = computed(() => (props.registration ? 'Đăng ký bằng Google' : 'Tiếp tục với Google'))
let client = null
let mounted = false

onMounted(async () => {
  mounted = true
  if (!clientId) return
  try {
    const oauth2 = await loadGoogleIdentity()
    if (!mounted) return
    client = oauth2.initTokenClient({
      client_id: clientId,
      scope: 'openid email profile',
      prompt: 'select_account',
      callback: (response) => {
        if (response?.access_token) emit('token', response.access_token)
        // The visitor declined on Google's consent page: nothing to report.
        else if (response?.error && response.error !== 'access_denied')
          emit('error', response.error)
      },
      // Closing the chooser is a choice, not an error.
      error_callback: (error) => {
        if (error?.type !== 'popup_closed') emit('error', error?.type || 'unknown')
      },
    })
    state.value = 'ready'
  } catch {
    if (mounted) state.value = 'failed'
  }
})
onBeforeUnmount(() => {
  mounted = false
})

// Called straight from the click so the browser allows Google's popup.
function choose() {
  if (state.value !== 'ready' || props.disabled || !client) return
  client.requestAccessToken({ prompt: 'select_account' })
}
</script>
<template>
  <div v-if="visible" class="auth-google">
    <button
      type="button"
      class="auth-google-button"
      :disabled="state !== 'ready' || disabled"
      :aria-busy="state === 'loading'"
      @click="choose"
    >
      <svg viewBox="0 0 48 48" width="18" height="18" aria-hidden="true" focusable="false">
        <path
          fill="#EA4335"
          d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"
        />
        <path
          fill="#4285F4"
          d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"
        />
        <path
          fill="#FBBC05"
          d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"
        />
        <path
          fill="#34A853"
          d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"
        />
      </svg>
      <span>{{ label }}</span>
    </button>
    <p v-if="state === 'unconfigured' || state === 'failed'" class="auth-google-note" role="note">
      {{
        state === 'failed'
          ? 'Không tải được đăng nhập Google. Vui lòng kiểm tra kết nối mạng.'
          : 'Đăng nhập Google chưa được cấu hình (VITE_GOOGLE_CLIENT_ID).'
      }}
    </p>
  </div>
</template>
