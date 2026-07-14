import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import StatusPanel from '../StatusPanel.vue'

describe('StatusPanel', () => {
  it('exposes an accessible loading state', () => {
    const wrapper = mount(StatusPanel, { props: { status: 'loading' } })

    expect(wrapper.attributes('aria-busy')).toBe('true')
    expect(wrapper.attributes('role')).toBe('status')
    expect(wrapper.text()).toContain('Pripravljamo ...')
    expect(wrapper.get('[aria-hidden="true"]')).toBeTruthy()
  })

  it('accepts loading copy for the surrounding workflow', () => {
    const wrapper = mount(StatusPanel, {
      props: { status: 'loading', loadingLabel: 'Nalaganje ekipe' },
    })

    expect(wrapper.text()).toContain('Nalaganje ekipe')
  })

  it('renders an API error and emits retry', async () => {
    const wrapper = mount(StatusPanel, {
      props: { status: 'error', message: 'Strežnik ni dosegljiv.' },
    })

    expect(wrapper.attributes('role')).toBe('alert')
    expect(wrapper.text()).toContain('Strežnik ni dosegljiv.')
    await wrapper.get('button').trigger('click')
    expect(wrapper.emitted('retry')).toHaveLength(1)
  })

  it('renders an empty result without a fake listing', () => {
    const wrapper = mount(StatusPanel, { props: { status: 'empty' } })

    expect(wrapper.text()).toContain('Za ta izbor še ni zadetkov')
    expect(wrapper.find('button').exists()).toBe(false)
  })
})
