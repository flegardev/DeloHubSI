import { flushPromises, mount, RouterLinkStub } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { ApiError } from '@/api/client'
import { useAuthStore } from '@/stores/auth'
import CompanyInvitationView from '../CompanyInvitationView.vue'
import type { AuthUser } from '@/types/auth'

const apiMocks = vi.hoisted(() => ({ preview: vi.fn(), accept: vi.fn() }))
vi.mock('@/api/employer', () => ({ companyInvitationApi: apiMocks }))

const preview = {
  company: { id: 9, name: 'Studio Primer' },
  email_hint: 'm***@example.com',
  role: 'manager' as const,
  status: 'pending' as const,
  expires_at: '2026-07-20T10:00:00Z',
}

function user(overrides: Partial<AuthUser> = {}): AuthUser {
  return {
    id: 4,
    name: 'Maja Kovač',
    email: 'maja@example.com',
    role: 'employer',
    email_verified: true,
    locale: 'sl',
    processing_restricted_at: null,
    created_at: '2026-07-01T10:00:00Z',
    ...overrides,
  }
}

function mountView() {
  return mount(CompanyInvitationView, {
    global: {
      plugins: [setActivePinia(createPinia())],
      stubs: { RouterLink: RouterLinkStub },
    },
  })
}

function setAuthenticated(authUser: AuthUser) {
  const auth = useAuthStore()
  auth.user = authUser
  auth.status = 'authenticated'
}

