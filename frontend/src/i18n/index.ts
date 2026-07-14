import { createI18n, type MessageResolver } from 'vue-i18n'
import enMessages from './messages/en.json'

export type AppLocale = 'sl' | 'en'
export type DateFormat = 'compact' | 'short' | 'long' | 'dateTime'

const localeStorageKey = 'delohub.locale'
const supportedLocales: AppLocale[] = ['sl', 'en']

function escapeLinkedSyntax(value: string): string {
  return value.replaceAll('@', "{'@'}")
}

const slMessages = Object.fromEntries(
  Object.keys(enMessages).map((key) => [key, escapeLinkedSyntax(key)]),
)
const runtimeEnMessages = Object.fromEntries(
  Object.entries(enMessages).map(([key, value]) => [key, escapeLinkedSyntax(value)]),
)

function initialLocale(): AppLocale {
  const stored = window.localStorage.getItem(localeStorageKey)
  return supportedLocales.includes(stored as AppLocale) ? (stored as AppLocale) : 'sl'
}

const exactMessageResolver: MessageResolver = (messages, path) => {
  if (typeof messages !== 'object' || messages === null) return null
  if (!Object.prototype.hasOwnProperty.call(messages, path)) return null
  const value = (messages as Record<string, unknown>)[path]
  return typeof value === 'string' ? value : null
}

const startupLocale = initialLocale()
document.documentElement.lang = startupLocale

export const i18n = createI18n({
  legacy: false,
  globalInjection: true,
  locale: startupLocale,
  fallbackLocale: 'sl',
  missingWarn: false,
  fallbackWarn: false,
  messageResolver: exactMessageResolver,
  messages: {
    sl: slMessages,
    en: runtimeEnMessages,
  },
})

export function currentLocale(): AppLocale {
  return i18n.global.locale.value as AppLocale
}

export function setLocale(locale: AppLocale) {
  i18n.global.locale.value = locale
  window.localStorage.setItem(localeStorageKey, locale)
  document.documentElement.lang = locale
}

export function translate(key: string, parameters?: Record<string, string | number>): string {
  return parameters ? i18n.global.t(key, parameters) : i18n.global.t(key)
}

function intlLocale(): string {
  return currentLocale() === 'en' ? 'en-GB' : 'sl-SI'
}

export function formatDateValue(value: string | Date, format: DateFormat = 'short'): string {
  const date = value instanceof Date ? value : new Date(value)
  if (Number.isNaN(date.getTime())) return String(value)

  const options: Record<DateFormat, Intl.DateTimeFormatOptions> = {
    compact: { day: 'numeric', month: 'short' },
    short: { day: 'numeric', month: 'short', year: 'numeric' },
    long: { day: 'numeric', month: 'long', year: 'numeric' },
    dateTime: {
      day: 'numeric',
      month: 'short',
      year: 'numeric',
      hour: '2-digit',
      minute: '2-digit',
    },
  }

  return new Intl.DateTimeFormat(intlLocale(), options[format]).format(date)
}

export function formatNumberValue(value: number): string {
  return new Intl.NumberFormat(intlLocale()).format(value)
}

export function formatCurrencyValue(value: number, currency = 'EUR'): string {
  return new Intl.NumberFormat(intlLocale(), { style: 'currency', currency }).format(value)
}

export { localeStorageKey, supportedLocales }
