import { apiClient } from './client'
import type { DataResponse, PaginatedResponse } from '@/types/api'
import type {
  CreateCompanyPayload,
  CreateJobPayload,
  EmployerCompany,
  EmployerJob,
  SubmitCompanyVerificationPayload,
} from '@/types/employer'
import type { JobDetail, JobTaxonomies, TaxonomyItem } from '@/types/jobs'

function unwrapData<T>(response: DataResponse<T>): T {
  return typeof response === 'object' && response !== null && 'data' in response
    ? response.data
    : response
}

async function getTaxonomy(path: '/categories' | '/locations' | '/skills') {
  return unwrapData(await apiClient.get<DataResponse<TaxonomyItem[]>>(path))
}

export const jobsApi = {
  async getDetail(slug: string, options?: RequestInit): Promise<JobDetail> {
    return unwrapData(
      await apiClient.get<DataResponse<JobDetail>>(`/jobs/${encodeURIComponent(slug)}`, options),
    )
  },

  async getTaxonomies(): Promise<JobTaxonomies> {
    const [categories, locations, skills] = await Promise.all([
      getTaxonomy('/categories'),
      getTaxonomy('/locations'),
      getTaxonomy('/skills'),
    ])

    return { categories, locations, skills }
  },

  async getCategories(): Promise<TaxonomyItem[]> {
    return getTaxonomy('/categories')
  },

  async getLocations(): Promise<TaxonomyItem[]> {
    return getTaxonomy('/locations')
  },

  async getSkills(): Promise<TaxonomyItem[]> {
    return getTaxonomy('/skills')
  },
}

export const employerApi = {
  async getCompanies(): Promise<EmployerCompany[]> {
    return unwrapData(await apiClient.get<DataResponse<EmployerCompany[]>>('/employer/companies'))
  },

  async createCompany(payload: CreateCompanyPayload): Promise<EmployerCompany> {
    return unwrapData(
      await apiClient.post<DataResponse<EmployerCompany>>('/employer/companies', payload),
    )
  },

  async submitCompanyVerification(
    id: number,
    payload: SubmitCompanyVerificationPayload,
  ): Promise<EmployerCompany> {
    return unwrapData(
      await apiClient.post<DataResponse<EmployerCompany>>(
        `/employer/companies/${id}/submit-verification`,
        payload,
      ),
    )
  },

  async getJobs(page = 1): Promise<PaginatedResponse<EmployerJob>> {
    const query = page > 1 ? `?page=${page}` : ''
    return apiClient.get<PaginatedResponse<EmployerJob>>(`/employer/jobs${query}`)
  },

  async getJob(id: number): Promise<EmployerJob> {
    return unwrapData(await apiClient.get<DataResponse<EmployerJob>>(`/employer/jobs/${id}`))
  },

  async createJob(payload: CreateJobPayload): Promise<EmployerJob> {
    return unwrapData(await apiClient.post<DataResponse<EmployerJob>>('/employer/jobs', payload))
  },

  async updateJob(id: number, payload: Partial<CreateJobPayload>): Promise<EmployerJob> {
    return unwrapData(
      await apiClient.patch<DataResponse<EmployerJob>>(`/employer/jobs/${id}`, payload),
    )
  },

  deleteJob(id: number): Promise<null> {
    return apiClient.delete<null>(`/employer/jobs/${id}`)
  },

  async changeJobStatus(id: number, action: 'publish' | 'pause' | 'close'): Promise<EmployerJob> {
    return unwrapData(
      await apiClient.post<DataResponse<EmployerJob>>(`/employer/jobs/${id}/${action}`),
    )
  },
}

export { unwrapData }
