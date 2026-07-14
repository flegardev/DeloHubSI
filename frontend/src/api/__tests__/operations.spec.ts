import { beforeEach, describe, expect, it, vi } from 'vitest'
import { apiClient } from '../client'
import {
  adminOperationsApi,
  applicationMessagesApi,
  employerOperationsApi,
  reportsApi,
} from '../operations'

describe('operations API helpers', () => {
  beforeEach(() => vi.restoreAllMocks())

  it('uses the shared application message routes', async () => {
    const get = vi.spyOn(apiClient, 'get').mockResolvedValue({ data: [], meta: undefined })
    const post = vi.spyOn(apiClient, 'post').mockResolvedValue({
      data: {
        id: 4,
        body: 'Pozdravljeni',
        sender: { id: 1, name: 'Nina', role: 'candidate' },
        read_at: null,
        created_at: '2026-07-13T10:00:00Z',
      },
    })

    await applicationMessagesApi.get(12, 2)
    await applicationMessagesApi.send(12, 'Pozdravljeni')

    expect(get).toHaveBeenCalledWith('/applications/12/messages?page=2')
    expect(post).toHaveBeenCalledWith('/applications/12/messages', { body: 'Pozdravljeni' })
  })

  it('submits an authenticated job report payload', async () => {
    const post = vi.spyOn(apiClient, 'post').mockResolvedValue({ data: { id: 9 } })

    await reportsApi.create({
      target_type: 'job',
      target_id: 33,
      category: 'fraud',
      details: 'Opis vsebuje preverljive znake prevare.',
    })

    expect(post).toHaveBeenCalledWith('/reports', {
      target_type: 'job',
      target_id: 33,
      category: 'fraud',
      details: 'Opis vsebuje preverljive znake prevare.',
    })
  })

  it('uses employer duplication and bounded analytics routes', async () => {
    const post = vi.spyOn(apiClient, 'post').mockResolvedValue({ data: { id: 44 } })
    const get = vi.spyOn(apiClient, 'get').mockResolvedValue({ data: { job_id: 9 } })

    await employerOperationsApi.duplicateJob(9)
    await employerOperationsApi.getJobAnalytics(9, 90)

    expect(post).toHaveBeenCalledWith('/employer/jobs/9/duplicate')
    expect(get).toHaveBeenCalledWith('/employer/jobs/9/analytics?days=90')
  })

  it('serializes admin report and user filters', async () => {
    const get = vi.spyOn(apiClient, 'get').mockResolvedValue({ data: [] })

    await adminOperationsApi.getReports('reviewing', 'job', 3)
    await adminOperationsApi.getUsers({
      search: ' nina ',
      role: 'candidate',
      suspended: false,
      page: 2,
    })

    expect(get).toHaveBeenCalledWith('/admin/reports?status=reviewing&target_type=job&page=3')
    expect(get).toHaveBeenCalledWith(
      '/admin/users?search=nina&role=candidate&suspended=false&page=2',
    )
  })

  it('serializes read-only admin privacy request filters and pagination', async () => {
    const get = vi.spyOn(apiClient, 'get').mockResolvedValue({ data: [] })

    await adminOperationsApi.getPrivacyRequests({
      type: 'erasure',
      status: 'processing',
      candidateId: 42,
      requestedFrom: '2026-07-01',
      requestedTo: '2026-07-14',
      page: 2,
      perPage: 15,
    })

    expect(get).toHaveBeenCalledWith(
      '/admin/privacy-requests?type=erasure&status=processing&candidate_id=42&requested_from=2026-07-01&requested_to=2026-07-14&page=2&per_page=15',
    )
  })

  it('uses the exact admin mutation routes and payloads', async () => {
    const post = vi.spyOn(apiClient, 'post').mockResolvedValue({ data: { id: 7 } })
    const patch = vi.spyOn(apiClient, 'patch').mockResolvedValue({ data: { id: 7 } })
    const remove = vi.spyOn(apiClient, 'delete').mockResolvedValue({ data: { id: 7 } })

    await adminOperationsApi.reviewReport(4, {
      status: 'resolved',
      resolution_note: 'Primer je preverjen in varno zaključen.',
    })
    await adminOperationsApi.suspendUser(7, 'Potrjena zloraba uporabniškega računa.')
    await adminOperationsApi.restoreUser(7)
    await adminOperationsApi.createTaxonomy('skills', { name: 'Observability' })
    await adminOperationsApi.updateTaxonomy('skills', 6, {
      name: 'Platform Observability',
      slug: 'platform-observability',
    })

    expect(patch).toHaveBeenCalledWith('/admin/reports/4', {
      status: 'resolved',
      resolution_note: 'Primer je preverjen in varno zaključen.',
    })
    expect(post).toHaveBeenCalledWith('/admin/users/7/suspension', {
      reason: 'Potrjena zloraba uporabniškega računa.',
    })
    expect(remove).toHaveBeenCalledWith('/admin/users/7/suspension')
    expect(post).toHaveBeenCalledWith('/admin/taxonomy/skills', { name: 'Observability' })
    expect(patch).toHaveBeenCalledWith('/admin/taxonomy/skills/6', {
      name: 'Platform Observability',
      slug: 'platform-observability',
    })
  })

  it('loads settings, system status, and failed jobs', async () => {
    const get = vi.spyOn(apiClient, 'get').mockResolvedValue({ data: [] })
    const patch = vi.spyOn(apiClient, 'patch').mockResolvedValue({
      data: { key: 'max_active_job_alerts', value: 12 },
    })

    await adminOperationsApi.getSettings()
    await adminOperationsApi.updateSetting('max_active_job_alerts', 12)
    await adminOperationsApi.getSystem()
    await adminOperationsApi.getFailedJobs(2)

    expect(get).toHaveBeenCalledWith('/admin/settings')
    expect(patch).toHaveBeenCalledWith('/admin/settings/max_active_job_alerts', { value: 12 })
    expect(get).toHaveBeenCalledWith('/admin/system')
    expect(get).toHaveBeenCalledWith('/admin/system/failed-jobs?page=2')
  })
})
