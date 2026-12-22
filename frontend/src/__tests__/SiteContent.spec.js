import { mount, flushPromises } from '@vue/test-utils'
import { createMemoryHistory, createRouter } from 'vue-router'
import { createPinia } from 'pinia'
import api from '../api/axios'
import StaticPageView from '../views/StaticPageView.vue'
import AdminContentView from '../views/AdminContentView.vue'
import SiteAnnouncement from '../components/layout/SiteAnnouncement.vue'
import HomeAdminBanners from '../components/home/HomeAdminBanners.vue'
import { refreshSiteContent } from '../composables/useSiteContent'
import { scheduleState } from '../composables/useContentSection'

const iso = (days) => new Date(Date.now() + days * 86400e3).toISOString()
const pages = [
  { id: '1', slug: 'about', title: 'Giới thiệu', body: '<p>Sàn của mọi người.</p><h2>Đăng tin</h2><p><a href="/my-ads">Mở Quản lý tin</a></p>', is_published: true, updated_by: null, updated_at: iso(0) },
]
const packages = [
  { id: '1', code: 'BUMP_1', name: 'Đẩy tin 1 lần', type: 'BUMP', price: '10000.00', duration_days: null, bump_count: 1, benefits: 'Lên đầu danh mục', is_active: true, sort_order: 10, updated_at: iso(0) },
  { id: '2', code: 'PRIORITY_7', name: 'Tin Ưu Tiên 7 ngày', type: 'PRIORITY', price: '60000.00', duration_days: 7, bump_count: null, benefits: '', is_active: false, sort_order: 20, updated_at: iso(0) },
]
const assistant = {
  templates: [
    { id: '7', code: 'product_dwell', message: 'Bạn đang cân nhắc {tên}?', placeholders: ['{tên}', '{giá}'], replies: [{ ask: 'Món {tên} giá {giá} có hợp lý không?', label: 'Giá hợp lý không?' }], updated_at: iso(0) },
    { id: '8', code: 'hello.morning', message: 'Chào buổi sáng', placeholders: [], replies: [], updated_at: iso(0) },
  ],
  switches: [{ type: 'product_dwell', is_enabled: true }],
}
let answers, sent
beforeEach(() => {
  vi.restoreAllMocks()
  sessionStorage.clear()
  sent = []
  answers = {
    'content/pages/about': pages[0],
    'content/pages/help': { slug: 'help', title: 'Trợ giúp', body: '<p>Bắt đầu từ đây.</p>' },
    'content/faqs': [{ group: 'Bán hàng', items: [{ id: '1', question: 'Có mất phí không?', answer: 'Không.' }] }],
    'content/site': { announcement: { id: '3', message: 'Sàn bảo trì tối nay.', link: '/help' }, banners: [{ id: '1', title: 'Tuần lễ công nghệ', image_url: '/b.jpg', link: '/products' }] },
    'admin/content/packages': packages,
    'admin/content/pages': pages,
    'admin/content/assistant': assistant,
  }
  vi.spyOn(api, 'get').mockImplementation(async (url) => {
    if (url.startsWith('/sanctum')) return { data: {} }
    const key = url.replace('/api/v1/', '')
    if (key in answers) return { data: { data: answers[key] } }
    throw Object.assign(new Error('missing'), { response: { status: 404, data: {} } })
  })
  vi.spyOn(api, 'request').mockImplementation(async (config) => {
    sent.push(config)
    return { data: { data: {} } }
  })
})
async function open(component, path, props = {}) {
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:p(.*)*', component: { template: '<div />' } }] })
  await router.push(path)
  await router.isReady()
  const wrapper = mount(component, { props, global: { plugins: [router, createPinia()] }, attachTo: document.body })
  await flushPromises()
  return { wrapper, router }
}

it('an information page shows the text administrators wrote, and its links stay in the app', async () => {
  const { wrapper, router } = await open(StaticPageView, '/about', { page: 'about' })

  expect(wrapper.get('h1').text()).toBe('Giới thiệu')
  expect(wrapper.get('[data-static-body]').html()).toContain('<h2>Đăng tin</h2>')
  await wrapper.get('[data-static-body] a').trigger('click')
  await flushPromises()
  expect(router.currentRoute.value.path).toBe('/my-ads')
  wrapper.unmount()
})

it('the help page lists the questions and answers; a page not published says so', async () => {
  const help = (await open(StaticPageView, '/help', { page: 'help' })).wrapper
  expect(help.get('[data-faq]').text()).toContain('Có mất phí không?')
  help.unmount()

  const terms = (await open(StaticPageView, '/terms', { page: 'terms' })).wrapper
  expect(terms.get('[data-static-missing]').text()).toContain('đang được cập nhật')
  terms.unmount()
})

