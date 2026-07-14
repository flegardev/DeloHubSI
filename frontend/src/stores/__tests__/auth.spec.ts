import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { ApiError, apiClient, tokenStorageKey } from '@/api/client'
import { useAuthStore } from '../auth'
import type { AuthApiResponse, AuthUser } from '@/types/auth'

const authenticatedUser: AuthUser = {
  id: 1,
  name: 'Nina Novak',
  email: 'nina@example.test',
  role: 'candidate',
  email_verified: false,
  locale: 'sl',
  processing_restricted_at: null,
  created_at: '2026-07-12T12:00:00.000000Z',
}

const authenticatedResponse: AuthApiResponse = {
  data: {
    token: 'sanctum-token',
    user: authenticatedUser,
  },
}

describe('auth store', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    window.localStorage.clear()
  })

  it('persists only a token returned by the real login endpoint', async () => {
    vi.spyOn(apiClient, 'post').mockResolvedValue(authenticatedResponse)
    const auth = useAuthStore()

    const success = await auth.login({ email: 'nina@example.test', password: 'secret123' })

    expect(success).toBe(true)
    expect(auth.isAuthenticated).toBe(true)
    expect(auth.user?.name).toBe('Nina Novak')
    expect(window.localStorage.getItem(tokenStorageKey)).toBe('sanctum-token')
  })

  it('does not create a local session when the API rejects login', async () => {
    vi.spyOn(apiClient, 'post').mockRejectedValue(
      new ApiError('Napačni prijavni podatki.', 422, { email: ['Podatki niso pravilni.'] }),
    )
    const auth = useAuthStore()

    const success = await auth.login({ email: 'nina@example.test', password: 'wrong' })

    expect(success).toBe(false)
    expect(auth.isAuthenticated).toBe(false)
    expect(auth.errorMessage).toBe('Napačni prijavni podatki.')
    expect(auth.fieldErrors.email).toEqual(['Podatki niso pravilni.'])
    expect(window.localStorage.getItem(tokenStorageKey)).toBeNull()
  })

  it('restores the nested user returned by the backend me endpoint', async () => {
    window.localStorage.setItem(tokenStorageKey, 'existing-token')
    vi.spyOn(apiClient, 'get').mockResolvedValue({ data: { user: authenticatedUser } })
    const auth = useAuthStore()

    await auth.restoreSession()

    expect(auth.isAuthenticated).toBe(true)
    expect(auth.user).toEqual(authenticatedUser)
  })

  it('sends explicit policy acceptance versions during registration', async () => {
    const post = vi.spyOn(apiClient, 'post').mockResolvedValue(authenticatedResponse)
    const auth = useAuthStore()
    const payload = {
      name: 'Nina Novak',
      email: 'nina@example.test',
      password: 'Correct-Horse-2026!',
      password_confirmation: 'Correct-Horse-2026!',
      role: 'candidate' as const,
      terms_accepted: true,
      terms_version: '2026-07-13',
      privacy_version: '2026-07-13',
    }

    await expect(auth.register(payload)).resolves.toBe(true)

    expect(post).toHaveBeenCalledWith('/auth/register', payload)
  })
})
