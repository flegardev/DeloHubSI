import { createPinia, setActivePinia } from 'pinia'
import { mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it } from 'vitest'
import AdminView from '../AdminView.vue'
import CandidateView from '../CandidateView.vue'
import EmployersView from '../EmployersView.vue'
import PrivacyView from '../PrivacyView.vue'
import { useAuthStore } from '@/stores/auth'
import { setLocale } from '@/i18n'

const global = {
  stubs: {
    RouterLink: { template: '<a><slot /></a>' },
  },
}

describe('localized role surfaces', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    useAuthStore().status = 'guest'
    setLocale('en')
  })

  it('renders the candidate entry surface in English', () => {
    expect(mount(CandidateView, { global }).text()).toContain('Sign in for secure access')
  })

  it('renders the employer entry surface in English', () => {
    expect(mount(EmployersView, { global }).text()).toContain('DeloHub for employers')
  })

  it('renders the admin entry surface in English', () => {
    expect(mount(AdminView, { global }).text()).toContain('Sign-in required')
  })

  it('describes the implemented privacy controls in English', () => {
    const text = mount(PrivacyView, { global }).text()

    expect(text).toContain('Verified candidates can download a structured export')
    expect(text).toContain('scanned with a real ClamAV INSTREAM check')
    expect(text).not.toContain('does not yet provide complete self-service export')
  })
})
