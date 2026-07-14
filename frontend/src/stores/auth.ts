import { computed, ref } from 'vue'
import { defineStore } from 'pinia'
import { ApiError, apiClient, tokenStorageKey } from '@/api/client'
import type {
  AuthApiResponse,
  AuthResult,
  AuthUser,
  LoginCredentials,
  RegisterPayload,
  UserApiResponse,
} from '@/types/auth'
import type { FieldErrors } from '@/types/api'
import { translate } from '@/i18n'

type AuthStatus = 'idle' | 'loading' | 'authenticated' | 'guest'

function unwrapAuthResponse(response: AuthApiResponse): AuthResult {
  return 'data' in response ? response.data : response
}

function unwrapUserResponse(response: UserApiResponse): AuthUser {
  if (!('data' in response)) return response
  return 'user' in response.data ? response.data.user : response.data
}

export const useAuthStore = defineStore('auth', () => {
  const user = ref<AuthUser | null>(null)
  const token = ref<string | null>(window.localStorage.getItem(tokenStorageKey))
  const status = ref<AuthStatus>('idle')
  const errorMessage = ref('')
  const fieldErrors = ref<FieldErrors>({})

  const isAuthenticated = computed(() => status.value === 'authenticated' && user.value !== null)
  const isLoading = computed(() => status.value === 'loading')

  function clearErrors() {
    errorMessage.value = ''
    fieldErrors.value = {}
  }

  function persistSession(result: AuthResult) {
    user.value = result.user
    token.value = result.token
    window.localStorage.setItem(tokenStorageKey, result.token)
    status.value = 'authenticated'
  }

  function clearSession() {
    user.value = null
    token.value = null
    window.localStorage.removeItem(tokenStorageKey)
    status.value = 'guest'
  }

  function setProcessingRestrictedAt(value: string | null) {
    if (user.value) user.value = { ...user.value, processing_restricted_at: value }
  }

  function captureError(error: unknown) {
    if (error instanceof ApiError) {
      errorMessage.value = error.message
      fieldErrors.value = error.errors
      return
    }
    errorMessage.value = translate('Prišlo je do nepričakovane napake.')
  }

  async function restoreSession() {
    if (!token.value) {
      status.value = 'guest'
      return
    }

    status.value = 'loading'
    try {
      user.value = unwrapUserResponse(await apiClient.get<UserApiResponse>('/auth/me'))
      status.value = 'authenticated'
    } catch (error) {
      if (error instanceof ApiError && [401, 403].includes(error.status)) {
        clearSession()
        return
      }

      user.value = null
      status.value = 'guest'
    }
  }

  async function login(credentials: LoginCredentials): Promise<boolean> {
    clearErrors()
    status.value = 'loading'
    try {
      const response = await apiClient.post<AuthApiResponse>('/auth/login', credentials)
      persistSession(unwrapAuthResponse(response))
      return true
    } catch (error) {
      clearSession()
      captureError(error)
      return false
    }
  }

  async function register(payload: RegisterPayload): Promise<boolean> {
    clearErrors()
    status.value = 'loading'
    try {
      const response = await apiClient.post<AuthApiResponse>('/auth/register', payload)
      persistSession(unwrapAuthResponse(response))
      return true
    } catch (error) {
      clearSession()
      captureError(error)
      return false
    }
  }

  async function logout() {
    clearErrors()
    try {
      if (token.value) await apiClient.post('/auth/logout')
    } finally {
      clearSession()
    }
  }

  return {
    user,
    token,
    status,
    errorMessage,
    fieldErrors,
    isAuthenticated,
    isLoading,
    clearErrors,
    clearSession,
    setProcessingRestrictedAt,
    restoreSession,
    login,
    register,
    logout,
  }
})
