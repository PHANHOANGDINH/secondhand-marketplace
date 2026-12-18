// Hiện dần khi cuộn tới: thẻ trượt nhẹ lên và rõ dần, các thẻ cùng lúc vào màn hình hiện lần lượt.
// Chỉ chạy khi trình duyệt có IntersectionObserver và người dùng không chọn giảm chuyển động; không thì thẻ hiện ngay.
// Trạng thái ẩn do JS gắn vào (reveal-pending), nên lỗi script không bao giờ làm mất nội dung. Kiểu nằm ở motion.css.
const STAGGER_MS = 60
const MAX_STAGGER = 6
let observer = null

function done(el) {
  el.classList.remove('reveal-pending', 'reveal-in')
  el.style.removeProperty('--reveal-delay')
}

function show(entries) {
  const visible = entries
    .filter((entry) => entry.isIntersecting)
    .sort(
      (a, b) =>
        a.boundingClientRect.top - b.boundingClientRect.top ||
        a.boundingClientRect.left - b.boundingClientRect.left,
    )
  visible.forEach((entry, index) => {
    const el = entry.target
    observer.unobserve(el)
    el.style.setProperty('--reveal-delay', `${Math.min(index, MAX_STAGGER) * STAGGER_MS}ms`)
    el.addEventListener('animationend', () => done(el), { once: true })
    el.classList.add('reveal-in')
    el.classList.remove('reveal-pending')
  })
}

function enabled(win = globalThis.window) {
  return (
    typeof win?.IntersectionObserver === 'function' &&
    win.matchMedia?.('(prefers-reduced-motion: no-preference)')?.matches === true
  )
}

export const vReveal = {
  mounted(el) {
    if (!enabled()) return
    observer ??= new window.IntersectionObserver(show, {
      rootMargin: '0px 0px -6% 0px',
      threshold: 0.05,
    })
    el.classList.add('reveal-pending')
    observer.observe(el)
  },
  beforeUnmount(el) {
    observer?.unobserve(el)
    done(el)
  },
}
