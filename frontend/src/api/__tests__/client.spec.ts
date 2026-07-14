import { afterEach, describe, expect, it, vi } from 'vitest'
import { apiClient, tokenStorageKey } from '../client'

describe('API client request bodies', () => {
  afterEach(() => vi.unstubAllGlobals())

  it('lets the browser set the multipart boundary for FormData', async () => {
    const fetchMock = vi.fn().mockResolvedValue(
      new Response(JSON.stringify({ data: { id: 1 } }), {
        status: 201,
        headers: { 'Content-Type': 'application/json' },
      }),
    )
    vi.stubGlobal('fetch', fetchMock)
    const formData = new FormData()
    formData.append('file', new File(['cv'], 'cv.pdf', { type: 'application/pdf' }))

    await apiClient.post('/candidate/resumes', formData)

    const options = fetchMock.mock.calls[0]?.[1] as RequestInit
    expect(options.body).toBe(formData)
    expect(new Headers(options.headers).has('Content-Type')).toBe(false)
  })

  it('fetches a trusted public URL without browser credentials or the stored bearer token', async () => {
    const fetchMock = vi.fn().mockResolvedValue(
      new Response(JSON.stringify({ message: 'Email address verified.' }), {
        status: 200,
        headers: { 'Content-Type': 'application/json' },
      }),
    )
    vi.stubGlobal('fetch', fetchMock)
    window.localStorage.setItem(tokenStorageKey, 'must-not-leak')
    const url = `${window.location.origin}/api/v1/auth/email/verify/4/${'a'.repeat(40)}?expires=1&signature=${'b'.repeat(64)}`

    await apiClient.getPublicUrl(url)

    expect(fetchMock).toHaveBeenCalledWith(url, expect.objectContaining({ credentials: 'omit' }))
    const options = fetchMock.mock.calls[0]?.[1] as RequestInit
    expect(new Headers(options.headers).has('Authorization')).toBe(false)
  })
})
