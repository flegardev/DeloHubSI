import { flushPromises, mount } from '@vue/test-utils'
import { createMemoryHistory, createRouter } from 'vue-router'
import { createPinia, setActivePinia } from 'pinia'
import { describe, expect, it, vi } from 'vitest'
import JobDetailView from '../JobDetailView.vue'
import { candidateDiscoveryApi } from '@/api/discovery'
import { jobsApi } from '@/api/jobs'
import { useAuthStore } from '@/stores/auth'
import type { JobDetail } from '@/types/jobs'

const job: JobDetail = {
  id: 24,
  slug: 'produktni-oblikovalec',
  title: 'Produktni oblikovalec',
  type: 'career',
  description: 'Skrbite za razumljive in dostopne uporabniške izkušnje.',
  category: { id: 2, name: 'Oblikovanje', slug: 'oblikovanje' },
  location: 'Ljubljana',
  workplace: 'hybrid',
  compensation: 'Od 2.600 € bruto/mesec',
  published_at: '2026-07-12T10:00:00Z',
  featured: false,
  company: { id: 7, name: 'Produktni studio', logo_url: null, verified: true },
  skills: ['Figma', 'Raziskave'],
  details: {
    salary_min: 2600,
    salary_max: null,
    salary_basis: 'monthly',
    employment_type: 'full_time',
    contract_type: 'permanent',
    seniority_level: 'mid',
    experience_years: 3,
    benefits: ['Prilagodljiv urnik'],
    probation_months: 3,
    application_deadline: '2026-08-20',
  },
}

describe('JobDetailView', () => {
  it('loads a public job by slug and renders structured details', async () => {
    vi.spyOn(jobsApi, 'getDetail').mockResolvedValue(job)
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [{ path: '/jobs/:slug', component: JobDetailView }],
    })
    await router.push('/jobs/produktni-oblikovalec')
    await router.isReady()

    const wrapper = mount(JobDetailView, { global: { plugins: [createPinia(), router] } })
    await flushPromises()

    expect(jobsApi.getDetail).toHaveBeenCalledWith('produktni-oblikovalec', expect.any(Object))
    expect(wrapper.get('h1').text()).toBe('Produktni oblikovalec')
    expect(wrapper.text()).toContain('Skrbite za razumljive in dostopne uporabniške izkušnje.')
    expect(wrapper.text()).toContain('Prilagodljiv urnik')
  })

  it('checks and renders the candidate saved state on the detail page', async () => {
    vi.spyOn(jobsApi, 'getDetail').mockResolvedValue(job)
    const statusSpy = vi.spyOn(candidateDiscoveryApi, 'getSavedJobIds').mockResolvedValue([24])
    const pinia = createPinia()
    setActivePinia(pinia)
    const auth = useAuthStore()
    auth.user = {
      id: 11,
      name: 'Nina Novak',
      email: 'nina@example.test',
      role: 'candidate',
      email_verified: true,
      locale: 'sl',
      processing_restricted_at: null,
      created_at: '2026-07-12T10:00:00Z',
    }
    auth.status = 'authenticated'
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/jobs/:slug', component: JobDetailView },
        { path: '/login', component: { template: '<div />' } },
      ],
    })
    await router.push('/jobs/produktni-oblikovalec')
    await router.isReady()

    const wrapper = mount(JobDetailView, { global: { plugins: [pinia, router] } })
    await flushPromises()

    expect(statusSpy).toHaveBeenCalledWith([24])
    expect(
      wrapper
        .get('button[aria-label="Odstrani Produktni oblikovalec iz shranjenih"]')
        .attributes('aria-pressed'),
    ).toBe('true')
    expect(wrapper.text()).toContain('Shranjeno')
  })
})
