import { beforeEach, describe, expect, it, vi } from 'vitest'
import { authApi } from '../auth'
import { apiClient } from '../client'

function signedUrl(origin = window.location.origin): string {
  return `${origin}/api/v1/auth/email/verify/17/${'a'.repeat(40)}?expires=1783900000&signature=${'b'.repeat(64)}`
}

describe('auth API verification boundary', () => {
  beforeEach(() => vi.restoreAllMocks())

  it('calls the exact trusted signed API URL without changing its query', async () => {
    const getPublicUrl = vi
      .spyOn(apiClient, 'getPublicUrl')
      .mockResolvedValue({ message: 'Email address verified.' })
    const url = signedUrl()

    await expect(authApi.verifyEmail(url)).resolves.toEqual({
      message: 'Email address verified.',
    })
    expect(getPublicUrl).toHaveBeenCalledWith(url)
  })

  it.each([
    ['external origin', signedUrl('https://hostile.example')],
    [
      'same-origin path outside the API',
      `${window.location.origin}/verify-email/17/${'a'.repeat(40)}?expires=1783900000&signature=${'b'.repeat(64)}`,
    ],
    [
      'unexpected API endpoint',
      `${window.location.origin}/api/v1/auth/me/17/${'a'.repeat(40)}?expires=1783900000&signature=${'b'.repeat(64)}`,
    ],
  ])('rejects a hostile %s before issuing a request', async (_label, url) => {
    const getPublicUrl = vi.spyOn(apiClient, 'getPublicUrl')

    await expect(authApi.verifyEmail(url)).rejects.toMatchObject({ status: 400 })
    expect(getPublicUrl).not.toHaveBeenCalled()
  })

  it('uses the authenticated resend endpoint', async () => {
    const post = vi
      .spyOn(apiClient, 'post')
      .mockResolvedValue({ message: 'Verification link sent.' })

    await authApi.resendVerification()

    expect(post).toHaveBeenCalledWith('/auth/email/verification-notification')
  })

  it('uses the public password-recovery endpoints with explicit payloads', async () => {
    const post = vi.spyOn(apiClient, 'post').mockResolvedValue({ message: 'ok' })

    await authApi.requestPasswordReset({ email: 'nina@example.test' })
    await authApi.resetPassword({
      email: 'nina@example.test',
      token: 'reset-token',
      password: 'NewPassword123!',
      password_confirmation: 'NewPassword123!',
    })

    expect(post).toHaveBeenNthCalledWith(1, '/auth/forgot-password', {
      email: 'nina@example.test',
    })
    expect(post).toHaveBeenNthCalledWith(2, '/auth/reset-password', {
      email: 'nina@example.test',
      token: 'reset-token',
      password: 'NewPassword123!',
      password_confirmation: 'NewPassword123!',
    })
  })
})
