// Khung mua trên trang sản phẩm thu nhỏ dần khi cuộn, cuối cùng chỉ còn nút mua.
import { onBeforeUnmount, onMounted, ref } from 'vue'

// Wide screens only: below this the buy form is already a bar fixed to the bottom edge.
export const FOLD_MEDIA = '(min-width: 992px)'
// Pixels of scrolling, from the moment the block sticks, to fold it completely.
export const FOLD_RANGE = 240

/**
 * The sticky purchase block folds as the page scrolls: 0 while it sits in place, rising to 1 over FOLD_RANGE px
 * once it sticks. The parts marked [data-fold] shrink to nothing meanwhile; each needs one child, whose natural
 * height is measured into --full so the shrinking is even. Progress only depends on where the column is, not on
 * the block's own height, so folding never feeds back into itself.
 */
export function usePurchaseFold(column, block) {
  const progress = ref(0)
  let frame = 0
  let wide = null
  let observer = null

  function measure() {
    frame = 0
    const side = column.value
    const purchase = block.value
    if (!side || !purchase || !wide?.matches) {
      progress.value = 0
      return
    }
    const style = getComputedStyle(purchase)
    const sticky = parseFloat(style.top) || 0
    const resting =
      side.getBoundingClientRect().top + (parseFloat(getComputedStyle(side).paddingTop) || 0)
    const passed = sticky - (resting + (parseFloat(style.marginTop) || 0))
    progress.value = Math.round(Math.min(1, Math.max(0, passed / FOLD_RANGE)) * 100) / 100
  }
  const update = () => {
    if (!frame) frame = requestAnimationFrame(measure)
  }

  // Called again after the product (and so the folding parts) appear.
  function watchFolds() {
    observer?.disconnect()
    if (!block.value || typeof ResizeObserver === 'undefined') return
    observer = new ResizeObserver((entries) => {
      for (const entry of entries)
        entry.target.parentElement.style.setProperty('--full', `${entry.target.offsetHeight}px`)
    })
    for (const inner of block.value.querySelectorAll('[data-fold] > *')) observer.observe(inner)
    update()
  }

  onMounted(() => {
    wide = window.matchMedia?.(FOLD_MEDIA) ?? null
    window.addEventListener('scroll', update, { passive: true })
    window.addEventListener('resize', update)
    wide?.addEventListener?.('change', update)
    update()
  })
  onBeforeUnmount(() => {
    window.removeEventListener('scroll', update)
    window.removeEventListener('resize', update)
    wide?.removeEventListener?.('change', update)
    if (frame) cancelAnimationFrame(frame)
    observer?.disconnect()
  })
  return { progress, watchFolds }
}
