import type { TaxonomyItem } from './jobs'

export type CandidateProfileType = 'student' | 'career' | 'both'
export type ResumeScanStatus = 'pending' | 'clean' | 'infected' | 'error'
export type ApplicationStatus =
  | 'submitted'
  | 'reviewing'
  | 'shortlisted'
  | 'interview'
  | 'offer'
  | 'hired'
  | 'rejected'
  | 'withdrawn'

export interface StudentCandidateProfile {
  school_name: string
  study_program: string
  student_status_valid_until: string | null
}

export interface CareerCandidateProfile {
  current_title: string
  years_experience: number | null
  education_level: string | null
  desired_workplace: string | null
}

export interface CandidateProfile {
  id?: number
  profile_type: CandidateProfileType
  headline: string | null
  bio: string | null
  phone: string | null
  location_id?: number | null
  location?: TaxonomyItem | null
  student_profile: StudentCandidateProfile | null
  career_profile: CareerCandidateProfile | null
  created_at?: string
  updated_at?: string
}

export interface CandidateProfilePayload {
  profile_type: CandidateProfileType
  headline: string | null
  bio: string | null
  phone: string | null
  location_id: number | null
  student_profile?: StudentCandidateProfile
  career_profile?: CareerCandidateProfile
}

export interface CandidateResume {
  id: number
  display_name: string
  original_filename?: string
  mime_type?: string
  size?: number
  size_bytes?: number
  is_default: boolean
  erased_at?: string | null
  scan_status: ResumeScanStatus
  scanned_at: string | null
  created_at: string
  updated_at?: string
}

export interface ResumeDownload {
  url: string
  expires_at: string
}

export interface ApplicationJob {
  id: number
  slug: string
  title: string
  type?: 'student' | 'career'
  location?: string
  company?: {
    id?: number
    name: string
    logo_url?: string | null
  }
}

export interface ApplicationStatusEvent {
  id?: number
  from_status?: ApplicationStatus | null
  to_status?: ApplicationStatus
  status?: ApplicationStatus
  note?: string | null
  created_at: string
  changed_by?: { id: number; name: string } | null
}

export interface ApplicationResumeSnapshot {
  id: number
  display_name: string
  original_filename?: string
  mime_type?: string
  size_bytes?: number
  is_default?: boolean
  erased_at?: string | null
  scan_status: ResumeScanStatus
  scanned_at: string | null
  download_url?: string | null
  expires_at?: string | null
}

export interface CandidateApplication {
  id: number
  job_id?: number
  status: ApplicationStatus
  cover_message: string | null
  submitted_at: string
  updated_at: string
  withdrawn_at?: string | null
  job: ApplicationJob
  resume?: ApplicationResumeSnapshot | null
  history?: ApplicationStatusEvent[]
}

export interface CreateApplicationPayload {
  resume_id: number
  cover_message?: string
}

export interface ApplicationNote {
  id: number
  body: string
  author?: { id?: number; name: string } | null
  created_at: string
  updated_at?: string
}

export interface EmployerApplicant {
  id?: number
  name: string
  email: string
  phone?: string | null
  headline?: string | null
  location?: TaxonomyItem | string | null
  profile?: CandidateProfile | null
}

export interface EmployerApplication {
  id: number
  job_id?: number
  status: ApplicationStatus
  cover_message: string | null
  submitted_at: string
  updated_at: string
  applicant?: EmployerApplicant
  candidate?: EmployerApplicant
  job?: ApplicationJob
  resume?: ApplicationResumeSnapshot | null
  history?: ApplicationStatusEvent[]
  notes?: ApplicationNote[]
}

export interface UpdateApplicationStatusPayload {
  status: ApplicationStatus
  note?: string
}
