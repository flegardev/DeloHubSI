import { apiClient } from './client'
import { unwrapData } from './jobs'
import type { DataResponse, PaginatedResponse } from '@/types/api'
import type { EmployerJob } from '@/types/employer'
import type {
  AbuseReport,
  AdminManagedUser,
  AdminPrivacyRequest,
  AdminPrivacyRequestFilters,
  AdminSystemOverview,
  AdminTaxonomyItem,
  ApplicationMessage,
  ApplicationMessagePage,
  CreateReportPayload,
  FailedJob,
  JobAnalytics,
  PlatformSetting,
  PlatformSettingValue,
  ReportStatus,
  ReportTargetType,
  ReviewReportPayload,
  TaxonomyPayload,
  TaxonomyType,
} from '@/types/operations'

function queryString(values: Record<string, string | number | boolean | undefined>): string {
  const parameters = new URLSearchParams()
  for (const [key, value] of Object.entries(values)) {
    if (value === undefined || value === '') continue
    parameters.set(key, String(value))
  }
  return parameters.size ? '?' + parameters.toString() : ''
}

export const applicationMessagesApi = {
  get(applicationId: number, page = 1): Promise<ApplicationMessagePage> {
    const query = page > 1 ? '?page=' + page : ''
    return apiClient.get<ApplicationMessagePage>(
      '/applications/' + applicationId + '/messages' + query,
    )
  },

  async send(applicationId: number, body: string): Promise<ApplicationMessage> {
    return unwrapData(
      await apiClient.post<DataResponse<ApplicationMessage>>(
        '/applications/' + applicationId + '/messages',
        { body },
      ),
    )
  },
}

export const reportsApi = {
  async create(payload: CreateReportPayload): Promise<AbuseReport> {
    return unwrapData(await apiClient.post<DataResponse<AbuseReport>>('/reports', payload))
  },
}

export const employerOperationsApi = {
  async duplicateJob(jobId: number): Promise<EmployerJob> {
    return unwrapData(
      await apiClient.post<DataResponse<EmployerJob>>('/employer/jobs/' + jobId + '/duplicate'),
    )
  },

  async getJobAnalytics(jobId: number, days: number): Promise<JobAnalytics> {
    return unwrapData(
      await apiClient.get<DataResponse<JobAnalytics>>(
        '/employer/jobs/' + jobId + '/analytics?days=' + days,
      ),
    )
  },
}

export const adminOperationsApi = {
  getReports(
    status?: ReportStatus,
    targetType?: ReportTargetType,
    page = 1,
  ): Promise<PaginatedResponse<AbuseReport>> {
    return apiClient.get<PaginatedResponse<AbuseReport>>(
      '/admin/reports' +
        queryString({
          status,
          target_type: targetType,
          page: page > 1 ? page : undefined,
        }),
    )
  },

  async reviewReport(id: number, payload: ReviewReportPayload): Promise<AbuseReport> {
    return unwrapData(
      await apiClient.patch<DataResponse<AbuseReport>>('/admin/reports/' + id, payload),
    )
  },

  getUsers(
    filters: { search?: string; role?: string; suspended?: boolean; page?: number } = {},
  ): Promise<PaginatedResponse<AdminManagedUser>> {
    return apiClient.get<PaginatedResponse<AdminManagedUser>>(
      '/admin/users' +
        queryString({
          search: filters.search?.trim(),
          role: filters.role,
          suspended: filters.suspended,
          page: filters.page && filters.page > 1 ? filters.page : undefined,
        }),
    )
  },

  getPrivacyRequests(
    filters: AdminPrivacyRequestFilters = {},
  ): Promise<PaginatedResponse<AdminPrivacyRequest>> {
    return apiClient.get<PaginatedResponse<AdminPrivacyRequest>>(
      '/admin/privacy-requests' +
        queryString({
          type: filters.type,
          status: filters.status,
          candidate_id: filters.candidateId,
          requested_from: filters.requestedFrom,
          requested_to: filters.requestedTo,
          page: filters.page && filters.page > 1 ? filters.page : undefined,
          per_page: filters.perPage,
        }),
    )
  },

  async suspendUser(id: number, reason: string): Promise<AdminManagedUser> {
    return unwrapData(
      await apiClient.post<DataResponse<AdminManagedUser>>('/admin/users/' + id + '/suspension', {
        reason,
      }),
    )
  },

  async restoreUser(id: number): Promise<AdminManagedUser> {
    return unwrapData(
      await apiClient.delete<DataResponse<AdminManagedUser>>('/admin/users/' + id + '/suspension'),
    )
  },

  async createTaxonomy(type: TaxonomyType, payload: TaxonomyPayload): Promise<AdminTaxonomyItem> {
    return unwrapData(
      await apiClient.post<DataResponse<AdminTaxonomyItem>>('/admin/taxonomy/' + type, payload),
    )
  },

  async updateTaxonomy(
    type: TaxonomyType,
    id: number,
    payload: TaxonomyPayload,
  ): Promise<AdminTaxonomyItem> {
    return unwrapData(
      await apiClient.patch<DataResponse<AdminTaxonomyItem>>(
        '/admin/taxonomy/' + type + '/' + id,
        payload,
      ),
    )
  },

  async getSettings(): Promise<PlatformSetting[]> {
    return unwrapData(await apiClient.get<DataResponse<PlatformSetting[]>>('/admin/settings'))
  },

  async updateSetting(key: string, value: PlatformSettingValue): Promise<PlatformSetting> {
    return unwrapData(
      await apiClient.patch<DataResponse<PlatformSetting>>(
        '/admin/settings/' + encodeURIComponent(key),
        { value },
      ),
    )
  },

  async getSystem(): Promise<AdminSystemOverview> {
    return unwrapData(await apiClient.get<DataResponse<AdminSystemOverview>>('/admin/system'))
  },

  getFailedJobs(page = 1): Promise<PaginatedResponse<FailedJob>> {
    const query = page > 1 ? '?page=' + page : ''
    return apiClient.get<PaginatedResponse<FailedJob>>('/admin/system/failed-jobs' + query)
  },
}
