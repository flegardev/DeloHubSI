import type { CareerJobDetails, JobKind, StudentJobDetails, TaxonomyItem, Workplace } from './jobs'

export type CompanyStatus = 'pending' | 'verified' | 'rejected'
export type CompanyMembershipRole = 'owner' | 'manager'
export type CompanyInvitationStatus = 'pending' | 'accepted' | 'revoked' | 'expired'
export type EmployerJobStatus = 'draft' | 'published' | 'paused' | 'closed'
export type EmployerJobModerationStatus = 'pending' | 'approved' | 'rejected'

export interface CompanyVerificationReview {
  id: number
  status: CompanyStatus
  submission_note: string | null
  review_note: string | null
  submitted_at: string | null
  reviewed_at: string | null
  reviewer: { id: number; name: string; email?: string } | null
}

export interface EmployerCompany {
  id: number
  name: string
  registration_number: string | null
  website: string | null
  description: string | null
  logo_url?: string | null
  status?: CompanyStatus
  verification_status?: CompanyStatus
  verified?: boolean
  slug?: string
  latest_verification?: CompanyVerificationReview | null
  verified_at?: string | null
  created_at?: string
  membership_role?: CompanyMembershipRole | null
}

export interface CompanyTeamMember {
  id: number
  user_id: number
  name: string
  email: string
  role: CompanyMembershipRole
  joined_at: string
}

export interface CompanyInvitationCompany {
  id: number
  name: string
  logo_url: string | null
  verified: boolean
}

export interface CompanyInvitation {
  id: number
  email: string
  role: CompanyMembershipRole
  status: CompanyInvitationStatus
  expires_at: string
  accepted_at: string | null
  revoked_at: string | null
  created_at: string | null
  company?: CompanyInvitationCompany
  invited_by?: { id: number; name: string } | null
  accepted_by?: { id: number; name: string } | null
}

export interface CompanyTeam {
  company: Pick<EmployerCompany, 'id' | 'name'>
  membership_role: CompanyMembershipRole | null
  can_manage_team: boolean
  can_invite: boolean
  members: CompanyTeamMember[]
  invitations: CompanyInvitation[]
}

export interface CompanyInvitationPreview {
  company: Pick<EmployerCompany, 'id' | 'name'>
  email_hint: string
  role: CompanyMembershipRole
  status: CompanyInvitationStatus
  expires_at: string
}

export type CompanyInvitationAcceptance = CompanyInvitation & {
  company: CompanyInvitationCompany
}

export interface CreateCompanyPayload {
  name: string
  registration_number?: string
  website?: string
  description?: string
}

export interface SubmitCompanyVerificationPayload {
  registration_number: string
  submission_note?: string
}

export interface EmployerJob {
  id: number
  slug?: string
  company_id: number
  type: JobKind
  title: string
  description: string
  category_id: number
  location_id: number
  workplace: Workplace
  status: EmployerJobStatus
  expires_at: string | null
  expired_at: string | null
  is_public: boolean
  compensation?: string | null
  category?: TaxonomyItem | string | null
  location?: TaxonomyItem | string | null
  skills?: TaxonomyItem[] | string[]
  skill_ids?: number[]
  details?: StudentJobDetails | CareerJobDetails
  published_at?: string | null
  created_at?: string
  updated_at?: string
  applicant_count?: number
  applications_count?: number
  moderation_status?: EmployerJobModerationStatus
  moderation_note?: string | null
  moderated_at?: string | null
  moderator?: { id: number; name: string } | null
}

export interface StudentDetailsPayload {
  gross_hourly_rate: number
  estimated_net_hourly_rate?: number
  weekly_hours?: number
  schedule?: string
  start_date?: string
  end_date?: string
  referral_required: boolean
  paid_training: boolean
}

export interface CareerDetailsPayload {
  salary_min?: number
  salary_max?: number
  salary_basis: string
  employment_type: string
  contract_type: string
  seniority_level: string
  experience_years?: number
  benefits?: string[]
  probation_months?: number
  application_deadline?: string
}

interface BaseJobPayload {
  company_id: number
  type: JobKind
  title: string
  description: string
  category_id: number
  location_id: number
  workplace: Workplace
  expires_at?: string
  skill_ids: number[]
}

export type CreateJobPayload =
  | (BaseJobPayload & { type: 'student'; student_details: StudentDetailsPayload })
  | (BaseJobPayload & { type: 'career'; career_details: CareerDetailsPayload })
