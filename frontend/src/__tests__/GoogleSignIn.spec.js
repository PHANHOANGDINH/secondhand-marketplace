import { mount, flushPromises } from '@vue/test-utils'
import { createPinia } from 'pinia'
import { createRouter, createMemoryHistory } from 'vue-router'
import AuthForm from '../components/AuthForm.vue'
import api from '../api/axios'

let oauth2, tokenClient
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
const config = () => oauth2.initTokenClient.mock.calls.at(-1)[0]

beforeEach(() => {
  vi.restoreAllMocks()
  vi.stubEnv('VITE_GOOGLE_CLIENT_ID', 'client-123.apps.googleusercontent.com')
  tokenClient = { requestAccessToken: vi.fn() }
  oauth2 = { initTokenClient: vi.fn(() => tokenClient) }
  window.google = { accounts: { oauth2 } }
  vi.spyOn(api, 'get').mockResolvedValue({})
  vi.spyOn(api, 'post')
})
afterEach(() => {
  vi.unstubAllEnvs()
  delete window.google
})

it('shows one neutral "Tiếp tục với Google" button that opens the account chooser', async () => {
  const { wrapper } = await setup()
  expect(config()).toMatchObject({
    client_id: 'client-123.apps.googleusercontent.com',
    scope: 'openid email profile',
    prompt: 'select_account',
  })
  const button = wrapper.get('.auth-google-button')
  expect(button.text()).toBe('Tiếp tục với Google')
  expect(button.attributes('disabled')).toBeUndefined()
  // No account name or email in the button: the chooser asks every time.
  expect(wrapper.find('.auth-google iframe').exists()).toBe(false)
  await button.trigger('click')
  expect(tokenClient.requestAccessToken).toHaveBeenCalledWith({ prompt: 'select_account' })
  wrapper.unmount()
})

it('signs in with the access token and follows the safe redirect', async () => {
  api.post.mockResolvedValue({ data: { data: { id: '5', role: 'USER' } } })
  const { wrapper, router } = await setup()
  await wrapper.get('#auth-remember').setValue(true)
  config().callback({ access_token: 'ya29.token' })
  await flushPromises()
  expect(api.post).toHaveBeenCalledWith('/api/v1/auth/google', {
    access_token: 'ya29.token',
    remember: true,
  })
  expect(router.currentRoute.value.fullPath).toBe('/account')
  wrapper.unmount()
})

it('stays quiet when the chooser is closed or consent declined', async () => {
  const { wrapper } = await setup()
  config().error_callback({ type: 'popup_closed' })
  config().callback({ error: 'access_denied' })
  await flushPromises()
  expect(api.post).not.toHaveBeenCalled()
  expect(wrapper.find('[role="alert"]').exists()).toBe(false)
  wrapper.unmount()
})

it('explains a blocked popup in Vietnamese', async () => {
  const { wrapper } = await setup()
  config().error_callback({ type: 'popup_failed_to_open' })
  await flushPromises()
  expect(wrapper.get('[role="alert"]').text()).toContain('chặn cửa sổ đăng nhập Google')
  wrapper.unmount()
})

it('explains in Vietnamese when the email belongs to another Google account', async () => {
  api.post.mockRejectedValue({
    response: { status: 409, data: { code: 'GOOGLE_ACCOUNT_CONFLICT' } },
  })
  const { wrapper, router } = await setup()
  config().callback({ access_token: 'ya29.token' })
  await flushPromises()
  expect(wrapper.get('[role="alert"]').text()).toContain('đã gắn với một tài khoản Google khác')
  expect(router.currentRoute.value.path).toBe('/')
  wrapper.unmount()
})

it('offers "Đăng ký bằng Google" on the registration page', async () => {
  const { wrapper } = await setup(true)
  expect(wrapper.get('.auth-google-button').text()).toBe('Đăng ký bằng Google')
  wrapper.unmount()
})

it('shows a disabled reminder while developing without a client id', async () => {
  vi.stubEnv('VITE_GOOGLE_CLIENT_ID', '')
  const { wrapper } = await setup()
  expect(oauth2.initTokenClient).not.toHaveBeenCalled()
  const button = wrapper.get('.auth-google-button')
  expect(button.attributes('disabled')).toBeDefined()
  expect(wrapper.get('.auth-google-note').text()).toContain('VITE_GOOGLE_CLIENT_ID')
  wrapper.unmount()
})
