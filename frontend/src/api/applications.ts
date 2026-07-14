import { apiClient } from './client'
import { unwrapData } from './jobs'
import type { DataResponse, PaginatedResponse } from '@/types/api'
import type {
  ApplicationNote,
  ApplicationStatus,
  CandidateApplication,
  CandidateProfile,
  CandidateProfilePayload,
  CandidateResume,
  CreateApplicationPayload,
  EmployerApplication,
  ResumeDownload,
} from '@/types/applications'

function normalizePage<T>(
  response: PaginatedResponse<T> | DataResponse<T[]>,
): PaginatedResponse<T> {
  if (Array.isArray(response)) return { data: response }
  return response
}

export const candidateApi = {
  async getProfile(): Promise<CandidateProfile | null> {
    return unwrapData(
      await apiClient.get<DataResponse<CandidateProfile | null>>('/candidate/profile'),
    )
  },

  async updateProfile(payload: CandidateProfilePayload): Promise<CandidateProfile> {
    return unwrapData(
      await apiClient.put<DataResponse<CandidateProfile>>('/candidate/profile', payload),
    )
  },

  async getResumes(): Promise<CandidateResume[]> {
    return unwrapData(await apiClient.get<DataResponse<CandidateResume[]>>('/candidate/resumes'))
  },

  async uploadResume(formData: FormData): Promise<CandidateResume> {
    return unwrapData(
      await apiClient.post<DataResponse<CandidateResume>>('/candidate/resumes', formData),
    )
  },

  deleteResume(id: number): Promise<null> {
    return apiClient.delete<null>(`/candidate/resumes/${id}`)
  },

  async getResumeDownload(id: number): Promise<ResumeDownload> {
    return unwrapData(
      await apiClient.post<DataResponse<ResumeDownload>>(`/candidate/resumes/${id}/download-url`),
    )
  },

  async getApplications(
    jobId?: number,
    page = 1,
  ): Promise<PaginatedResponse<CandidateApplication>> {
    const parameters = new URLSearchParams()
    if (jobId) parameters.set('job_id', String(jobId))
    if (page > 1) parameters.set('page', String(page))
    const query = parameters.size ? `?${parameters.toString()}` : ''
    return normalizePage(
      await apiClient.get<
        PaginatedResponse<CandidateApplication> | DataResponse<CandidateApplication[]>
      >(`/candidate/applications${query}`),
    )
  },

  async getApplication(id: number): Promise<CandidateApplication> {
    return unwrapData(
      await apiClient.get<DataResponse<CandidateApplication>>(`/candidate/applications/${id}`),
    )
  },

  async apply(jobSlug: string, payload: CreateApplicationPayload): Promise<CandidateApplication> {
    return unwrapData(
      await apiClient.post<DataResponse<CandidateApplication>>(
        `/jobs/${encodeURIComponent(jobSlug)}/applications`,
        payload,
      ),
    )
  },

  async withdrawApplication(id: number): Promise<CandidateApplication> {
    return unwrapData(
      await apiClient.post<DataResponse<CandidateApplication>>(
        `/candidate/applications/${id}/withdraw`,
      ),
    )
  },
}

export const applicationsEmployerApi = {
  async getJobApplications(
    jobId: number,
    page = 1,
  ): Promise<PaginatedResponse<EmployerApplication>> {
    const query = page > 1 ? `?page=${page}` : ''
    return normalizePage(
      await apiClient.get<
        PaginatedResponse<EmployerApplication> | DataResponse<EmployerApplication[]>
      >(`/employer/jobs/${jobId}/applications${query}`),
    )
  },

  async getApplication(id: number): Promise<EmployerApplication> {
    return unwrapData(
      await apiClient.get<DataResponse<EmployerApplication>>(`/employer/applications/${id}`),
    )
  },

  async updateStatus(
    id: number,
    status: ApplicationStatus,
    note?: string,
  ): Promise<EmployerApplication> {
    return unwrapData(
      await apiClient.patch<DataResponse<EmployerApplication>>(
        `/employer/applications/${id}/status`,
        { status, ...(note?.trim() ? { note: note.trim() } : {}) },
      ),
    )
  },

  async getNotes(id: number): Promise<ApplicationNote[]> {
    return unwrapData(
      await apiClient.get<DataResponse<ApplicationNote[]>>(`/employer/applications/${id}/notes`),
    )
  },

  async addNote(id: number, body: string): Promise<ApplicationNote> {
    return unwrapData(
      await apiClient.post<DataResponse<ApplicationNote>>(`/employer/applications/${id}/notes`, {
        body,
      }),
    )
  },
}
