import { beforeEach, describe, expect, it, vi } from 'vitest'
import { apiClient } from '../client'
import { candidateDiscoveryApi } from '../discovery'

describe('candidate discovery API helpers', () => {
  beforeEach(() => {
    vi.spyOn(apiClient, 'get')
    vi.spyOn(apiClient, 'post')
    vi.spyOn(apiClient, 'put')
    vi.spyOn(apiClient, 'patch')
    vi.spyOn(apiClient, 'delete')
  })

  it('loads paginated saved jobs and batches status IDs with Laravel array parameters', async () => {
    vi.mocked(apiClient.get)
      .mockResolvedValueOnce({
        data: [],
        meta: { current_page: 2, last_page: 2, per_page: 12, total: 13 },
      })
      .mockResolvedValueOnce({ data: { saved_job_ids: [4, 9] } })

    await expect(candidateDiscoveryApi.getSavedJobs(2)).resolves.toMatchObject({
      data: [],
      meta: { current_page: 2 },
    })
    await expect(candidateDiscoveryApi.getSavedJobIds([4, 9])).resolves.toEqual([4, 9])

    expect(apiClient.get).toHaveBeenNthCalledWith(1, '/candidate/saved-jobs?page=2')
    expect(apiClient.get).toHaveBeenNthCalledWith(
      2,
      '/candidate/saved-jobs/status?job_ids%5B%5D=4&job_ids%5B%5D=9',
    )
  })

  it('uses stable slugs for idempotent save and unsave mutations', async () => {
    vi.mocked(apiClient.put).mockResolvedValue({})
    vi.mocked(apiClient.delete).mockResolvedValue(null)

    await candidateDiscoveryApi.saveJob('vue razvijalec')
    await candidateDiscoveryApi.unsaveJob('vue razvijalec')

    expect(apiClient.put).toHaveBeenCalledWith('/candidate/saved-jobs/vue%20razvijalec')
    expect(apiClient.delete).toHaveBeenCalledWith('/candidate/saved-jobs/vue%20razvijalec')
  })

  it('sends exact alert create and patch payloads', async () => {
    const payload = {
      name: 'Vue v Ljubljani',
      keywords: 'Vue',
      job_type: 'career' as const,
      workplace: 'hybrid' as const,
      category_id: 3,
      location_id: 7,
      frequency: 'daily' as const,
      is_active: true,
    }
    vi.mocked(apiClient.post).mockResolvedValue({ data: { id: 12, ...payload } })
    vi.mocked(apiClient.patch).mockResolvedValue({ data: { id: 12, ...payload, is_active: false } })
    vi.mocked(apiClient.get).mockResolvedValue({ data: [] })

    await candidateDiscoveryApi.getJobAlerts()
    await candidateDiscoveryApi.createJobAlert(payload)
    await candidateDiscoveryApi.updateJobAlert(12, { is_active: false })

    expect(apiClient.get).toHaveBeenCalledWith('/candidate/job-alerts')
    expect(apiClient.post).toHaveBeenCalledWith('/candidate/job-alerts', payload)
    expect(apiClient.patch).toHaveBeenCalledWith('/candidate/job-alerts/12', {
      is_active: false,
    })
  })

  it('loads notifications and posts the UUID read action without a fake payload', async () => {
    vi.mocked(apiClient.get).mockResolvedValue({ data: [], meta: { current_page: 1 } })
    vi.mocked(apiClient.post).mockResolvedValue(null)

    await candidateDiscoveryApi.getNotifications()
    await candidateDiscoveryApi.markNotificationRead('notice/1')

    expect(apiClient.get).toHaveBeenCalledWith('/candidate/notifications')
    expect(apiClient.post).toHaveBeenCalledWith('/candidate/notifications/notice%2F1/read')
  })
})
