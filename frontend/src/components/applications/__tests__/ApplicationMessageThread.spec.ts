import { createPinia, setActivePinia } from 'pinia'
import { flushPromises, mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import ApplicationMessageThread from '../ApplicationMessageThread.vue'
import { applicationMessagesApi } from '@/api/operations'
import { useAuthStore } from '@/stores/auth'

function authenticatedPinia() {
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
  return pinia
}

describe('ApplicationMessageThread', () => {
  it('loads an accessible thread and sends a trimmed message for an active application', async () => {
    const pinia = authenticatedPinia()
    const getSpy = vi.spyOn(applicationMessagesApi, 'get').mockResolvedValue({
      data: [
        {
          id: 1,
          body: 'Vabljeni na naslednji korak.',
          sender: { id: 20, name: 'Ana', role: 'employer' },
          read_at: null,
          created_at: '2026-07-13T09:00:00Z',
        },
      ],
      meta: {
        current_page: 1,
        last_page: 1,
        per_page: 50,
        total: 1,
      },
    })
    const sendSpy = vi.spyOn(applicationMessagesApi, 'send').mockResolvedValue({
      id: 2,
      body: 'Hvala, termin mi ustreza.',
      sender: { id: 8, name: 'Nina', role: 'candidate' },
      read_at: null,
      created_at: '2026-07-13T10:00:00Z',
    })

    const wrapper = mount(ApplicationMessageThread, {
      props: { applicationId: 31, status: 'interview' },
      global: { plugins: [pinia] },
    })
    await flushPromises()

    expect(getSpy).toHaveBeenCalledWith(31, 1)
    expect(wrapper.get('[role="log"]').attributes('aria-live')).toBe('polite')
    expect(wrapper.text()).toContain('Vabljeni na naslednji korak.')
    expect(wrapper.find('article > div').classes()).toContain('sm:max-w-[75%]')

    await wrapper.get('textarea').setValue('  Hvala, termin mi ustreza.  ')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(sendSpy).toHaveBeenCalledWith(31, 'Hvala, termin mi ustreza.')
    expect(wrapper.text()).toContain('Hvala, termin mi ustreza.')
    expect(wrapper.get('textarea').element.value).toBe('')
  })

  it('keeps completed application threads read-only', async () => {
    const pinia = authenticatedPinia()
    vi.spyOn(applicationMessagesApi, 'get').mockResolvedValue({ data: [] })
    const sendSpy = vi.spyOn(applicationMessagesApi, 'send')

    const wrapper = mount(ApplicationMessageThread, {
      props: { applicationId: 44, status: 'hired' },
      global: { plugins: [pinia] },
    })
    await flushPromises()

    expect(wrapper.find('form').exists()).toBe(false)
    expect(wrapper.text()).toContain('Pogovor je zaključen')
    expect(wrapper.text()).toContain('Nova sporočila so omogočena samo pri aktivnih prijavah.')
    expect(sendSpy).not.toHaveBeenCalled()
  })
})
