import type { FieldErrors, LaravelErrorPayload } from '@/types/api'
import { translate } from '@/i18n'

const apiBaseUrl = (import.meta.env.VITE_API_BASE_URL || '/api/v1').replace(/\/$/, '')
const tokenStorageKey = 'delohub.auth-token'
const requestTimeoutMs = 12_000

export class ApiError extends Error {
  readonly status: number
  readonly errors: FieldErrors

  constructor(message: string, status: number, errors: FieldErrors = {}) {
    super(message)
    this.name = 'ApiError'
    this.status = status
    this.errors = errors
  }
}

function getStoredToken(): string | null {
  if (typeof window === 'undefined') return null
  return window.localStorage.getItem(tokenStorageKey)
}

async function parseResponse(response: Response): Promise<unknown> {
  if (response.status === 204) return null

  const contentType = response.headers.get('content-type') ?? ''
  if (!contentType.includes('application/json')) return null

  return response.json()
}

async function requestUrl<T>(
  url: string,
  options: RequestInit = {},
  authenticated = true,
): Promise<T> {
  const controller = new AbortController()
  const abortFromCaller = () => controller.abort()
  options.signal?.addEventListener('abort', abortFromCaller, { once: true })
  const timeoutId = window.setTimeout(() => controller.abort(), requestTimeoutMs)
  const headers = new Headers(options.headers)
  const token = authenticated ? getStoredToken() : null

  headers.set('Accept', 'application/json')
  if (options.body && !(options.body instanceof FormData)) {
    headers.set('Content-Type', 'application/json')
  }
  if (token) headers.set('Authorization', `Bearer ${token}`)

  try {
    const response = await fetch(url, {
      ...options,
      headers,
      credentials: authenticated ? 'include' : 'omit',
      signal: controller.signal,
    })
    const payload = await parseResponse(response)

    if (!response.ok) {
      const errorPayload = (payload ?? {}) as LaravelErrorPayload
      throw new ApiError(
        errorPayload.message ?? translate('Zahteve trenutno ni bilo mogoče dokončati.'),
        response.status,
        errorPayload.errors,
      )
    }

    return payload as T
  } catch (error) {
    if (error instanceof ApiError) throw error
    if (error instanceof DOMException && error.name === 'AbortError') {
      throw new ApiError(translate('Strežnik se ni pravočasno odzval. Poskusite znova.'), 408)
    }
    throw new ApiError(
      translate('Povezava s strežnikom ni uspela. Preverite povezavo in poskusite znova.'),
      0,
    )
  } finally {
    window.clearTimeout(timeoutId)
    options.signal?.removeEventListener('abort', abortFromCaller)
  }
}

async function request<T>(path: string, options: RequestInit = {}): Promise<T> {
  return requestUrl<T>(`${apiBaseUrl}${path}`, options)
}

function serializeBody(body: unknown): BodyInit {
  return body instanceof FormData ? body : JSON.stringify(body)
}

export const apiClient = {
  get: <T>(path: string, options?: RequestInit) => request<T>(path, options),
  getPublicUrl: <T>(url: string, options?: RequestInit) => requestUrl<T>(url, options, false),
  post: <T>(path: string, body?: unknown, options?: RequestInit) =>
    request<T>(path, {
      ...options,
      method: 'POST',
      ...(body === undefined ? {} : { body: serializeBody(body) }),
    }),
  put: <T>(path: string, body?: unknown, options?: RequestInit) =>
    request<T>(path, {
      ...options,
      method: 'PUT',
      ...(body === undefined ? {} : { body: serializeBody(body) }),
    }),
  patch: <T>(path: string, body: unknown, options?: RequestInit) =>
    request<T>(path, {
      ...options,
      method: 'PATCH',
      body: serializeBody(body),
    }),
  delete: <T>(path: string, options?: RequestInit) =>
    request<T>(path, { ...options, method: 'DELETE' }),
}

export { apiBaseUrl, tokenStorageKey }
