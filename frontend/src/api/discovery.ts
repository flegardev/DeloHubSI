import { apiClient } from './client'
import { unwrapData } from './jobs'
import type { DataResponse, PaginatedResponse } from '@/types/api'
import type {
  CandidateNotification,
  CandidateNotificationPage,
  JobAlert,
  JobAlertPayload,
  SavedJob,
  SavedJobPage,
  UpdateJobAlertPayload,
} from '@/types/discovery'

function paginationQuery(page: number): string {
  return page > 1 ? `?page=${page}` : ''
}

function normalizePage<T>(response: PaginatedResponse<T>): {
  data: T[]
  meta: SavedJobPage['meta']
} {
  return { data: response.data, meta: response.meta ?? null }
}

export const candidateDiscoveryApi = {
  async getSavedJobs(page = 1): Promise<SavedJobPage> {
    const response = await apiClient.get<PaginatedResponse<SavedJob>>(
      `/candidate/saved-jobs${paginationQuery(page)}`,
    )
    return normalizePage(response)
  },

  async getSavedJobIds(jobIds: number[]): Promise<number[]> {
    if (jobIds.length === 0) return []
    const parameters = new URLSearchParams()
    jobIds.forEach((jobId) => parameters.append('job_ids[]', String(jobId)))
    const result = unwrapData(
      await apiClient.get<DataResponse<{ saved_job_ids: number[] }>>(
        `/candidate/saved-jobs/status?${parameters.toString()}`,
      ),
    )
    return result.saved_job_ids
  },

  async saveJob(jobSlug: string): Promise<void> {
    await apiClient.put(`/candidate/saved-jobs/${encodeURIComponent(jobSlug)}`)
  },

  async unsaveJob(jobSlug: string): Promise<void> {
    await apiClient.delete(`/candidate/saved-jobs/${encodeURIComponent(jobSlug)}`)
  },

  async getJobAlerts(): Promise<JobAlert[]> {
    return unwrapData(await apiClient.get<DataResponse<JobAlert[]>>('/candidate/job-alerts'))
  },

  async createJobAlert(payload: JobAlertPayload): Promise<JobAlert> {
    return unwrapData(
      await apiClient.post<DataResponse<JobAlert>>('/candidate/job-alerts', payload),
    )
  },

  async updateJobAlert(id: number, payload: UpdateJobAlertPayload): Promise<JobAlert> {
    return unwrapData(
      await apiClient.patch<DataResponse<JobAlert>>(`/candidate/job-alerts/${id}`, payload),
    )
  },

  deleteJobAlert(id: number): Promise<null> {
    return apiClient.delete<null>(`/candidate/job-alerts/${id}`)
  },

  async getNotifications(page = 1): Promise<CandidateNotificationPage> {
    const response = await apiClient.get<PaginatedResponse<CandidateNotification>>(
      `/candidate/notifications${paginationQuery(page)}`,
    )
    return normalizePage(response)
  },

  async markNotificationRead(id: string): Promise<CandidateNotification | null> {
    const response = await apiClient.post<DataResponse<CandidateNotification> | null>(
      `/candidate/notifications/${encodeURIComponent(id)}/read`,
    )
    return response === null ? null : unwrapData(response)
  },
}
