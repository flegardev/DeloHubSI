import type { PaginationMeta } from './api'
import type { JobKind, JobSummary, TaxonomyItem, Workplace } from './jobs'

export type JobAlertFrequency = 'daily' | 'weekly'

export interface SavedJob {
  id: number
  job_id: number
  saved_at: string
  job: JobSummary
}

export interface SavedJobPage {
  data: SavedJob[]
  meta: PaginationMeta | null
}

export interface JobAlert {
  id: number
  name: string
  keywords: string | null
  job_type: JobKind | null
  workplace: Workplace | null
  category_id: number | null
  location_id: number | null
  frequency: JobAlertFrequency
  is_active: boolean
  category: TaxonomyItem | null
  location: TaxonomyItem | null
  last_checked_at: string | null
  next_run_at: string | null
  last_sent_at: string | null
  last_match_count: number
  created_at: string
  updated_at: string
}

export interface JobAlertPayload {
  name: string
  keywords: string | null
  job_type: JobKind | null
  workplace: Workplace | null
  category_id: number | null
  location_id: number | null
  frequency: JobAlertFrequency
  is_active: boolean
}

export type UpdateJobAlertPayload = Partial<JobAlertPayload>

export interface NotificationJob {
  id: number
  slug: string
  title: string
  company: string
  location: string
  url: string
}

export interface CandidateNotification {
  id: string
  kind: 'job_alert_matches'
  alert_name: string
  match_count: number
  type: string
  title: string
  message: string
  job_alert_id: number | null
  matched_count: number
  jobs: NotificationJob[]
  read_at: string | null
  created_at: string
}

export interface CandidateNotificationPage {
  data: CandidateNotification[]
  meta: PaginationMeta | null
}
