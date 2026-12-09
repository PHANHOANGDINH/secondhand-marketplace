import { mount } from '@vue/test-utils'
import { expect, it } from 'vitest'
import LteCard from '../components/lte/LteCard.vue'
import LteSmallBox from '../components/lte/LteSmallBox.vue'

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
