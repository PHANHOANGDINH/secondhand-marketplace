// Chuyển trang mượt bằng View Transitions API: trình duyệt chụp trang cũ, Vue vẽ trang mới,
// rồi motion.css cho trang cũ mờ đi và trang mới trượt nhẹ lên. Header và thanh tab đứng yên.
// Trình duyệt không hỗ trợ, người dùng chọn giảm chuyển động, hoặc chỉ đổi query/hash: đổi trang ngay như cũ.
import { nextTick } from 'vue'

export function installViewTransitions(router, doc = globalThis.document, win = globalThis.window) {
  if (typeof doc?.startViewTransition !== 'function') return false
  const reducedMotion = win?.matchMedia?.('(prefers-reduced-motion: reduce)')
  // Hàm báo cho trình duyệt rằng trang mới đã vẽ xong.
  let finishUpdate = null
  const finish = () => {
    const done = finishUpdate
    finishUpdate = null
    done?.()
  }

  router.beforeResolve((to, from) => {
    if (reducedMotion?.matches || !from.matched.length || to.path === from.path) return
    // Một lần chuyển trước còn dang dở (bấm liên tiếp): kết thúc nó trước.
    finish()
    return new Promise((resolve) => {
      const transition = doc.startViewTransition(
        () =>
          new Promise((done) => {
            finishUpdate = done
            resolve()
          }),
      )
      // Bị bỏ qua (vd. tab bị ẩn) vẫn phải cho điều hướng đi tiếp.
      transition.ready?.catch(() => {})
      transition.finished?.catch(() => {})
      transition.updateCallbackDone?.catch(() => resolve())
    })
  })

  router.afterEach(async () => {
    if (!finishUpdate) return
    await nextTick()
    // Đợi router cuộn xong (nó cũng chạy sau nextTick) rồi mới chụp trang mới.
    await new Promise((resolve) => setTimeout(resolve, 0))
    finish()
  })
  router.onError(finish)
  return true
}
