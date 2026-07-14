import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import { authApi } from '@/api/auth'
import ForgotPasswordView from '../ForgotPasswordView.vue'
import ResetPasswordView from '../ResetPasswordView.vue'

vi.mock('@/api/auth', () => ({
  authApi: {
    requestPasswordReset: vi.fn(),
    resetPassword: vi.fn(),
  },
}))

async function mountRoute(path: string, component: typeof ForgotPasswordView) {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/forgot-password', component: ForgotPasswordView },
      { path: '/reset-password', component: ResetPasswordView },
      { path: '/login', component: { template: '<div />' } },
    ],
  })
  await router.push(path)
  await router.isReady()
  const wrapper = mount(component, { global: { plugins: [router] } })
  await flushPromises()
  return wrapper
}

describe('password recovery views', () => {
  beforeEach(() => vi.resetAllMocks())

  it('shows the same safe success message after requesting a reset link', async () => {
    vi.mocked(authApi.requestPasswordReset).mockResolvedValue({ message: 'accepted' })
    const wrapper = await mountRoute('/forgot-password', ForgotPasswordView)

    await wrapper.get('#forgot-password-email').setValue('nina@example.test')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(authApi.requestPasswordReset).toHaveBeenCalledWith({ email: 'nina@example.test' })
    expect(wrapper.text()).toContain('Če račun s tem naslovom obstaja')
  })

  it('submits a reset token from the URL fragment and confirms token revocation', async () => {
    vi.mocked(authApi.resetPassword).mockResolvedValue({ message: 'reset' })
    const wrapper = await mountRoute(
      '/reset-password#token=reset-token&email=nina%40example.test',
      ResetPasswordView,
    )

    await wrapper.get('#reset-password').setValue('NewPassword123!')
    await wrapper.get('#reset-password-confirmation').setValue('NewPassword123!')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(authApi.resetPassword).toHaveBeenCalledWith({
      token: 'reset-token',
      email: 'nina@example.test',
      password: 'NewPassword123!',
      password_confirmation: 'NewPassword123!',
    })
    expect(wrapper.text()).toContain('Vse prejšnje dostopne žetone smo preklicali')
  })

  it('rejects an incomplete reset link before showing the form', async () => {
    const wrapper = await mountRoute('/reset-password#token=missing-email', ResetPasswordView)

    expect(wrapper.text()).toContain('Povezava ni veljavna')
    expect(wrapper.find('form').exists()).toBe(false)
    expect(authApi.resetPassword).not.toHaveBeenCalled()
  })
})
