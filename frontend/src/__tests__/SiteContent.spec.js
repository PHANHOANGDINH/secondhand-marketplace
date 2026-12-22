import { mount, flushPromises } from '@vue/test-utils'
import { createMemoryHistory, createRouter } from 'vue-router'
import { createPinia } from 'pinia'
import api from '../api/axios'
import StaticPageView from '../views/StaticPageView.vue'
import AdminContentView from '../views/AdminContentView.vue'
import SiteAnnouncement from '../components/layout/SiteAnnouncement.vue'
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
    { id: '7', code: 'product_dwell', set: 'product_dwell', situation_id: null, added: false, part: false, is_enabled: true, message: 'Bạn đang cân nhắc {tên}?', placeholders: ['{tên}', '{giá}'], path_tokens: [':slug'], can_remind: false, replies: [{ ask: 'Món {tên} giá {giá} có hợp lý không?', label: 'Giá hợp lý không?' }], updated_at: iso(0) },
    { id: '9', code: 'product_dwell#2', set: 'product_dwell', situation_id: null, added: true, part: false, is_enabled: true, message: 'Món {tên} vẫn chờ bạn.', placeholders: ['{tên}', '{giá}'], path_tokens: [':slug'], can_remind: false, replies: [{ label: 'Xem món', to: '/products/:slug' }], updated_at: iso(0) },
    { id: '8', code: 'hello.morning', set: 'hello.morning', situation_id: null, added: false, part: true, is_enabled: true, message: 'Chào buổi sáng', placeholders: [], path_tokens: [], can_remind: false, replies: [], updated_at: iso(0) },
    { id: '10', code: 'custom_3', set: 'custom_3', situation_id: '3', added: false, part: false, is_enabled: true, message: '{lời chào} {khách}!', placeholders: ['{khách}', '{lời chào}'], path_tokens: [], can_remind: false, replies: [], updated_at: iso(0) },
  ],
  switches: [{ type: 'product_dwell', is_enabled: true }],
  situations: [{ id: '3', code: 'custom_3', name: 'Chào Tết', page: 'HOME', delay_seconds: 5, audience: 'ALL', starts_at: null, ends_at: null, is_active: true, updated_at: iso(0) }],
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
    'content/site': { announcement: { id: '3', message: 'Sàn bảo trì tối nay.', link: '/help' }, slides: [] },
    'admin/content/packages': packages,
    'admin/content/pages': pages,
    'admin/content/assistant': assistant,
    'admin/content/slides': [
      { id: '1', eyebrow: 'Sàn đấu giá', title: 'Phiên đấu giá đang chạy', text: 'Trả giá trực tiếp.', icon: 'gavel', tone: 'auction', points: [{ icon: 'clock', text: 'Giá theo thời gian thực' }], cta: 'Vào sàn', link: '/auctions', sort_order: 20, starts_at: null, ends_at: null, is_active: true, updated_at: iso(0) },
    ],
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

