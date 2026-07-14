import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import LanguageSwitcher from '../LanguageSwitcher.vue'
import { localeStorageKey } from '@/i18n'

describe('LanguageSwitcher', () => {
  it('persists the selected locale and updates document language and accessible state', async () => {
    const wrapper = mount(LanguageSwitcher)

    await wrapper.get('button[lang="en"]').trigger('click')

    expect(window.localStorage.getItem(localeStorageKey)).toBe('en')
    expect(document.documentElement.lang).toBe('en')
    expect(wrapper.get('button[lang="en"]').attributes('aria-pressed')).toBe('true')
    expect(wrapper.get('[role="group"]').attributes('aria-label')).toBe('Interface language')
  })
})
