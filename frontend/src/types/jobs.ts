export type JobKind = 'student' | 'career'
export type Workplace = 'remote' | 'hybrid' | 'on_site'

export interface TaxonomyItem {
  id: number
  name: string
  slug: string
}

export interface CompanySummary {
  id: number
  name: string
  logo_url: string | null
  verified: boolean
}

export interface JobSummary {
  id: number
  slug: string
  title: string
  type: JobKind
  location: string
  workplace: Workplace
  compensation: string | null
  published_at: string
  featured: boolean
  company: CompanySummary
  skills: string[]
}

export interface StudentJobDetails {
  gross_hourly_rate: string | number
  estimated_net_hourly_rate: string | number | null
  work_type?: 'temporary' | 'recurring'
  student_status_required?: boolean
  minimum_age?: number | null
  weekly_hours: number | null
  schedule: string | null
  start_date: string | null
  end_date: string | null
  referral_required: boolean
  paid_training: boolean
}

export interface CareerJobDetails {
  salary_min: string | number | null
  salary_max: string | number | null
  salary_basis: string
  salary_type?: 'gross' | 'net'
  employment_type: string
  contract_type: string
  seniority_level: string
  experience_years: number | null
  benefits: string[] | null
  probation_months: number | null
  application_deadline: string | null
}

export interface JobDetail extends JobSummary {
  description: string
  category: TaxonomyItem | string | null
  details: StudentJobDetails | CareerJobDetails | null
  expires_at?: string | null
}

export interface JobTaxonomies {
  categories: TaxonomyItem[]
  locations: TaxonomyItem[]
  skills: TaxonomyItem[]
}
