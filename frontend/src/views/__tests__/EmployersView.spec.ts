import { createPinia, setActivePinia } from 'pinia'
import { shallowMount } from '@vue/test-utils'
import { beforeEach, describe, expect, it } from 'vitest'
import EmployersView from '../EmployersView.vue'
import { useAuthStore } from '@/stores/auth'
import type { AuthUser } from '@/types/auth'

const baseUser: AuthUser = {
  id: 9,
  name: 'Maja Kralj',
  email: 'maja@example.test',
  role: 'employer',
  email_verified: true,
  locale: 'sl',
  processing_restricted_at: null,
  created_at: '2026-07-12T10:00:00Z',
}

describe('EmployersView', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
  })

  it('shows the API-backed workspace to an authenticated employer', () => {
    const auth = useAuthStore()
    auth.user = baseUser
    auth.status = 'authenticated'

    const wrapper = shallowMount(EmployersView)

    expect(wrapper.findComponent({ name: 'EmployerDashboard' }).exists()).toBe(true)
    expect(wrapper.findComponent({ name: 'EmployerMarketing' }).exists()).toBe(false)
  })

  it('keeps the marketing experience for a candidate', () => {
    const auth = useAuthStore()
    auth.user = { ...baseUser, role: 'candidate' }
    auth.status = 'authenticated'

    const wrapper = shallowMount(EmployersView)

    expect(wrapper.findComponent({ name: 'EmployerDashboard' }).exists()).toBe(false)
    expect(wrapper.findComponent({ name: 'EmployerMarketing' }).exists()).toBe(true)
  })
})
