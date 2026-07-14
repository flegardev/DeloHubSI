import { config } from '@vue/test-utils'
import { afterEach, vi } from 'vitest'
import { i18n, localeStorageKey, setLocale } from '@/i18n'

config.global.plugins = [i18n]

afterEach(() => {
  vi.restoreAllMocks()
  setLocale('sl')
  window.localStorage.removeItem(localeStorageKey)
})
