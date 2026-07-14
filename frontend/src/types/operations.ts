import type { ApplicationStatus } from './applications'
import type { PaginationMeta } from './api'
import type { UserRole } from './auth'
import type { TaxonomyItem } from './jobs'
import type { PrivacyRequest, PrivacyRequestStatus, PrivacyRequestType } from './privacy'

export interface ApplicationMessageSender {
  id: number
  name: string
  role: UserRole | null
}

export interface ApplicationMessage {
  id: number
  body: string
  sender: ApplicationMessageSender
  read_at: string | null
  created_at: string | null
}

export interface ApplicationMessagePage {
  data: ApplicationMessage[]
  meta?: PaginationMeta
}

export type ReportTargetType = 'job' | 'company' | 'application'
export type ReportCategory = 'spam' | 'fraud' | 'discrimination' | 'privacy' | 'other'
export type ReportStatus = 'open' | 'reviewing' | 'resolved' | 'dismissed'

export interface ReportPerson {
  id: number
  name: string
  email?: string
}

export interface AbuseReport {
  id: number
  reference: string
  target_type: ReportTargetType
  target_id: number
  category: ReportCategory
  details: string
  status: ReportStatus
  reporter?: ReportPerson | null
  resolver?: ReportPerson | null
  resolution_note: string | null
  resolved_at: string | null
  created_at: string | null
}

export interface CreateReportPayload {
  target_type: ReportTargetType
  target_id: number
  category: ReportCategory
  details: string
}

export interface ReviewReportPayload {
  status: Exclude<ReportStatus, 'open'>
  resolution_note?: string | null
}

export interface JobAnalyticsDaily {
  date: string
  views: number
  applications: number
}

export interface JobAnalytics {
  job_id: number
  range_days: number
  views: number
  applications: number
  conversion_rate: number | null
  status_breakdown: Partial<Record<ApplicationStatus, number>>
  daily: JobAnalyticsDaily[]
}

export interface AdminManagedUser {
  id: number
  name: string
  email: string
  role: UserRole
  email_verified: boolean
  suspended_at: string | null
  suspension_reason: string | null
  anonymized_at: string | null
  created_at: string | null
}

export interface AdminPrivacyRequestCandidate {
  id: number
  name: string
  email: string
  anonymized_at: string | null
}

export interface AdminPrivacyRequest extends PrivacyRequest {
  candidate: AdminPrivacyRequestCandidate | null
}

export interface AdminPrivacyRequestFilters {
  type?: PrivacyRequestType
  status?: PrivacyRequestStatus
  candidateId?: number
  requestedFrom?: string
  requestedTo?: string
  page?: number
  perPage?: number
}

export type TaxonomyType = 'categories' | 'locations' | 'skills'

export interface AdminTaxonomyItem extends TaxonomyItem {
  region?: string | null
}

export interface TaxonomyPayload {
  name: string
  slug?: string | null
  region?: string | null
}

export type PlatformSettingValue = string | number | boolean | null

export interface PlatformSetting {
  key: string
  value: PlatformSettingValue
  is_public: boolean
  updated_at: string | null
}

export type DependencyStatus = 'ok' | 'down' | 'not_configured' | 'outbox_monitored'

export interface AdminSystemOverview {
  status: 'ok' | 'degraded'
  dependencies: {
    database: DependencyStatus
    redis: DependencyStatus
    elasticsearch: DependencyStatus
    rabbitmq: DependencyStatus
  }
  queues: {
    pending: number
    failed: number
    outbox_pending: number | null
  }
  timestamp: string
}

export interface FailedJob {
  id: number
  uuid: string
  connection: string
  queue: string
  error: string
  failed_at: string
}