it('the home banner tab edits the slides of the strip: words, icon, up to three small items, button and link', async () => {
  const { wrapper } = await open(AdminContentView, '/admin/content?tab=banners')
  expect(wrapper.get('[data-slide-row="1"]').text()).toContain('Phiên đấu giá đang chạy')
  expect(wrapper.get('[data-slide-row="1"]').text()).toContain('Vào sàn → /auctions')

  await wrapper.get('[data-new-slide]').trigger('click')
  await wrapper.get('#slide-eyebrow').setValue('Tuần lễ đồ cũ')
  await wrapper.get('#slide-title').setValue('Giảm đến 50%')
  await wrapper.get('#slide-text').setValue('Hàng trăm món đang giảm giá.')
  await wrapper.get('#slide-icon').setValue('ticket')
  for (const text of ['Giá tốt', 'Giao nhanh', 'Đổi trả']) {
    await wrapper.get('[data-add-point]').trigger('click')
    await wrapper.findAll('[data-slide-point] input').at(-1).setValue(text)
  }
  expect(wrapper.find('[data-add-point]').exists()).toBe(false)
  await wrapper.get('#slide-point-icon-1').setValue('truck')
  await wrapper.get('#slide-link').setValue('/products?sort=price_asc')
  await wrapper.get('[data-slide-form]').trigger('submit')
  await flushPromises()
  const call = sent.find((config) => config.method === 'post' && config.url.endsWith('admin/content/slides'))
  expect(call.data).toEqual({
    eyebrow: 'Tuần lễ đồ cũ',
    title: 'Giảm đến 50%',
    text: 'Hàng trăm món đang giảm giá.',
    icon: 'ticket',
    tone: 'band',
    points: [
      { icon: 'check', text: 'Giá tốt' },
      { icon: 'truck', text: 'Giao nhanh' },
      { icon: 'check', text: 'Đổi trả' },
    ],
    cta: 'Xem ngay',
    link: '/products?sort=price_asc',
    sort_order: 100,
    starts_at: null,
    ends_at: null,
    is_active: true,
  })
  wrapper.unmount()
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

it('adds a line with its own buttons, turns a line off, and creates a situation with its page, wait and audience', async () => {
  const { wrapper } = await open(AdminContentView, '/admin/content?tab=passi')
  const posts = (path) => sent.filter((config) => config.method === 'post' && config.url.endsWith(path))

  expect(wrapper.get('[data-group="product_dwell"]').text()).toContain('câu thêm 2')
  expect(wrapper.get('[data-group="custom_3"]').text()).toContain('Chào Tết')
  expect(wrapper.get('[data-group="custom_3"]').text()).toContain('Trang chủ · sau 5 giây · Mọi người')
  expect(wrapper.find('[data-line-switch="hello.morning"]').exists()).toBe(false)
  expect(wrapper.findAll('[data-template="product_dwell"] .btn-outline-danger')).toHaveLength(0)

  await wrapper.get('[data-add-line="product_dwell"]').trigger('click')
  expect(wrapper.get('[data-passi-set]').element.value).toBe('product_dwell')
  await wrapper.get('#passi-message').setValue('Món {tên} đang có giá {giá}.')
  await wrapper.get('[data-add-reply]').trigger('click')
  await wrapper.get('#passi-new-label-0').setValue('Hỏi giá')
  await wrapper.get('#passi-new-action-0').setValue('ask')
  await wrapper.get('#passi-new-target-0').setValue('Giá {tên} có hời không?')
  await wrapper.get('[data-add-reply]').trigger('click')
  await wrapper.get('#passi-new-label-1').setValue('Xem')
  await wrapper.get('#passi-new-target-1').setValue('/products/:slug')
  await wrapper.get('[data-add-reply]').trigger('click')
  expect(wrapper.find('[data-add-reply]').exists()).toBe(false)
  await wrapper.findAll('[data-drop-reply]')[2].trigger('click')
  await wrapper.get('[data-passi-form]').trigger('submit')
  await flushPromises()
  expect(posts('assistant/templates')[0].data).toEqual({
    set: 'product_dwell',
    message: 'Món {tên} đang có giá {giá}.',
    replies: [
      { label: 'Hỏi giá', ask: 'Giá {tên} có hời không?', users: false },
      { label: 'Xem', to: '/products/:slug', users: false },
    ],
  })

  await wrapper.get('[data-line-switch="product_dwell#2"]').setValue(false)
  await flushPromises()
  const off = sent.find((config) => config.method === 'patch' && config.url.endsWith('assistant/templates/9'))
  expect(off.data).toMatchObject({ is_enabled: false, replies: [{ label: 'Xem món', to: '/products/:slug' }] })

  await wrapper.get('[data-new-line]').trigger('click')
  await wrapper.get('[data-passi-set]').setValue('NEW')
  expect(wrapper.findAll('.passi-vars button').map((button) => button.text())).toEqual(['{khách}', '{lời chào}'])
  await wrapper.get('#situation-name').setValue('Chào hè')
  await wrapper.get('#situation-page').setValue('AUCTIONS')
  await wrapper.get('#situation-delay').setValue(10)
  await wrapper.get('#situation-audience').setValue('USERS')
  await wrapper.get('#passi-message').setValue('Hè rồi {khách} ơi!')
  await wrapper.get('[data-passi-form]').trigger('submit')
  await flushPromises()
  expect(posts('assistant/situations')[0].data).toEqual({
    name: 'Chào hè',
    page: 'AUCTIONS',
    delay_seconds: 10,
    audience: 'USERS',
    starts_at: null,
    ends_at: null,
    is_active: true,
    message: 'Hè rồi {khách} ơi!',
    replies: [],
  })
  wrapper.unmount()
})

it('says whether a banner or an announcement is showing now', () => {
  expect(scheduleState({ is_active: false }).label).toBe('Đang tắt')
  expect(scheduleState({ is_active: true, starts_at: iso(1) }).label).toBe('Chưa tới ngày')
  expect(scheduleState({ is_active: true, ends_at: iso(-1) }).label).toBe('Đã hết hạn')
  expect(scheduleState({ is_active: true, starts_at: iso(-1), ends_at: iso(1) }).label).toBe('Đang hiển thị')
})