describe('CompanyInvitationView', () => {
  beforeEach(() => {
    vi.resetAllMocks()
    window.localStorage.clear()
    window.sessionStorage.clear()
    window.history.replaceState({}, '', '/company-invitation#token=secret-token')
    apiMocks.preview.mockResolvedValue(preview)
  })

  it('moves the fragment token to session storage and offers token-free guest auth redirects', async () => {
    const wrapper = mountView()
    useAuthStore().status = 'guest'
    await flushPromises()

    expect(window.location.hash).toBe('')
    expect(window.sessionStorage.getItem('delohub.company-invitation-token')).toBe('secret-token')
    expect(apiMocks.preview).toHaveBeenCalledWith('secret-token')
    expect(wrapper.text()).toContain('Prijavite se kot delodajalec')
    expect(wrapper.text()).toContain('Ustvari delodajalski račun')

    const destinations = wrapper.findAllComponents(RouterLinkStub).map((link) => link.props('to'))
    expect(destinations).toContainEqual({
      path: '/login',
      query: { redirect: '/company-invitation' },
    })
    expect(destinations).toContainEqual({
      path: '/register',
      query: { role: 'employer', redirect: '/company-invitation' },
    })
  })

  it('blocks candidate and unverified employer accounts with explicit guidance', async () => {
    let wrapper = mountView()
    setAuthenticated(user({ role: 'candidate' }))
    await flushPromises()

    expect(wrapper.text()).toContain('Potreben je delodajalski račun')
    expect(wrapper.text()).toContain('kandidat')
    wrapper.unmount()

    window.history.replaceState({}, '', '/company-invitation#token=secret-token')
    wrapper = mountView()
    setAuthenticated(user({ email_verified: false }))
    await flushPromises()

    expect(wrapper.text()).toContain('Najprej potrdite e-poštni naslov')
    expect(wrapper.text()).not.toContain('Sprejmi povabilo')
  })

  it('shows accepting state, clears the token, and confirms success', async () => {
    const acceptance = {
      id: 22,
      email: 'maja@example.com',
      role: 'manager' as const,
      status: 'accepted' as const,
      expires_at: '2026-07-20T10:00:00Z',
      accepted_at: '2026-07-13T12:00:00Z',
      revoked_at: null,
      created_at: '2026-07-13T10:00:00Z',
      company: { id: 9, name: 'Studio Primer', logo_url: null, verified: true },
    }
    let resolveAcceptance: ((value: typeof acceptance) => void) | undefined
    apiMocks.accept.mockImplementation(
      () =>
        new Promise((resolve) => {
          resolveAcceptance = resolve
        }),
    )

    const wrapper = mountView()
    setAuthenticated(user())
    await flushPromises()

    const acceptButton = wrapper
      .findAll('button')
      .find((button) => button.text() === 'Sprejmi povabilo')
    await acceptButton!.trigger('click')
    expect(wrapper.text()).toContain('Sprejemanje ...')

    resolveAcceptance!(acceptance)
    await flushPromises()

    expect(apiMocks.accept).toHaveBeenCalledWith('secret-token')
    expect(window.sessionStorage.getItem('delohub.company-invitation-token')).toBeNull()
    expect(wrapper.text()).toContain('Dobrodošli v ekipi')
  })

  it('refreshes a 422 acceptance into a terminal preview and clears the token', async () => {
    apiMocks.preview
      .mockResolvedValueOnce(preview)
      .mockResolvedValueOnce({ ...preview, status: 'expired' })
    apiMocks.accept.mockRejectedValue(new ApiError('Povabilo je medtem poteklo.', 422))
    const wrapper = mountView()
    setAuthenticated(user())
    await flushPromises()

    const acceptButton = wrapper
      .findAll('button')
      .find((button) => button.text() === 'Sprejmi povabilo')
    await acceptButton!.trigger('click')
    await flushPromises()

    expect(apiMocks.preview).toHaveBeenCalledTimes(2)
    expect(wrapper.text()).toContain('Povabilo je poteklo')
    expect(window.sessionStorage.getItem('delohub.company-invitation-token')).toBeNull()
  })

  it('keeps a useful preview retry when a 422 refresh fails', async () => {
    apiMocks.preview
      .mockResolvedValueOnce(preview)
      .mockRejectedValueOnce(new ApiError('Osvežitev ni uspela.', 503))
    apiMocks.accept.mockRejectedValue(new ApiError('Povabilo ni več na voljo.', 422))
    const wrapper = mountView()
    setAuthenticated(user())
    await flushPromises()

    const acceptButton = wrapper
      .findAll('button')
      .find((button) => button.text() === 'Sprejmi povabilo')
    await acceptButton!.trigger('click')
    await flushPromises()

    expect(wrapper.text()).toContain('Osvežitev ni uspela.')
    expect(wrapper.text()).toContain('Preveri stanje povabila')
    expect(window.sessionStorage.getItem('delohub.company-invitation-token')).toBe('secret-token')
  })

  it('renders terminal invitation states without an accept action', async () => {
    apiMocks.preview.mockResolvedValue({ ...preview, status: 'expired' })
    const wrapper = mountView()
    useAuthStore().status = 'guest'
    await flushPromises()

    expect(wrapper.text()).toContain('Povabilo je poteklo')
    expect(wrapper.text()).not.toContain('Sprejmi povabilo')
    expect(window.sessionStorage.getItem('delohub.company-invitation-token')).toBeNull()
  })

  it('forgets invalid preview tokens but keeps transient failures retryable', async () => {
    apiMocks.preview.mockRejectedValue(new ApiError('Povabilo ne obstaja.', 410))
    const wrapper = mountView()
    useAuthStore().status = 'guest'
    await flushPromises()

    expect(wrapper.text()).toContain('Povabilo ne obstaja.')
    expect(window.sessionStorage.getItem('delohub.company-invitation-token')).toBeNull()
    wrapper.unmount()

    window.history.replaceState({}, '', '/company-invitation#token=retry-token')
    apiMocks.preview.mockRejectedValue(new ApiError('Storitev ni dosegljiva.', 503))
    const retryWrapper = mountView()
    useAuthStore().status = 'guest'
    await flushPromises()

    expect(retryWrapper.text()).toContain('Storitev ni dosegljiva.')
    expect(window.sessionStorage.getItem('delohub.company-invitation-token')).toBe('retry-token')
  })
})
