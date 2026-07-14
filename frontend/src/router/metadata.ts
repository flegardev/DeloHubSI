import type { RouteLocationNormalizedLoaded } from 'vue-router'
import { currentLocale, translate } from '@/i18n'

const siteName = 'DeloHub SI'

interface DocumentMetadata {
  title: string
  description: string
  canonicalPath: string
  type?: 'website' | 'article'
}

function upsertMeta(
  selector: string,
  attribute: 'name' | 'property',
  key: string,
  content: string,
) {
  let element = document.head.querySelector<HTMLMetaElement>(selector)

  if (!element) {
    element = document.createElement('meta')
    element.setAttribute(attribute, key)
    document.head.append(element)
  }

  element.content = content
}

function upsertCanonical(url: string) {
  let element = document.head.querySelector<HTMLLinkElement>('link[rel="canonical"]')

  if (!element) {
    element = document.createElement('link')
    element.rel = 'canonical'
    document.head.append(element)
  }

  element.href = url
}

export function setDocumentMetadata({
  title,
  description,
  canonicalPath,
  type = 'website',
}: DocumentMetadata) {
  const fullTitle = title === siteName ? siteName : `${title} · ${siteName}`
  const canonicalUrl = new URL(canonicalPath, window.location.origin).href

  document.documentElement.lang = currentLocale()
  document.title = fullTitle
  upsertMeta('meta[name="description"]', 'name', 'description', description)
  upsertMeta('meta[property="og:title"]', 'property', 'og:title', fullTitle)
  upsertMeta('meta[property="og:description"]', 'property', 'og:description', description)
  upsertMeta('meta[property="og:type"]', 'property', 'og:type', type)
  upsertMeta('meta[property="og:url"]', 'property', 'og:url', canonicalUrl)
  upsertMeta('meta[property="og:site_name"]', 'property', 'og:site_name', siteName)
  upsertCanonical(canonicalUrl)
}

export function applyRouteMetadata(route: Pick<RouteLocationNormalizedLoaded, 'meta' | 'path'>) {
  setDocumentMetadata({
    title: translate(route.meta.title),
    description: translate(route.meta.description),
    canonicalPath: route.path,
  })
}

export function focusRouteContent() {
  const target =
    document.querySelector<HTMLElement>('#main-content h1') ??
    document.querySelector<HTMLElement>('#main-content')

  if (!target) return
  if (!target.hasAttribute('tabindex')) target.setAttribute('tabindex', '-1')
  target.focus({ preventScroll: true })
}
