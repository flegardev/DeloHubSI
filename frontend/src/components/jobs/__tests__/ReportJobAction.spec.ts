import { createPinia, setActivePinia } from 'pinia'
import { flushPromises, mount } from '@vue/test-utils'
import { createMemoryHistory, createRouter } from 'vue-router'
import { describe, expect, it, vi } from 'vitest'
import ReportJobAction from '../ReportJobAction.vue'
import { reportsApi } from '@/api/operations'
import { useAuthStore } from '@/stores/auth'

describe('ReportJobAction', () => {
  it('submits a verified authenticated report and announces its reference', async () => {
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
      routes: [{ path: '/jobs/:slug', component: { template: '<div />' } }],
    })
    await router.push('/jobs/vue-razvijalec')
    await router.isReady()

    const createSpy = vi.spyOn(reportsApi, 'create').mockResolvedValue({
      id: 7,
      reference: 'REP-2026-0007',
      target_type: 'job',
      target_id: 33,
      category: 'fraud',
      details: 'Oglas zahteva plačilo pred razgovorom.',
      status: 'open',
      resolution_note: null,
      resolved_at: null,
      created_at: '2026-07-13T10:00:00Z',
    })

    const wrapper = mount(ReportJobAction, {
      props: { jobId: 33, jobTitle: 'Vue razvijalec' },
      global: { plugins: [pinia, router] },
    })

    await wrapper.get('button').trigger('click')
    await wrapper.get('select').setValue('fraud')
    await wrapper.get('textarea').setValue('Oglas zahteva plačilo pred razgovorom.')
    expect(wrapper.get('form > div').classes()).toContain('sm:flex-row')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(createSpy).toHaveBeenCalledWith({
      target_type: 'job',
      target_id: 33,
      category: 'fraud',
      details: 'Oglas zahteva plačilo pred razgovorom.',
    })
    expect(wrapper.get('[role="status"]').text()).toContain('REP-2026-0007')
    expect(wrapper.find('form').exists()).toBe(false)
  })
})
