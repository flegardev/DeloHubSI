import { shallowMount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import AdminOperationsPanel from '../AdminOperationsPanel.vue'

describe('AdminOperationsPanel', () => {
  it('exposes responsive, keyboard-compatible tabs with a single selected panel', async () => {
    const wrapper = shallowMount(AdminOperationsPanel, {
      global: {
        stubs: {
          AdminReportsPanel: { template: '<div>reports panel</div>' },
          AdminPrivacyRequestsPanel: { template: '<div>privacy panel</div>' },
          AdminUsersPanel: { template: '<div>users panel</div>' },
          AdminTaxonomiesPanel: { template: '<div>taxonomies panel</div>' },
          AdminSettingsPanel: { template: '<div>settings panel</div>' },
          AdminSystemPanel: { template: '<div>system panel</div>' },
        },
      },
    })

    const tablist = wrapper.get('[role="tablist"]')
    expect(tablist.classes()).toEqual(
      expect.arrayContaining(['grid-cols-2', 'sm:grid-cols-3', 'xl:grid-cols-6']),
    )
    expect(wrapper.findAll('[role="tab"]')).toHaveLength(6)
    expect(wrapper.get('#operations-tab-reports').attributes('aria-selected')).toBe('true')
    expect(wrapper.get('[role="tabpanel"]').attributes('aria-labelledby')).toBe(
      'operations-tab-reports',
    )

    await wrapper.get('#operations-tab-privacy').trigger('click')

    expect(wrapper.get('#operations-tab-reports').attributes('aria-selected')).toBe('false')
    expect(wrapper.get('#operations-tab-privacy').attributes('aria-selected')).toBe('true')
    expect(wrapper.get('[role="tabpanel"]').attributes('aria-labelledby')).toBe(
      'operations-tab-privacy',
    )
    expect(wrapper.text()).toContain('privacy panel')

    await wrapper.get('#operations-tab-privacy').trigger('keydown', { key: 'ArrowRight' })
    expect(wrapper.get('#operations-tab-users').attributes('aria-selected')).toBe('true')
    expect(wrapper.get('#operations-tab-privacy').attributes('tabindex')).toBe('-1')
    expect(wrapper.get('#operations-tab-users').attributes('tabindex')).toBe('0')
  })
})
