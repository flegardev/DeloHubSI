import type { ApplicationStatus } from '@/types/applications'
import { formatDateValue, translate } from '@/i18n'

export const applicationStatusLabels: Record<ApplicationStatus, string> = {
  submitted: 'Oddana',
  reviewing: 'V pregledu',
  shortlisted: 'Ožji izbor',
  interview: 'Razgovor',
  offer: 'Ponudba',
  hired: 'Sprejet/a',
  rejected: 'Zavrnjena',
  withdrawn: 'Umaknjena',
}

export const applicationStatusClasses: Record<ApplicationStatus, string> = {
  submitted: 'bg-brand-50 text-brand-700',
  reviewing: 'bg-sky-50 text-sky-700',
  shortlisted: 'bg-violet-50 text-violet-700',
  interview: 'bg-amber-50 text-amber-800',
  offer: 'bg-orange-50 text-orange-700',
  hired: 'bg-emerald-50 text-emerald-700',
  rejected: 'bg-rose-50 text-rose-700',
  withdrawn: 'bg-slate-100 text-slate-600',
}

export const activeApplicationStatuses: ApplicationStatus[] = [
  'submitted',
  'reviewing',
  'shortlisted',
  'interview',
  'offer',
]

export const employerStatusTransitions: Record<ApplicationStatus, ApplicationStatus[]> = {
  submitted: ['reviewing', 'rejected'],
  reviewing: ['shortlisted', 'rejected'],
  shortlisted: ['interview', 'rejected'],
  interview: ['offer', 'rejected'],
  offer: ['hired', 'rejected'],
  hired: [],
  rejected: [],
  withdrawn: [],
}

export function formatApplicationDate(value: string | null | undefined): string {
  if (!value) return translate('Ni podatka')
  return formatDateValue(value, 'dateTime')
}

export function applicationEventStatus(event: {
  status?: ApplicationStatus
  to_status?: ApplicationStatus
}): ApplicationStatus | null {
  return event.to_status ?? event.status ?? null
}
