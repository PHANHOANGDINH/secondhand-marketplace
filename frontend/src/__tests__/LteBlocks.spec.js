import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, expect, it, vi } from 'vitest'
import * as inventory from '../api/inventory.api'
import LteCard from '../components/lte/LteCard.vue'
import LteSmallBox from '../components/lte/LteSmallBox.vue'
import WorkspaceCounts from '../components/lte/WorkspaceCounts.vue'
import { workspaceKey } from '../components/lte/workspace'
import PageHeader from '../components/ui/PageHeader.vue'

afterEach(() => vi.restoreAllMocks())

it('card collapses and opens its body from the header tool', async () => {
  const wrapper = mount(LteCard, {
    props: { title: 'Doanh thu' },
    slots: { default: '<p data-body>Nội dung</p>', footer: '<a>Xem thêm</a>' },
    attachTo: document.body,
  })
  const tool = wrapper.get('button')
  expect(tool.attributes('aria-expanded')).toBe('true')
  expect(tool.attributes('aria-label')).toBe('Thu gọn: Doanh thu')
  expect(wrapper.get('section').attributes('aria-labelledby')).toBe(
    wrapper.get('h2').attributes('id'),
  )
  await tool.trigger('click')
  expect(tool.attributes('aria-expanded')).toBe('false')
  expect(tool.attributes('aria-label')).toBe('Mở: Doanh thu')
  expect(wrapper.get('[data-body]').isVisible()).toBe(false)
  await tool.trigger('click')
  expect(wrapper.get('[data-body]').isVisible()).toBe(true)
  wrapper.unmount()
})

it('card without collapse has no tool button', () => {
  const wrapper = mount(LteCard, { props: { title: 'Bảng', collapsible: false } })
  expect(wrapper.find('button').exists()).toBe(false)
})

it('small box shows value, label and tone, and passes attributes to the value', () => {
  const wrapper = mount(LteSmallBox, {
    props: {
      value: 41,
      label: 'Đơn hoàn tất',
      icon: 'check',
      tone: 'success',
      valueAttrs: { 'data-metric': 'completed' },
    },
    global: { stubs: { RouterLink: true } },
  })
  expect(wrapper.classes()).toContain('lte-tone-success')
  expect(wrapper.get('[data-metric="completed"]').text()).toBe('41')
  expect(wrapper.text()).toContain('Đơn hoàn tất')
})

it('page header is the AdminLTE header with breadcrumb inside a workspace, the buyer header outside', () => {
  const inside = mount(PageHeader, {
    props: { title: 'Gian hàng', description: 'Mô tả', eyebrow: 'Quản trị · Sàn mua bán' },
    global: { provide: { [workspaceKey]: 'Quản trị' } },
  })
  expect(inside.findAll('.lte-breadcrumb li').map((li) => li.text())).toEqual([
    'Quản trị',
    'Gian hàng',
  ])
  expect(inside.get('[aria-current="page"]').text()).toBe('Gian hàng')
  expect(inside.text()).toContain('Mô tả')
  expect(inside.text()).not.toContain('Quản trị · Sàn mua bán')
  const outside = mount(PageHeader, { props: { title: 'Đơn mua', eyebrow: 'Người mua' } })
  expect(outside.find('.lte-breadcrumb').exists()).toBe(false)
  expect(outside.get('.buyer-page-header').text()).toContain('Người mua')
})

it('seller counts load from the action center only inside the seller workspace', async () => {
  const load = vi
    .spyOn(inventory, 'getActionCenter')
    .mockResolvedValue({ returns_requiring_action: 3, offers_requiring_action: 0 })
  const items = [
    ['returns_requiring_action', 'Trả hàng cần xử lý', 'refresh', 'danger', null],
    ['offers_requiring_action', 'Trả giá chờ trả lời', 'tag', 'primary', null],
  ]
  const outside = mount(WorkspaceCounts, { props: { source: 'seller', items } })
  await flushPromises()
  expect(load).not.toHaveBeenCalled()
  expect(outside.find('[data-count]').exists()).toBe(false)
  const inside = mount(WorkspaceCounts, {
    props: { source: 'seller', items },
    global: { provide: { [workspaceKey]: 'Kênh người bán' } },
  })
  await flushPromises()
  expect(load).toHaveBeenCalledOnce()
  expect(inside.get('[data-count="returns_requiring_action"]').text()).toContain('3')
  expect(inside.get('[data-count="offers_requiring_action"]').text()).toContain('0')
})

it('counts stay hidden when their source fails', async () => {
  vi.spyOn(inventory, 'getActionCenter').mockRejectedValue(new Error('Offline'))
  const wrapper = mount(WorkspaceCounts, {
    props: {
      source: 'seller',
      items: [['live_auctions', 'Đang diễn ra', 'gavel', 'success', null]],
    },
    global: { provide: { [workspaceKey]: 'Kênh người bán' } },
  })
  await flushPromises()
  expect(wrapper.find('[data-count]').exists()).toBe(false)
})
