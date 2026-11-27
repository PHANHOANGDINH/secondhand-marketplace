import { mount, flushPromises } from '@vue/test-utils'
import { createPinia } from 'pinia'
import { createRouter, createMemoryHistory } from 'vue-router'
import AuthForm from '../components/AuthForm.vue'
import api from '../api/axios'

let identity
async function setup(registration = false) {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', name: 'home', component: { template: '<div />' } },
      { path: '/account', component: { template: '<div />' } },
      { path: '/admin/dashboard', name: 'admin-dashboard', component: { template: '<div />' } },
    ],
  })
  await router.push({ path: '/', query: { redirect: '/account' } })
  const wrapper = mount(AuthForm, {
    props: { registration },
    global: { plugins: [createPinia(), router] },
    attachTo: document.body,
  })
  await flushPromises()
  return { wrapper, router }
}
const signInWith = (credential) => identity.initialize.mock.calls.at(-1)[0].callback({ credential })

beforeEach(() => {
  vi.restoreAllMocks()
  vi.stubEnv('VITE_GOOGLE_CLIENT_ID', 'client-123.apps.googleusercontent.com')
  identity = { initialize: vi.fn(), renderButton: vi.fn(), cancel: vi.fn() }
  window.google = { accounts: { id: identity } }
  vi.spyOn(api, 'get').mockResolvedValue({})
  vi.spyOn(api, 'post')
})
afterEach(() => {
  vi.unstubAllEnvs()
  delete window.google
})

it('draws Google’s "Tiếp tục với Google" button on the login page', async () => {
  const { wrapper } = await setup()
  expect(identity.initialize).toHaveBeenCalledWith(
    expect.objectContaining({
      client_id: 'client-123.apps.googleusercontent.com',
      ux_mode: 'popup',
    }),
  )
  expect(identity.renderButton).toHaveBeenCalledWith(
    wrapper.get('.auth-google-host').element,
    expect.objectContaining({ text: 'continue_with', locale: 'vi', size: 'large' }),
  )
  expect(wrapper.find('.auth-google-placeholder').exists()).toBe(false)
  wrapper.unmount()
})

it('signs in with the Google ID token and follows the safe redirect', async () => {
  api.post.mockResolvedValue({ data: { data: { id: '5', role: 'USER' } } })
  const { wrapper, router } = await setup()
  await wrapper.get('#auth-remember').setValue(true)
  signInWith('id-token-abc')
  await flushPromises()
  expect(api.post).toHaveBeenCalledWith('/api/v1/auth/google', {
    credential: 'id-token-abc',
    remember: true,
  })
  expect(router.currentRoute.value.fullPath).toBe('/account')
  wrapper.unmount()
})

it('explains in Vietnamese when the email belongs to another Google account', async () => {
  api.post.mockRejectedValue({
    response: { status: 409, data: { code: 'GOOGLE_ACCOUNT_CONFLICT' } },
  })
  const { wrapper, router } = await setup()
  signInWith('id-token-abc')
  await flushPromises()
  expect(wrapper.get('[role="alert"]').text()).toContain('đã gắn với một tài khoản Google khác')
  expect(router.currentRoute.value.path).toBe('/')
  wrapper.unmount()
})

it('offers "Đăng ký bằng Google" on the registration page', async () => {
  const { wrapper } = await setup(true)
  expect(identity.renderButton).toHaveBeenCalledWith(
    expect.anything(),
    expect.objectContaining({ text: 'signup_with' }),
  )
  expect(identity.initialize).toHaveBeenCalledWith(expect.objectContaining({ context: 'signup' }))
  wrapper.unmount()
})

it('shows a disabled reminder while developing without a client id', async () => {
  vi.stubEnv('VITE_GOOGLE_CLIENT_ID', '')
  const { wrapper } = await setup()
  expect(identity.initialize).not.toHaveBeenCalled()
  const placeholder = wrapper.get('.auth-google-placeholder')
  expect(placeholder.attributes('disabled')).toBeDefined()
  expect(placeholder.text()).toContain('Tiếp tục với Google')
  expect(wrapper.get('.auth-google-note').text()).toContain('VITE_GOOGLE_CLIENT_ID')
  wrapper.unmount()
})
