import { flushPromises, mount } from '@vue/test-utils'
import { createPinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import { authApi } from '@/api/auth'
import { useAuthStore } from '@/stores/auth'
import VerifyEmailView from '../VerifyEmailView.vue'
import type { AuthUser } from '@/types/auth'

vi.mock('@/api/auth', () => ({
  authApi: {
    verifyEmail: vi.fn(),
    resendVerification: vi.fn(),
  },
}))

const unverifiedUser: AuthUser = {
  id: 5,
  name: 'Nina Novak',
  email: 'nina@example.test',
  role: 'candidate',
  email_verified: false,
  locale: 'sl',
  processing_restricted_at: null,
  created_at: '2026-07-13T10:00:00Z',
}

function signedUrl(): string {
  return `${window.location.origin}/api/v1/auth/email/verify/5/${'a'.repeat(40)}?expires=1783900000&signature=${'b'.repeat(64)}`
}

async function mountView(query: Record<string, string> = {}) {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/verify-email', name: 'verify-email', component: VerifyEmailView },
      { path: '/login', component: { template: '<div />' } },
      { path: '/candidate', component: { template: '<div />' } },
    ],
  })
  const pinia = createPinia()
  await router.push({ path: '/verify-email', query })
  await router.isReady()
  const wrapper = mount(VerifyEmailView, { global: { plugins: [pinia, router] } })
  await flushPromises()
  return { pinia, wrapper }
}

describe('VerifyEmailView', () => {
  beforeEach(() => vi.resetAllMocks())

  it('verifies the wrapped signed URL and shows a safe guest success path', async () => {
    vi.mocked(authApi.verifyEmail).mockResolvedValue({ message: 'Email address verified.' })
    const url = signedUrl()
    const { wrapper } = await mountView({ verification_url: url })

    expect(authApi.verifyEmail).toHaveBeenCalledWith(url)
    expect(wrapper.text()).toContain('E-poštni naslov je potrjen')
    expect(wrapper.text()).toContain('Prijava')
  })

  it('resends a verification message for an authenticated unverified account', async () => {
    vi.mocked(authApi.resendVerification).mockResolvedValue({
      message: 'Verification link sent.',
    })
    const { pinia, wrapper } = await mountView()
    const auth = useAuthStore(pinia)
    auth.user = unverifiedUser
    auth.status = 'authenticated'
    await flushPromises()

    await wrapper.get('button').trigger('click')
    await flushPromises()

    expect(authApi.resendVerification).toHaveBeenCalledOnce()
    expect(wrapper.text()).toContain('Nova povezava je poslana')
  })

  it('keeps a login recovery path when verification fails for a guest', async () => {
    vi.mocked(authApi.verifyEmail).mockRejectedValue(new Error('unavailable'))
    const { wrapper } = await mountView({ verification_url: signedUrl() })

    expect(wrapper.text()).toContain('Povezave ni bilo mogoče potrditi')
    expect(wrapper.text()).toContain('Za novo povezavo se prijavite')
  })
})
