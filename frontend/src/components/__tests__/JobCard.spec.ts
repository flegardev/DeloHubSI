import { createPinia, setActivePinia } from 'pinia'
import { flushPromises, mount } from '@vue/test-utils'
import { createMemoryHistory, createRouter } from 'vue-router'
import { nextTick } from 'vue'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import JobCard from '../JobCard.vue'
import { ApiError } from '@/api/client'
import { candidateDiscoveryApi } from '@/api/discovery'
import { useAuthStore } from '@/stores/auth'
import type { JobSummary } from '@/types/jobs'

const job: JobSummary = {
  id: 12,
  slug: 'vue-razvijalec-ljubljana',
  title: 'Vue razvijalec',
  type: 'career',
  location: 'Ljubljana',
  workplace: 'hybrid',
  compensation: '2.800–3.600 € bruto/mesec',
  published_at: '2026-07-12T10:00:00Z',
  featured: false,
  company: {
    id: 4,
    name: 'Dober produkt d.o.o.',
    logo_url: null,
    verified: true,
  },
  skills: ['Vue', 'TypeScript'],
}

function makeRouter() {
  return createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/jobs/:slug', name: 'job-detail', component: { template: '<div />' } },
      { path: '/login', component: { template: '<div />' } },
    ],
  })
}

describe('JobCard', () => {
  beforeEach(() => window.localStorage.clear())

  it('keeps the main job link and accessible save control as separate interactive elements', async () => {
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
    await router.push('/jobs/vue-razvijalec-ljubljana')
    await router.isReady()
    vi.spyOn(candidateDiscoveryApi, 'saveJob').mockResolvedValue()

    const wrapper = mount(JobCard, {
      props: { job },
      global: { plugins: [pinia, router] },
    })

    const link = wrapper.get('a[aria-label="Vue razvijalec pri Dober produkt d.o.o."]')
    const saveButton = wrapper.get('button[aria-label="Shrani Vue razvijalec"]')
    expect(link.find('button').exists()).toBe(false)
    expect(saveButton.element.closest('a')).toBeNull()
    expect(saveButton.classes()).toContain('!min-h-11')

    await saveButton.trigger('click')
    expect(saveButton.attributes('aria-pressed')).toBe('true')
    await flushPromises()
    expect(candidateDiscoveryApi.saveJob).toHaveBeenCalledWith('vue-razvijalec-ljubljana')

    let rejectUnsave: (reason: unknown) => void = () => undefined
    vi.spyOn(candidateDiscoveryApi, 'unsaveJob').mockImplementation(
      () =>
        new Promise<void>((_resolve, reject) => {
          rejectUnsave = reject
        }),
    )
    const toggleRequest = saveButton.trigger('click')
    await nextTick()
    expect(saveButton.attributes('aria-pressed')).toBe('false')
    rejectUnsave(new ApiError('Oglasa ni bilo mogoče odstraniti.', 503))
    await toggleRequest
    await flushPromises()
    expect(saveButton.attributes('aria-pressed')).toBe('true')
    expect(wrapper.text()).toContain('Oglasa ni bilo mogoče odstraniti.')
  })

  it('offers a guest login redirect without calling private discovery APIs', async () => {
    const pinia = createPinia()
    setActivePinia(pinia)
    useAuthStore().status = 'guest'
    const router = makeRouter()
    await router.push('/jobs/vue-razvijalec-ljubljana')
    await router.isReady()
    const saveSpy = vi.spyOn(candidateDiscoveryApi, 'saveJob')

    const wrapper = mount(JobCard, {
      props: { job },
      global: { plugins: [pinia, router] },
    })

    expect(
      wrapper.get('a[aria-label="Prijavite se, da shranite Vue razvijalec"]').attributes('href'),
    ).toContain('redirect=')
    expect(saveSpy).not.toHaveBeenCalled()
  })
})
