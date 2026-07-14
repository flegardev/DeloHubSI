import { afterEach, describe, expect, it } from 'vitest'
import { applyRouteMetadata, focusRouteContent, setDocumentMetadata } from '../metadata'
import { setLocale } from '@/i18n'

describe('route metadata', () => {
  afterEach(() => {
    document.body.innerHTML = ''
    document.head
      .querySelectorAll('link[rel="canonical"], meta[property^="og:"]')
      .forEach((node) => node.remove())
  })

  it('sets localized title, description, canonical URL, and Open Graph metadata', () => {
    setDocumentMetadata({
      title: 'Študentska dela',
      description: 'Jasni pogoji študentskega dela.',
      canonicalPath: '/student-jobs?location=ljubljana',
    })

    expect(document.documentElement.lang).toBe('sl')
    expect(document.title).toBe('Študentska dela · DeloHub SI')
    expect(document.querySelector('meta[name="description"]')?.getAttribute('content')).toBe(
      'Jasni pogoji študentskega dela.',
    )
    expect(document.querySelector('meta[property="og:title"]')?.getAttribute('content')).toBe(
      'Študentska dela · DeloHub SI',
    )
    expect(document.querySelector('link[rel="canonical"]')?.getAttribute('href')).toBe(
      `${window.location.origin}/student-jobs?location=ljubljana`,
    )
  })

  it('moves focus to the main heading after a route change', () => {
    document.body.innerHTML = '<main id="main-content"><h1>Nova stran</h1></main>'

    focusRouteContent()

    const heading = document.querySelector('h1')
    expect(document.activeElement).toBe(heading)
    expect(heading?.getAttribute('tabindex')).toBe('-1')
  })

  it('applies English route metadata when English is active', () => {
    setLocale('en')

    applyRouteMetadata({
      path: '/student-jobs',
      meta: {
        title: 'Študentska dela',
        description: 'Poiščite študentsko delo z jasno urno postavko, urnikom in pogoji.',
      },
    })

    expect(document.documentElement.lang).toBe('en')
    expect(document.title).toBe('Student jobs · DeloHub SI')
    expect(document.querySelector('meta[name="description"]')?.getAttribute('content')).toBe(
      'Find student work with clear hourly pay, schedules, and conditions.',
    )
  })
})
