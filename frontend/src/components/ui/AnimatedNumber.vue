<!-- Số tiền chạy từ giá trị cũ sang giá trị mới (lần đầu chạy từ 0). Giảm chuyển động hoặc không có
     requestAnimationFrame: hiện ngay số cuối. Trình đọc màn hình chỉ nghe số cuối, không nghe các số đang chạy. -->
<script setup>
import { onBeforeUnmount, ref, watch } from 'vue'

const props = defineProps({
  value: { type: [String, Number], default: null },
  format: { type: Function, required: true },
  duration: { type: Number, default: 700 },
})

const shown = ref(null)
const running = ref(false)
let frame = null

function canAnimate() {
  const win = globalThis.window
  return (
    typeof win?.requestAnimationFrame === 'function' &&
    win.matchMedia?.('(prefers-reduced-motion: no-preference)')?.matches === true
  )
}

function stop() {
  if (frame !== null) globalThis.window.cancelAnimationFrame(frame)
  frame = null
  running.value = false
}

watch(
  () => props.value,
  (next, previous) => {
    stop()
    const target = Number(next)
    const from = previous == null ? 0 : Number(shown.value ?? previous)
    if (
      next == null ||
      !Number.isFinite(target) ||
      !Number.isFinite(from) ||
      from === target ||
      !canAnimate()
    ) {
      shown.value = null
      return
    }
    const started = performance.now()
    running.value = true
    const tick = (now) => {
      const t = Math.min(1, (now - started) / props.duration)
      const eased = 1 - Math.pow(1 - t, 3)
      shown.value = Math.round(from + (target - from) * eased)
      if (t < 1) frame = globalThis.window.requestAnimationFrame(tick)
      else stop()
    }
    frame = globalThis.window.requestAnimationFrame(tick)
  },
  { immediate: true },
)

onBeforeUnmount(stop)
</script>

<template>
  <span v-if="running" class="animated-number"
    ><span aria-hidden="true">{{ format(shown) }}</span
    ><span class="visually-hidden">{{ format(value) }}</span></span
  ><template v-else>{{ format(value) }}</template>
</template>

<style scoped>
.animated-number {
  font-variant-numeric: tabular-nums;
}
</style>
