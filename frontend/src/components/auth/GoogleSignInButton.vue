<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { googleClientId, loadGoogleIdentity } from '../../utils/googleIdentity'
import { useTheme } from '../../composables/useTheme'

// Google's own button (logo, "Tiếp tục với Google", account chooser). Until it is drawn, or when the
// script cannot load, a look-alike placeholder holds the place so the form does not jump.
const props = defineProps({ registration: Boolean, disabled: Boolean })
const emit = defineEmits(['credential'])
const clientId = googleClientId()
const { isDark } = useTheme()
const host = ref(null)
const state = ref(clientId ? 'loading' : 'unconfigured')
// Without a client id the button only shows while developing, as a reminder to set it up.
const visible = computed(() => state.value !== 'unconfigured' || import.meta.env.DEV)
const placeholderTitle = computed(
  () =>
    ({
      unconfigured: 'Chưa cấu hình VITE_GOOGLE_CLIENT_ID',
      failed: 'Không tải được Google. Vui lòng kiểm tra kết nối mạng.',
    })[state.value] || '',
)
let identity = null
let mounted = false

function render() {
  if (!identity || !host.value) return
  host.value.replaceChildren()
  identity.renderButton(host.value, {
    type: 'standard',
    theme: isDark.value ? 'filled_black' : 'outline',
    size: 'large',
    text: props.registration ? 'signup_with' : 'continue_with',
    shape: 'rectangular',
    logo_alignment: 'center',
    locale: 'vi',
    // Google accepts 200–400px; fill the form up to that.
    width: Math.max(200, Math.min(400, Math.floor(host.value.clientWidth || 400))),
  })
}

onMounted(async () => {
  mounted = true
  if (!clientId) return
  try {
    identity = await loadGoogleIdentity()
  } catch {
    if (mounted) state.value = 'failed'
    return
  }
  if (!mounted) return
  identity.initialize({
    client_id: clientId,
    callback: ({ credential }) => {
      if (credential && !props.disabled) emit('credential', credential)
    },
    ux_mode: 'popup',
    context: props.registration ? 'signup' : 'signin',
    itp_support: true,
    use_fedcm_for_button: true,
  })
  state.value = 'ready'
  await nextTick()
  render()
})
watch(isDark, render)
onBeforeUnmount(() => {
  mounted = false
  identity?.cancel?.()
})
</script>
<template>
  <div v-if="visible" class="auth-google" :class="{ 'is-disabled': disabled }">
    <div v-show="state === 'ready'" ref="host" class="auth-google-host" />
    <button
      v-if="state !== 'ready'"
      type="button"
      class="auth-google-placeholder"
      disabled
      :title="placeholderTitle"
      :aria-label="placeholderTitle || 'Tiếp tục với Google'"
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
      <span>{{ registration ? 'Đăng ký bằng Google' : 'Tiếp tục với Google' }}</span>
    </button>
    <p v-if="state === 'unconfigured' || state === 'failed'" class="auth-google-note" role="note">
      {{
        state === 'failed'
          ? 'Không tải được nút Google. Vui lòng kiểm tra kết nối mạng.'
          : 'Đăng nhập Google chưa được cấu hình (VITE_GOOGLE_CLIENT_ID).'
      }}
    </p>
  </div>
</template>
