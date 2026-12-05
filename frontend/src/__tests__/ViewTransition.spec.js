import { describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import { readFileSync } from 'node:fs'
import { installViewTransitions } from '../router/viewTransition'

const Page = { template: '<div />' }
const makeRouter = () =>
  createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', component: Page },
      { path: '/a', component: Page },
      { path: '/b', component: Page },
    ],
  })

const fakeDocument = () => {
  const calls = []
  return {
    calls,
    startViewTransition(update) {
      const updateCallbackDone = Promise.resolve().then(update)
      calls.push(updateCallbackDone)
      return { ready: Promise.resolve(), finished: updateCallbackDone, updateCallbackDone }
    },
  }
}
const motion = (reduce) => ({ matchMedia: () => ({ matches: reduce }) })

describe('page transitions', () => {
  it('does nothing when the browser has no View Transitions', async () => {
    const router = makeRouter()
    expect(installViewTransitions(router, {}, motion(false))).toBe(false)
    await router.push('/a')
    expect(router.currentRoute.value.path).toBe('/a')
  })

  it('wraps a change of page in one view transition and finishes it after the new page renders', async () => {
    const router = makeRouter()
    const doc = fakeDocument()
    await router.push('/')
    expect(installViewTransitions(router, doc, motion(false))).toBe(true)
    await router.push('/a')
    expect(doc.calls).toHaveLength(1)
    await expect(doc.calls[0]).resolves.toBeUndefined()
    expect(router.currentRoute.value.path).toBe('/a')
  })

  it('skips the first load, query-only changes and reduced motion', async () => {
    const doc = fakeDocument()
    const router = makeRouter()
    installViewTransitions(router, doc, motion(false))
    await router.push('/a')
    await router.push('/a?page=2')
    expect(doc.calls).toHaveLength(0)

    const calm = makeRouter()
    const calmDoc = fakeDocument()
    await calm.push('/')
    installViewTransitions(calm, calmDoc, motion(true))
    await calm.push('/b')
    expect(calmDoc.calls).toHaveLength(0)
    expect(calm.currentRoute.value.path).toBe('/b')
  })

  it('still navigates when the transition update fails', async () => {
    const router = makeRouter()
    await router.push('/')
    const doc = {
      startViewTransition: vi.fn(() => ({ updateCallbackDone: Promise.reject(new Error('skipped')) })),
    }
    installViewTransitions(router, doc, motion(false))
    await router.push('/b')
    expect(router.currentRoute.value.path).toBe('/b')
  })

  it('keeps every entrance behind prefers-reduced-motion', () => {
    const css = readFileSync('src/styles/motion.css', 'utf8')
    const outside = css.split('@media (prefers-reduced-motion: no-preference)')[0]
    expect(outside).not.toMatch(/animation\s*:/)
    expect(css).toMatch(/::view-transition-new\(root\)/)
  })
})
