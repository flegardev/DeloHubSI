import type {
  CompanyStatus,
  CompanyVerificationReview,
  EmployerJob,
  EmployerJobStatus,
} from './employer'

export type JobModerationStatus = 'pending' | 'approved' | 'rejected'

export interface AdminUserSummary {
  id: number
  name: string
  email?: string
}

export interface AdminCompany {
  id: number
  name: string
  slug: string
  registration_number: string | null
  description: string | null
  website: string | null
  logo_url: string | null
  verification_status: CompanyStatus
  verified: boolean
  verified_at: string | null
  created_at: string
  updated_at?: string
  owner?: AdminUserSummary | null
  latest_verification: CompanyVerificationReview | null
}

export interface JobModerator {
  id: number
  name: string
}

export interface AdminJob extends EmployerJob {
  status: EmployerJobStatus
  moderation_status: JobModerationStatus
  moderation_note: string | null
  moderated_at: string | null
  moderator: JobModerator | null
  company: {
    id: number
    name: string
    logo_url?: string | null
    verified?: boolean
  }
}

export interface AdminOverview {
  pending_companies: number
  pending_jobs: number
  verified_companies: number
  approved_jobs: number
  total_users?: number
  audit_logs_today?: number
}

export interface AdminAuditLog {
  id: number
  action: string
  description?: string | null
  auditable_type?: string | null
  auditable_id?: number | null
  subject_type?: string | null
  subject_id?: number | null
  actor: AdminUserSummary | null
  metadata?: Record<string, unknown> | null
  created_at: string
}

export interface AdminQueueQuery {
  page?: number
  search?: string
  status?: string
}

export interface ApproveModerationPayload {
  note?: string
}

export interface RejectModerationPayload {
  reason: string
}
