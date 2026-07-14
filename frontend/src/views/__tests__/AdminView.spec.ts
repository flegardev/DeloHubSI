import { createPinia, setActivePinia } from 'pinia'
import { shallowMount } from '@vue/test-utils'
import { beforeEach, describe, expect, it } from 'vitest'
import AdminView from '../AdminView.vue'
import { useAuthStore } from '@/stores/auth'
import type { AuthUser, UserRole } from '@/types/auth'

const admin: AuthUser = {
  id: 1,
  name: 'Skrbnica Sistema',
  email: 'admin@example.test',
  role: 'admin',
  email_verified: true,
  locale: 'sl',
  processing_restricted_at: null,
  created_at: '2026-07-13T08:00:00Z',
}

describe('AdminView access boundary', () => {
  beforeEach(() => setActivePinia(createPinia()))

  it('mounts the data-backed dashboard only for an admin', () => {
    const auth = useAuthStore()
    auth.user = admin
    auth.status = 'authenticated'

    const wrapper = shallowMount(AdminView)

    expect(wrapper.findComponent({ name: 'AdminDashboard' }).exists()).toBe(true)
  })

  it.each<UserRole>(['candidate', 'employer'])('keeps admin data hidden from a %s', (role) => {
    const auth = useAuthStore()
    auth.user = { ...admin, role }
    auth.status = 'authenticated'

    const wrapper = shallowMount(AdminView)

    expect(wrapper.findComponent({ name: 'AdminDashboard' }).exists()).toBe(false)
    expect(wrapper.text()).toContain('samo za skrbnike')
  })

  it('keeps admin data hidden from a guest', () => {
    const auth = useAuthStore()
    auth.status = 'guest'

    const wrapper = shallowMount(AdminView)

    expect(wrapper.findComponent({ name: 'AdminDashboard' }).exists()).toBe(false)
    expect(wrapper.text()).toContain('Prijava je obvezna')
  })
})
