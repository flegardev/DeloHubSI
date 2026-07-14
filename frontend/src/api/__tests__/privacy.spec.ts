import { beforeEach, describe, expect, it, vi } from 'vitest'
import { candidatePrivacyApi } from '../privacy'
import { apiClient } from '../client'

describe('candidate privacy API', () => {
  beforeEach(() => {
    vi.spyOn(apiClient, 'get')
    vi.spyOn(apiClient, 'post')
    vi.spyOn(apiClient, 'delete')
  })

  it('uses the implemented request, export, and restriction endpoints', async () => {
    vi.mocked(apiClient.get).mockResolvedValue({ data: [] })
    vi.mocked(apiClient.post).mockResolvedValue({
      data: { processing_restricted_at: '2026-07-13T12:00:00Z', request: {} },
    })
    vi.mocked(apiClient.delete).mockResolvedValue({
      data: { processing_restricted_at: null, request: {} },
    })

    await candidatePrivacyApi.getRequests()
    await candidatePrivacyApi.exportData()
    await candidatePrivacyApi.restrict('secret')
    await candidatePrivacyApi.unrestrict('secret')

    expect(apiClient.get).toHaveBeenCalledWith('/candidate/privacy/requests')
    expect(apiClient.get).toHaveBeenCalledWith('/candidate/privacy/export')
    expect(apiClient.post).toHaveBeenCalledWith('/candidate/privacy/restriction', {
      password: 'secret',
    })
    expect(apiClient.delete).toHaveBeenCalledWith('/candidate/privacy/restriction', {
      body: JSON.stringify({ password: 'secret' }),
    })
  })

  it('sends every required irreversible-erasure confirmation field', async () => {
    vi.mocked(apiClient.delete).mockResolvedValue(null)

    await candidatePrivacyApi.eraseAccount({
      password: 'secret',
      confirmation: 'DELETE',
      acknowledge_retained_history: true,
    })

    expect(apiClient.delete).toHaveBeenCalledWith('/candidate/privacy/account', {
      body: JSON.stringify({
        password: 'secret',
        confirmation: 'DELETE',
        acknowledge_retained_history: true,
      }),
    })
  })
})
