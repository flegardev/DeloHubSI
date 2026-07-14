import { apiClient } from './client'
import { unwrapData } from './jobs'
import type { DataResponse, PaginatedResponse } from '@/types/api'
import type {
  AdminAuditLog,
  AdminCompany,
  AdminJob,
  AdminOverview,
  AdminQueueQuery,
  ApproveModerationPayload,
  RejectModerationPayload,
} from '@/types/admin'

function queueQuery(query: AdminQueueQuery = {}): string {
  const parameters = new URLSearchParams()
  if (query.search?.trim()) parameters.set('search', query.search.trim())
  if (query.status) parameters.set('status', query.status)
  if (query.page && query.page > 1) parameters.set('page', String(query.page))
  return parameters.size ? `?${parameters.toString()}` : ''
}

export const adminApi = {
  async getOverview(): Promise<AdminOverview> {
    return unwrapData(await apiClient.get<DataResponse<AdminOverview>>('/admin/overview'))
  },

  getCompanies(query: AdminQueueQuery = {}): Promise<PaginatedResponse<AdminCompany>> {
    return apiClient.get<PaginatedResponse<AdminCompany>>(`/admin/companies${queueQuery(query)}`)
  },

  async getCompany(id: number): Promise<AdminCompany> {
    return unwrapData(await apiClient.get<DataResponse<AdminCompany>>(`/admin/companies/${id}`))
  },

  async approveCompany(id: number, payload: ApproveModerationPayload): Promise<AdminCompany> {
    return unwrapData(
      await apiClient.post<DataResponse<AdminCompany>>(`/admin/companies/${id}/approve`, payload),
    )
  },

  async rejectCompany(id: number, payload: RejectModerationPayload): Promise<AdminCompany> {
    return unwrapData(
      await apiClient.post<DataResponse<AdminCompany>>(`/admin/companies/${id}/reject`, payload),
    )
  },

  getJobs(query: AdminQueueQuery = {}): Promise<PaginatedResponse<AdminJob>> {
    return apiClient.get<PaginatedResponse<AdminJob>>(`/admin/jobs${queueQuery(query)}`)
  },

  async getJob(id: number): Promise<AdminJob> {
    return unwrapData(await apiClient.get<DataResponse<AdminJob>>(`/admin/jobs/${id}`))
  },

  async approveJob(id: number, payload: ApproveModerationPayload): Promise<AdminJob> {
    return unwrapData(
      await apiClient.post<DataResponse<AdminJob>>(`/admin/jobs/${id}/approve`, payload),
    )
  },

  async rejectJob(id: number, payload: RejectModerationPayload): Promise<AdminJob> {
    return unwrapData(
      await apiClient.post<DataResponse<AdminJob>>(`/admin/jobs/${id}/reject`, payload),
    )
  },

  getAuditLogs(page = 1): Promise<PaginatedResponse<AdminAuditLog>> {
    const query = page > 1 ? `?page=${page}` : ''
    return apiClient.get<PaginatedResponse<AdminAuditLog>>(`/admin/audit-logs${query}`)
  },
}
