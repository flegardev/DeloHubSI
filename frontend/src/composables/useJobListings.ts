import { onBeforeUnmount, ref, watch, type Ref } from 'vue'
import { ApiError, apiClient } from '@/api/client'
import type { PaginatedResponse, PaginationMeta } from '@/types/api'
import type { JobKind, JobSummary, Workplace } from '@/types/jobs'
import { translate } from '@/i18n'

export type JobSeniorityFilter = 'entry' | 'mid' | 'senior' | 'lead'
export type JobContractFilter = 'permanent' | 'fixed_term'
export type JobSort = 'relevance' | 'date' | 'compensation'
export type JobSortDirection = 'asc' | 'desc'

export interface JobFilters {
  search?: string
  location?: string
  workplace?: Workplace
  category?: string
  skill?: string
  featured?: boolean
  published_after?: string
  published_before?: string
  min_compensation?: string
  max_compensation?: string
  seniority?: JobSeniorityFilter
  contract?: JobContractFilter
  sort?: JobSort
  direction?: JobSortDirection
  page?: number
}

export interface JobSearchMetadata {
  backend: string
  suggestions: string[]
}

interface JobListingResponse extends PaginatedResponse<JobSummary> {
  search?: JobSearchMetadata
}

export function useJobListings(kind: Ref<JobKind>, initialFilters: JobFilters = {}) {
  const jobs = ref<JobSummary[]>([])
  const meta = ref<PaginationMeta | null>(null)
  const searchMetadata = ref<JobSearchMetadata | null>(null)
  const isLoading = ref(true)
  const errorMessage = ref('')
  let activeController: AbortController | null = null
  let requestSequence = 0

  async function load(filters: JobFilters = {}) {
    activeController?.abort()
    const controller = new AbortController()
    activeController = controller
    const requestId = ++requestSequence
    isLoading.value = true
    errorMessage.value = ''

    const params = new URLSearchParams({ type: kind.value })
    if (filters.search?.trim()) params.set('search', filters.search.trim())
    if (filters.location?.trim()) params.set('location', filters.location.trim())
    if (filters.workplace?.trim()) params.set('workplace', filters.workplace.trim())
    if (filters.category?.trim()) params.set('category', filters.category.trim())
    if (filters.skill?.trim()) params.set('skill', filters.skill.trim())
    if (filters.featured) params.set('featured', '1')
    if (filters.published_after) params.set('published_after', filters.published_after)
    if (filters.published_before) params.set('published_before', filters.published_before)
    if (filters.min_compensation) params.set('min_compensation', filters.min_compensation)
    if (filters.max_compensation) params.set('max_compensation', filters.max_compensation)
    if (filters.seniority) params.set('seniority', filters.seniority)
    if (filters.contract) params.set('contract', filters.contract)
    if (filters.sort) params.set('sort', filters.sort)
    if (filters.sort && filters.direction) params.set('direction', filters.direction)
    if (filters.page && filters.page > 1) params.set('page', String(filters.page))

    try {
      const response = await apiClient.get<JobListingResponse>(`/jobs?${params.toString()}`, {
        signal: controller.signal,
      })
      jobs.value = response.data
      meta.value = response.meta ?? null
      searchMetadata.value = response.search ?? null
    } catch (error) {
      if (controller.signal.aborted) return
      jobs.value = []
      meta.value = null
      searchMetadata.value = null
      errorMessage.value =
        error instanceof ApiError
          ? error.message
          : translate('Prostih mest trenutno ni mogoče naložiti.')
    } finally {
      if (requestId === requestSequence) isLoading.value = false
    }
  }

  watch(kind, () => void load(initialFilters), { immediate: true })
  onBeforeUnmount(() => activeController?.abort())

  return { jobs, meta, searchMetadata, isLoading, errorMessage, load }
}
