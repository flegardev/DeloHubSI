import { createPinia, setActivePinia } from 'pinia'
import { flushPromises, mount } from '@vue/test-utils'
import { createMemoryHistory, createRouter } from 'vue-router'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import JobListingPage from '../JobListingPage.vue'
import ListingAlertAction from '../jobs/ListingAlertAction.vue'
import { apiClient } from '@/api/client'
import { useAuthStore } from '@/stores/auth'
import type { JobSummary } from '@/types/jobs'

const job: JobSummary = {
  id: 12,
  slug: 'vue-razvijalec',
  title: 'Vue razvijalec',
  type: 'career',
  location: 'Ljubljana',
  workplace: 'hybrid',
  compensation: '3.000 € bruto',
  published_at: '2026-07-12T10:00:00Z',
  featured: false,
  company: { id: 2, name: 'Produkt d.o.o.', logo_url: null, verified: true },
  skills: ['Vue'],
}

function makeRouter() {
  return createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/career-jobs', component: { template: '<div />' } },
      { path: '/jobs/:slug', name: 'job-detail', component: { template: '<div />' } },
      { path: '/login', component: { template: '<div />' } },
    ],
  })
}

function mockListingRequests() {
  return vi.spyOn(apiClient, 'get').mockImplementation(async (path) => {
    if (path.startsWith('/jobs?')) {
      return {
        data: [job],
        meta: { current_page: 1, last_page: 1, per_page: 12, total: 1 },
        search: { backend: 'elasticsearch', suggestions: ['Vue razvijalec'] },
      }
    }
    if (path === '/categories') return { data: [{ id: 3, name: 'IT', slug: 'it' }] }
    if (path === '/locations') {
      return { data: [{ id: 7, name: 'Ljubljana', slug: 'ljubljana' }] }
    }
    if (path === '/skills') return { data: [{ id: 9, name: 'Vue', slug: 'vue' }] }
    if (path.startsWith('/candidate/saved-jobs/status?')) {
      return { data: { saved_job_ids: [12] } }
    }
    throw new Error(`Unexpected path: ${path}`)
  })
}

describe('JobListingPage candidate discovery', () => {
  beforeEach(() => window.localStorage.clear())

  it('batch-loads saved IDs after candidate auth and uses normalized location options', async () => {
    const pinia = createPinia()
    setActivePinia(pinia)
    const auth = useAuthStore()
    auth.user = {
      id: 8,
      name: 'Nina',
      email: 'nina@example.test',
      role: 'candidate',
      email_verified: true,
      locale: 'sl',
      processing_restricted_at: null,
      created_at: '2026-07-12T10:00:00Z',
    }
    auth.status = 'authenticated'
    const router = makeRouter()
    await router.push('/career-jobs')
    await router.isReady()
    const getSpy = mockListingRequests()

    const wrapper = mount(JobListingPage, {
      props: { kind: 'career' },
      global: { plugins: [pinia, router] },
    })
    await flushPromises()
    await flushPromises()

    expect(getSpy).toHaveBeenCalledWith('/candidate/saved-jobs/status?job_ids%5B%5D=12')
    expect(wrapper.get('select').text()).toContain('Ljubljana')
    expect(
      wrapper
        .get('button[aria-label="Odstrani Vue razvijalec iz shranjenih"]')
        .attributes('aria-pressed'),
    ).toBe('true')
    expect(wrapper.text()).toContain('Dnevno opozorilo za ta izbor')

    const alertAction = wrapper.findComponent(ListingAlertAction)
    expect(alertAction.props('payload').keywords).toBeNull()
    await wrapper.get('input[type="search"]').setValue('TypeScript')
    expect(alertAction.props('payload').keywords).toBeNull()
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(alertAction.props('payload').keywords).toBe('TypeScript')
  })

  it('does not request saved IDs for a guest', async () => {
    const pinia = createPinia()
    setActivePinia(pinia)
    useAuthStore().status = 'guest'
    const router = makeRouter()
    await router.push('/career-jobs')
    await router.isReady()
    const getSpy = mockListingRequests()

    const wrapper = mount(JobListingPage, {
      props: { kind: 'career' },
      global: { plugins: [pinia, router] },
    })
    await flushPromises()

    expect(getSpy.mock.calls.some(([path]) => String(path).includes('/candidate/'))).toBe(false)
    expect(wrapper.text()).toContain('Ste morda mislili:')
  })

  it('sends advanced search filters from the URL to the public jobs API', async () => {
    const pinia = createPinia()
    setActivePinia(pinia)
    useAuthStore().status = 'guest'
    const router = makeRouter()
    await router.push(
      '/career-jobs?skill=vue&featured=1&published_after=2026-01-01&published_before=2026-12-31&min_compensation=2000&max_compensation=4000&seniority=senior&contract=permanent&sort=compensation&direction=asc',
    )
    await router.isReady()
    const getSpy = mockListingRequests()

    const wrapper = mount(JobListingPage, {
      props: { kind: 'career' },
      global: { plugins: [pinia, router] },
    })
    await flushPromises()

    const requestPath = String(
      getSpy.mock.calls.find(([path]) => String(path).startsWith('/jobs?'))?.[0],
    )
    expect(requestPath).toContain('skill=vue')
    expect(requestPath).toContain('featured=1')
    expect(requestPath).toContain('published_after=2026-01-01')
    expect(requestPath).toContain('published_before=2026-12-31')
    expect(requestPath).toContain('min_compensation=2000')
    expect(requestPath).toContain('max_compensation=4000')
    expect(requestPath).toContain('seniority=senior')
    expect(requestPath).toContain('contract=permanent')
    expect(requestPath).toContain('sort=compensation')
    expect(requestPath).toContain('direction=asc')
    expect(wrapper.findComponent(ListingAlertAction).props('criteriaError')).toContain(
      'Opozorila podpirajo',
    )
  })

  it('blocks alert creation when a URL filter cannot map to a taxonomy ID', async () => {
    const pinia = createPinia()
    setActivePinia(pinia)
    const auth = useAuthStore()
    auth.user = {
      id: 8,
      name: 'Nina',
      email: 'nina@example.test',
      role: 'candidate',
      email_verified: true,
      locale: 'sl',
      processing_restricted_at: null,
      created_at: '2026-07-12T10:00:00Z',
    }
    auth.status = 'authenticated'
    const router = makeRouter()
    await router.push('/career-jobs?location=neznana-lokacija')
    await router.isReady()
    mockListingRequests()

    const wrapper = mount(JobListingPage, {
      props: { kind: 'career' },
      global: { plugins: [pinia, router] },
    })
    await flushPromises()
    await flushPromises()

    const alertAction = wrapper.findComponent(ListingAlertAction)
    expect(alertAction.props('criteriaError')).toContain('lokacije')
    expect(alertAction.get('button').attributes('disabled')).toBeDefined()
  })
})
