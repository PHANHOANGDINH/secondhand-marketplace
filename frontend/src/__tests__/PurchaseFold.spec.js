import { mount } from '@vue/test-utils'
import { defineComponent, h, ref } from 'vue'
import { FOLD_RANGE, usePurchaseFold } from '../composables/usePurchaseFold'

// A column with the sticky block inside, laid out by hand: jsdom has no layout.
function setup({ wide = true } = {}) {
  let top = 68
  const observed = []
  vi.stubGlobal('matchMedia', () => ({
    matches: wide,
    addEventListener() {},
    removeEventListener() {},
  }))
  // Runs at once; returns 0 so the next scroll schedules again.
  vi.stubGlobal('requestAnimationFrame', (run) => (run(), 0))
  vi.stubGlobal(
    'ResizeObserver',
    class {
      constructor(callback) {
        this.callback = callback
      }
      observe(target) {
        observed.push(target)
        this.callback([{ target }])
      }
      disconnect() {}
    },
  )
  let fold
  const Host = defineComponent({
    setup() {
      const column = ref(null),
        block = ref(null)
      fold = usePurchaseFold(column, block)
      return () =>
        h('aside', { ref: column, style: 'padding-top: 24px' }, [
          h('div', { ref: block, style: 'top: 84px; margin-top: -8px' }, [
            h('div', { 'data-fold': '' }, [h('div', { class: 'inner' })]),
          ]),
        ])
    },
  })
  const wrapper = mount(Host, { attachTo: document.body })
  wrapper.element.getBoundingClientRect = () => ({ top })
  const scrollTo = (value) => {
    top = value
    window.dispatchEvent(new Event('scroll'))
  }
  return { wrapper, fold, scrollTo, observed }
}

afterEach(() => {
  vi.unstubAllGlobals()
  document.body.innerHTML = ''
})

it('folds from the moment the block sticks, evenly over the fold range, and unfolds back', () => {
  const { wrapper, fold, scrollTo } = setup()
  // Resting: column top 68 + padding 24 - margin 8 = 84, the sticky top.
  scrollTo(68)
  expect(fold.progress.value).toBe(0)
  scrollTo(68 - FOLD_RANGE / 2)
  expect(fold.progress.value).toBe(0.5)
  scrollTo(-2000)
  expect(fold.progress.value).toBe(1)
  scrollTo(500)
  expect(fold.progress.value).toBe(0)
  wrapper.unmount()
})

it('measures each folding part so it shrinks evenly', () => {
  const { wrapper, fold, observed } = setup()
  const inner = wrapper.get('.inner').element
  Object.defineProperty(inner, 'offsetHeight', { value: 180 })
  fold.watchFolds()
  expect(observed).toContain(inner)
  expect(wrapper.get('[data-fold]').element.style.getPropertyValue('--full')).toBe('180px')
  wrapper.unmount()
})

it('stays unfolded on narrow screens, where the buy form is a bar at the bottom', () => {
  const { wrapper, fold, scrollTo } = setup({ wide: false })
  scrollTo(-2000)
  expect(fold.progress.value).toBe(0)
  wrapper.unmount()
})
