import { beforeEach, describe, expect, it, vi } from 'vitest'
import { adminApi } from '../admin'
import { apiClient } from '../client'
import { employerApi } from '../jobs'

describe('admin moderation API helpers', () => {
  beforeEach(() => {
    vi.spyOn(apiClient, 'get')
    vi.spyOn(apiClient, 'post')
  })

  it('builds encoded, paginated company and job queue queries', async () => {
    vi.mocked(apiClient.get).mockResolvedValue({ data: [], meta: { current_page: 2 } })

    await adminApi.getCompanies({ search: '  Čisti računi  ', status: 'pending', page: 2 })
    await adminApi.getJobs({ search: 'Vue razvijalec', status: 'rejected' })

    expect(apiClient.get).toHaveBeenCalledWith(
      '/admin/companies?search=%C4%8Cisti+ra%C4%8Duni&status=pending&page=2',
    )
    expect(apiClient.get).toHaveBeenCalledWith('/admin/jobs?search=Vue+razvijalec&status=rejected')
  })

  it('uses the exact approve and reject routes and payloads', async () => {
    vi.mocked(apiClient.post).mockResolvedValue({ data: { id: 7 } })

    await adminApi.approveCompany(7, { note: 'Podatki so preverjeni.' })
    await adminApi.rejectCompany(7, { reason: 'Registrska številka ni veljavna.' })
    await adminApi.approveJob(12, {})
    await adminApi.rejectJob(12, { reason: 'Manjka razpon plače.' })

    expect(apiClient.post).toHaveBeenCalledWith('/admin/companies/7/approve', {
      note: 'Podatki so preverjeni.',
    })
    expect(apiClient.post).toHaveBeenCalledWith('/admin/companies/7/reject', {
      reason: 'Registrska številka ni veljavna.',
    })
    expect(apiClient.post).toHaveBeenCalledWith('/admin/jobs/12/approve', {})
    expect(apiClient.post).toHaveBeenCalledWith('/admin/jobs/12/reject', {
      reason: 'Manjka razpon plače.',
    })
  })

  it('unwraps overview and keeps audit pagination server-side', async () => {
    vi.mocked(apiClient.get)
      .mockResolvedValueOnce({ data: { pending_companies: 2, pending_jobs: 3 } })
      .mockResolvedValueOnce({ data: [], meta: { current_page: 2 } })

    await expect(adminApi.getOverview()).resolves.toMatchObject({ pending_companies: 2 })
    await adminApi.getAuditLogs(2)

    expect(apiClient.get).toHaveBeenLastCalledWith('/admin/audit-logs?page=2')
  })

  it('submits corrected employer verification data to the dedicated endpoint', async () => {
    vi.mocked(apiClient.post).mockResolvedValue({ data: { id: 5, verification_status: 'pending' } })

    await employerApi.submitCompanyVerification(5, {
      registration_number: 'SI-12345',
      submission_note: 'Podatek smo popravili.',
    })

    expect(apiClient.post).toHaveBeenCalledWith('/employer/companies/5/submit-verification', {
      registration_number: 'SI-12345',
      submission_note: 'Podatek smo popravili.',
    })
  })
})
