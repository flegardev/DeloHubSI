import type { CompanyStatus } from '@/types/employer'
import type { JobModerationStatus } from '@/types/admin'
import { formatDateValue, translate } from '@/i18n'

export const companyVerificationLabels: Record<CompanyStatus, string> = {
  pending: 'V pregledu',
  verified: 'Potrjeno',
  rejected: 'Zavrnjeno',
}

export const companyVerificationClasses: Record<CompanyStatus, string> = {
  pending: 'bg-amber-50 text-amber-800',
  verified: 'bg-emerald-50 text-emerald-700',
  rejected: 'bg-rose-50 text-rose-700',
}

export const jobModerationLabels: Record<JobModerationStatus, string> = {
  pending: 'V pregledu',
  approved: 'Odobreno',
  rejected: 'Zavrnjeno',
}

export const jobModerationClasses: Record<JobModerationStatus, string> = {
  pending: 'bg-amber-50 text-amber-800',
  approved: 'bg-emerald-50 text-emerald-700',
  rejected: 'bg-rose-50 text-rose-700',
}

export function formatAdminDate(value: string | null | undefined, includeTime = true): string {
  if (!value) return translate('Ni podatka')
  return formatDateValue(value, includeTime ? 'dateTime' : 'short')
}

export function displayTaxonomy(value: string | { name: string } | null | undefined): string {
  if (!value) return translate('Ni določeno')
  return typeof value === 'string' ? value : value.name
}
