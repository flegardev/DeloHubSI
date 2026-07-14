import { beforeEach, describe, expect, it, vi } from 'vitest'
import { apiClient } from '../client'
import { applicationsEmployerApi, candidateApi } from '../applications'

describe('application API helpers', () => {
  beforeEach(() => {
    vi.spyOn(apiClient, 'get')
    vi.spyOn(apiClient, 'post')
    vi.spyOn(apiClient, 'put')
    vi.spyOn(apiClient, 'patch')
  })

  it('uploads the original FormData and unwraps the safe resume resource', async () => {
    const formData = new FormData()
    formData.append('file', new File(['cv'], 'cv.pdf', { type: 'application/pdf' }))
    vi.mocked(apiClient.post).mockResolvedValue({
      data: {
        id: 4,
        display_name: 'CV',
        original_filename: 'cv.pdf',
        mime_type: 'application/pdf',
        size_bytes: 2,
        is_default: true,
        created_at: '2026-07-12T10:00:00Z',
      },
    })

    await expect(candidateApi.uploadResume(formData)).resolves.toMatchObject({
      id: 4,
      display_name: 'CV',
    })
    expect(apiClient.post).toHaveBeenCalledWith('/candidate/resumes', formData)
  })

  it('filters applications by job when preparing the job detail form', async () => {
    vi.mocked(apiClient.get).mockResolvedValue({ data: [], meta: { total: 0 } })

    await candidateApi.getApplications(27)

    expect(apiClient.get).toHaveBeenCalledWith('/candidate/applications?job_id=27')
  })

  it('keeps candidate and employer pagination in the API layer', async () => {
    vi.mocked(apiClient.get).mockResolvedValue({ data: [], meta: { current_page: 2 } })

    await candidateApi.getApplications(undefined, 2)
    await applicationsEmployerApi.getJobApplications(9, 3)

    expect(apiClient.get).toHaveBeenCalledWith('/candidate/applications?page=2')
    expect(apiClient.get).toHaveBeenCalledWith('/employer/jobs/9/applications?page=3')
  })

  it('sends the exact application and employer workflow payloads', async () => {
    vi.mocked(apiClient.post).mockResolvedValue({ data: { id: 8 } })
    vi.mocked(apiClient.patch).mockResolvedValue({ data: { id: 8, status: 'interview' } })

    await candidateApi.apply('vue-razvijalec', { resume_id: 4, cover_message: 'Z veseljem.' })
    await applicationsEmployerApi.updateStatus(8, 'interview', '  Termin potrjen.  ')

    expect(apiClient.post).toHaveBeenCalledWith('/jobs/vue-razvijalec/applications', {
      resume_id: 4,
      cover_message: 'Z veseljem.',
    })
    expect(apiClient.patch).toHaveBeenCalledWith('/employer/applications/8/status', {
      status: 'interview',
      note: 'Termin potrjen.',
    })
  })
})