it('the announcement line shows until closed, and an edited one shows again', async () => {
  refreshSiteContent()
  const { wrapper } = await open(SiteAnnouncement, '/')
  expect(wrapper.get('[data-announcement]').text()).toContain('Sàn bảo trì tối nay.')
  await wrapper.get('[data-announcement] button').trigger('click')
  expect(wrapper.find('[data-announcement]').exists()).toBe(false)
  wrapper.unmount()

  answers['content/site'] = { ...answers['content/site'], announcement: { id: '3', message: 'Bảo trì dời sang ngày mai.', link: null } }
  refreshSiteContent()
  const again = (await open(SiteAnnouncement, '/')).wrapper
  expect(again.get('[data-announcement]').text()).toContain('dời sang ngày mai')
  again.unmount()
})

it('home banners link where the administrator chose, and take no room when there are none', async () => {
  refreshSiteContent()
  const { wrapper } = await open(HomeAdminBanners, '/')
  expect(wrapper.get('[data-admin-banners] a').attributes('href')).toBe('/products')
  expect(wrapper.get('img').attributes('alt')).toBe('Tuần lễ công nghệ')
  wrapper.unmount()

  answers['content/site'] = { announcement: null, banners: [] }
  refreshSiteContent()
  expect((await open(HomeAdminBanners, '/')).wrapper.find('[data-admin-banners]').exists()).toBe(false)
})

it('/admin/content lists the packages and saves a price with the version it was read at', async () => {
  const { wrapper } = await open(AdminContentView, '/admin/content')

  expect(wrapper.get('[role="tab"][aria-selected="true"]').text()).toBe('Gói dịch vụ')
  expect(wrapper.get('[data-package="BUMP_1"]').text()).toContain('10.000')
  expect(wrapper.get('[data-package="PRIORITY_7"]').text()).toContain('Đã ẩn')
  await wrapper.get('[data-package="BUMP_1"] button').trigger('click')
  await wrapper.get('#package-price').setValue('12.000')
  await wrapper.get('[data-package-form]').trigger('submit')
  await flushPromises()

  const call = sent.find((config) => config.url.endsWith('admin/content/packages/1'))
  expect(call.method).toBe('patch')
  expect(call.data).toMatchObject({ price: '12000', bump_count: 1, expected_updated_at: packages[0].updated_at })
  expect(call.data).not.toHaveProperty('type')
  wrapper.unmount()
})

it('a tab is kept in the address and the pages tab opens the editor with its revisions', async () => {
  answers['admin/content/pages/1/revisions'] = [
    { id: '2', title: 'Giới thiệu', body: pages[0].body, edited_by: 'Trần Kim', created_at: iso(0) },
    { id: '1', title: 'Bản đầu', body: '<p>Cũ</p>', edited_by: null, created_at: iso(-2) },
  ]
  const { wrapper, router } = await open(AdminContentView, '/admin/content')
  await wrapper.get('[data-tab="pages"]').trigger('click')
  await flushPromises()
  expect(router.currentRoute.value.query.tab).toBe('pages')
  await wrapper.get('[data-page="about"] .btn-outline-primary').trigger('click')
  await flushPromises()

  expect(wrapper.get('#page-body').element.innerHTML).toContain('Đăng tin')
  expect(wrapper.findAll('[data-revision]')).toHaveLength(2)
  await wrapper.get('[data-revision="1"] [data-restore]').trigger('click')
  await flushPromises()
  const restore = sent.find((config) => config.url.endsWith('pages/1/restore'))
  expect(restore.data).toEqual({ revision_id: 1, expected_updated_at: pages[0].updated_at })
  wrapper.unmount()
})

it("Passi's words show the placeholders each sentence may use, and a type can be turned off", async () => {
  const { wrapper } = await open(AdminContentView, '/admin/content?tab=passi')

  expect(wrapper.get('[data-group="product_dwell"]').text()).toContain('Ở lâu trang sản phẩm')
  await wrapper.get('[data-template="product_dwell"] button').trigger('click')
  const chips = wrapper.findAll('.passi-vars button').map((button) => button.text())
  expect(chips).toEqual(['{tên}', '{giá}'])
  await wrapper.get('.passi-vars button').trigger('click')
  expect(wrapper.get('[id^="message-"]').element.value).toBe('Bạn đang cân nhắc {tên}?{tên}')

  await wrapper.get('[data-switch="product_dwell"]').setValue(false)
  await flushPromises()
  const call = sent.find((config) => config.url.endsWith('assistant/switches/product_dwell'))
  expect(call.data).toEqual({ is_enabled: false })
  wrapper.unmount()
})

it('says whether a banner or an announcement is showing now', () => {
  expect(scheduleState({ is_active: false }).label).toBe('Đang tắt')
  expect(scheduleState({ is_active: true, starts_at: iso(1) }).label).toBe('Chưa tới ngày')
  expect(scheduleState({ is_active: true, ends_at: iso(-1) }).label).toBe('Đã hết hạn')
  expect(scheduleState({ is_active: true, starts_at: iso(-1), ends_at: iso(1) }).label).toBe('Đang hiển thị')
})
