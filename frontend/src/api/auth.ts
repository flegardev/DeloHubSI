import { ApiError, apiBaseUrl, apiClient } from './client'
import { translate } from '@/i18n'
import type { ForgotPasswordPayload, ResetPasswordPayload } from '@/types/auth'

interface MessageResponse {
  message: string
}

function invalidVerificationUrl(): never {
  throw new ApiError(translate('Povezava za potrditev ni varna ali veljavna.'), 400)
}

function trustedVerificationUrl(value: string): URL {
  if (!value.trim() || value.length > 4096) return invalidVerificationUrl()

  let candidate: URL
  let apiBase: URL

  try {
    candidate = new URL(value, window.location.origin)
    apiBase = new URL(apiBaseUrl, window.location.origin)
  } catch {
    return invalidVerificationUrl()
  }

  const apiPath = apiBase.pathname.replace(/\/$/, '')
  const verificationPrefix = `${apiPath}/auth/email/verify/`
  const pathSuffix = candidate.pathname.slice(verificationPrefix.length)
  const [id, hash, extraSegment] = pathSuffix.split('/')
  const expires = candidate.searchParams.get('expires')
  const signature = candidate.searchParams.get('signature')

  if (
    candidate.origin !== apiBase.origin ||
    !candidate.pathname.startsWith(verificationPrefix) ||
    candidate.username ||
    candidate.password ||
    candidate.hash ||
    extraSegment !== undefined ||
    !/^\d+$/.test(id ?? '') ||
    !/^[a-f0-9]{40}$/i.test(hash ?? '') ||
    !/^\d+$/.test(expires ?? '') ||
    !/^[a-f0-9]{64}$/i.test(signature ?? '')
  ) {
    return invalidVerificationUrl()
  }

  return candidate
}

export const authApi = {
  requestPasswordReset(payload: ForgotPasswordPayload): Promise<MessageResponse> {
    return apiClient.post<MessageResponse>('/auth/forgot-password', payload)
  },

  resetPassword(payload: ResetPasswordPayload): Promise<MessageResponse> {
    return apiClient.post<MessageResponse>('/auth/reset-password', payload)
  },

  async verifyEmail(verificationUrl: string): Promise<MessageResponse> {
    const trustedUrl = trustedVerificationUrl(verificationUrl)
    return apiClient.getPublicUrl<MessageResponse>(trustedUrl.href)
  },

  resendVerification(): Promise<MessageResponse> {
    return apiClient.post<MessageResponse>('/auth/email/verification-notification')
  },
}
