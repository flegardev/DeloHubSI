import { createPinia, setActivePinia } from 'pinia'
import { shallowMount } from '@vue/test-utils'
import { beforeEach, describe, expect, it } from 'vitest'
import CandidateView from '../CandidateView.vue'
import { useAuthStore } from '@/stores/auth'
import type { AuthUser } from '@/types/auth'

const candidate: AuthUser = {
  id: 11,
  name: 'Nina Novak',
  email: 'nina@example.test',
  role: 'candidate',
  email_verified: true,
  locale: 'sl',
  processing_restricted_at: null,
  created_at: '2026-07-12T10:00:00Z',
}

describe('CandidateView', () => {
  beforeEach(() => setActivePinia(createPinia()))

  it('renders the private dashboard for a candidate', () => {
    const auth = useAuthStore()
    auth.user = candidate
    auth.status = 'authenticated'

    const wrapper = shallowMount(CandidateView)

    const dashboard = wrapper.findComponent({ name: 'CandidateDashboard' })
    expect(dashboard.exists()).toBe(true)
    expect(dashboard.props('emailVerified')).toBe(true)
  })

  it('does not expose the dashboard to an employer', () => {
    const auth = useAuthStore()
    auth.user = { ...candidate, role: 'employer' }
    auth.status = 'authenticated'

    const wrapper = shallowMount(CandidateView)

    expect(wrapper.findComponent({ name: 'CandidateDashboard' }).exists()).toBe(false)
    expect(wrapper.text()).toContain('namenjen kandidatom')
  })
})
