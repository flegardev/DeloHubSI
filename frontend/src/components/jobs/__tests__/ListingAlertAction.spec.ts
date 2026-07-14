import { createPinia, setActivePinia } from 'pinia'
import { flushPromises, mount } from '@vue/test-utils'
import { createMemoryHistory, createRouter } from 'vue-router'
import { describe, expect, it, vi } from 'vitest'
import ListingAlertAction from '../ListingAlertAction.vue'
import { candidateDiscoveryApi } from '@/api/discovery'
import { useAuthStore } from '@/stores/auth'
import type { JobAlert } from '@/types/discovery'

const createdAlert: JobAlert = {
  id: 5,
  name: 'Karierne zaposlitve · Vue',
  keywords: 'Vue',
  job_type: 'career',
  workplace: null,
  category_id: null,
  location_id: null,
  category: null,
  location: null,
  frequency: 'daily',
  is_active: true,
  last_checked_at: null,
  next_run_at: null,
  last_sent_at: null,
  last_match_count: 0,
  created_at: '2026-07-13T08:00:00Z',
  updated_at: '2026-07-13T08:00:00Z',
}

describe('ListingAlertAction', () => {
  it('prevents duplicate creation and resets success when account or filters change', async () => {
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
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [{ path: '/career-jobs', component: { template: '<div />' } }],
    })
    await router.push('/career-jobs')
    await router.isReady()
    const createSpy = vi
      .spyOn(candidateDiscoveryApi, 'createJobAlert')
      .mockResolvedValue(createdAlert)

    const wrapper = mount(ListingAlertAction, {
      props: {
        payload: {
          name: 'Karierne zaposlitve · Vue',
          keywords: 'Vue',
          job_type: 'career',
          workplace: null,
          category_id: null,
          location_id: null,
        },
      },
      global: { plugins: [pinia, router] },
    })

    await wrapper.get('button').trigger('click')
    await flushPromises()
    expect(createSpy).toHaveBeenCalledTimes(1)
    expect(wrapper.get('button').attributes('disabled')).toBeDefined()
    expect(wrapper.text()).toContain('Dnevno opozorilo ustvarjeno')

    auth.user = {
      ...auth.user!,
      id: 9,
      email: 'druga@example.test',
    }
    await flushPromises()
    expect(wrapper.get('button').attributes('disabled')).toBeUndefined()
    expect(wrapper.text()).not.toContain('Dnevno opozorilo je ustvarjeno.')

    await wrapper.setProps({
      payload: {
        name: 'Karierne zaposlitve · TypeScript',
        keywords: 'TypeScript',
        job_type: 'career',
        workplace: null,
        category_id: null,
        location_id: null,
      },
    })

    expect(wrapper.get('button').attributes('disabled')).toBeUndefined()
    expect(wrapper.text()).toContain('Dnevno opozorilo za ta izbor')
    expect(wrapper.text()).not.toContain('Dnevno opozorilo je ustvarjeno.')
  })

  it('blocks creation when normalized filter criteria are unavailable', async () => {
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
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [{ path: '/career-jobs', component: { template: '<div />' } }],
    })
    await router.push('/career-jobs')
    await router.isReady()
    const createSpy = vi.spyOn(candidateDiscoveryApi, 'createJobAlert')

    const wrapper = mount(ListingAlertAction, {
      props: {
        payload: {
          name: 'Karierne zaposlitve',
          keywords: null,
          job_type: 'career',
          workplace: null,
          category_id: null,
          location_id: null,
        },
        criteriaError: 'Filtrov ni mogoče naložiti.',
      },
      global: { plugins: [pinia, router] },
    })

    expect(wrapper.get('button').attributes('disabled')).toBeDefined()
    expect(wrapper.text()).toContain('Filtrov ni mogoče naložiti.')
    await wrapper.get('button').trigger('click')
    expect(createSpy).not.toHaveBeenCalled()
  })
})
