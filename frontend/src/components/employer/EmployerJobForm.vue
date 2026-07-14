<script setup lang="ts">
import { computed, reactive } from 'vue'
import type { FieldErrors } from '@/types/api'
import type {
  CareerDetailsPayload,
  CreateJobPayload,
  EmployerCompany,
  EmployerJob,
  StudentDetailsPayload,
} from '@/types/employer'
import type { JobKind, JobTaxonomies, Workplace } from '@/types/jobs'

const props = defineProps<{
  companies: EmployerCompany[]
  taxonomies: JobTaxonomies
  submitting: boolean
  errors: FieldErrors
  initialJob: EmployerJob | null
}>()
const emit = defineEmits<{ save: [payload: CreateJobPayload]; cancel: [] }>()

interface JobFormState {
  company_id: string
  type: JobKind
  title: string
  description: string
  category_id: string
  location_id: string
  workplace: Workplace
  expires_at: string
  skill_ids: number[]
  gross_hourly_rate: string
  estimated_net_hourly_rate: string
  weekly_hours: string
  schedule: string
  start_date: string
  end_date: string
  referral_required: boolean
  paid_training: boolean
  salary_min: string
  salary_max: string
  salary_basis: string
  employment_type: string
  contract_type: string
  seniority_level: string
  experience_years: string
  benefits: string
  probation_months: string
  application_deadline: string
}

function dateInput(value: string | null | undefined): string {
  return value ? value.slice(0, 10) : ''
}

function detailValue(details: EmployerJob['details'], key: string): unknown {
  if (!details || !(key in details)) return null
  return details[key as keyof typeof details]
}

function asInputValue(value: unknown): string {
  return value === null || value === undefined ? '' : String(value)
}

function asBenefitsInput(value: unknown): string {
  return Array.isArray(value) ? value.join('\n') : asInputValue(value)
}

function initialSkillIds(job: EmployerJob | null): number[] {
  if (!job) return []
  if (job.skill_ids) return [...job.skill_ids]
  if (!job.skills) return []

  return job.skills.flatMap((skill) => {
    if (typeof skill !== 'string') return [skill.id]
    const match = props.taxonomies.skills.find((item) => item.name === skill)
    return match ? [match.id] : []
  })
}

const initial = props.initialJob
const details = initial?.details
const form = reactive<JobFormState>({
  company_id: String(initial?.company_id ?? props.companies[0]?.id ?? ''),
  type: initial?.type ?? 'student',
  title: initial?.title ?? '',
  description: initial?.description ?? '',
  category_id: String(initial?.category_id ?? ''),
  location_id: String(initial?.location_id ?? ''),
  workplace: initial?.workplace ?? 'on_site',
  expires_at: dateInput(initial?.expires_at),
  skill_ids: initialSkillIds(initial),
  gross_hourly_rate: asInputValue(detailValue(details, 'gross_hourly_rate')),
  estimated_net_hourly_rate: asInputValue(detailValue(details, 'estimated_net_hourly_rate')),
  weekly_hours: asInputValue(detailValue(details, 'weekly_hours')),
  schedule: asInputValue(detailValue(details, 'schedule')),
  start_date: dateInput(asInputValue(detailValue(details, 'start_date'))),
  end_date: dateInput(asInputValue(detailValue(details, 'end_date'))),
  referral_required: Boolean(detailValue(details, 'referral_required')),
  paid_training: Boolean(detailValue(details, 'paid_training')),
  salary_min: asInputValue(detailValue(details, 'salary_min')),
  salary_max: asInputValue(detailValue(details, 'salary_max')),
  salary_basis: asInputValue(detailValue(details, 'salary_basis')) || 'monthly',
  employment_type: asInputValue(detailValue(details, 'employment_type')) || 'full_time',
  contract_type: asInputValue(detailValue(details, 'contract_type')) || 'permanent',
  seniority_level: asInputValue(detailValue(details, 'seniority_level')) || 'entry',
  experience_years: asInputValue(detailValue(details, 'experience_years')),
  benefits: asBenefitsInput(detailValue(details, 'benefits')),
  probation_months: asInputValue(detailValue(details, 'probation_months')),
  application_deadline: dateInput(asInputValue(detailValue(details, 'application_deadline'))),
})

const isEditing = computed(() => props.initialJob !== null)

function optionalNumber(value: string | number): number | undefined {
  return String(value).trim() === '' ? undefined : Number(value)
}

function optionalText(value: string): string | undefined {
  const trimmed = value.trim()
  return trimmed || undefined
}

function submit() {
  const common = {
    company_id: Number(form.company_id),
    title: form.title.trim(),
    description: form.description.trim(),
    category_id: Number(form.category_id),
    location_id: Number(form.location_id),
    workplace: form.workplace,
    skill_ids: [...form.skill_ids],
    ...(form.expires_at ? { expires_at: form.expires_at } : {}),
  }

  if (form.type === 'student') {
    const estimatedNetHourlyRate = optionalNumber(form.estimated_net_hourly_rate)
    const weeklyHours = optionalNumber(form.weekly_hours)
    const schedule = optionalText(form.schedule)
    const details: StudentDetailsPayload = {
      gross_hourly_rate: Number(form.gross_hourly_rate),
      referral_required: form.referral_required,
      paid_training: form.paid_training,
      ...(estimatedNetHourlyRate === undefined
        ? {}
        : { estimated_net_hourly_rate: estimatedNetHourlyRate }),
      ...(weeklyHours === undefined ? {} : { weekly_hours: weeklyHours }),
      ...(schedule ? { schedule } : {}),
      ...(form.start_date ? { start_date: form.start_date } : {}),
      ...(form.end_date ? { end_date: form.end_date } : {}),
    }
    emit('save', { ...common, type: 'student', student_details: details })
    return
  }

  const salaryMin = optionalNumber(form.salary_min)
  const salaryMax = optionalNumber(form.salary_max)
  const experienceYears = optionalNumber(form.experience_years)
  const probationMonths = optionalNumber(form.probation_months)
  const benefits = optionalText(form.benefits)
  const details: CareerDetailsPayload = {
    salary_basis: form.salary_basis,
    employment_type: form.employment_type,
    contract_type: form.contract_type,
    seniority_level: form.seniority_level,
    ...(salaryMin === undefined ? {} : { salary_min: salaryMin }),
    ...(salaryMax === undefined ? {} : { salary_max: salaryMax }),
    ...(experienceYears === undefined ? {} : { experience_years: experienceYears }),
    ...(benefits
      ? {
          benefits: form.benefits
            .split(/[,\n]/)
            .map((benefit) => benefit.trim())
            .filter(Boolean),
        }
      : {}),
    ...(probationMonths === undefined ? {} : { probation_months: probationMonths }),
    ...(form.application_deadline ? { application_deadline: form.application_deadline } : {}),
  }
  emit('save', { ...common, type: 'career', career_details: details })
}
</script>

<template>
  <section
    class="rounded-[1.75rem] border border-slate-200 bg-white p-6 shadow-card sm:p-9"
    aria-labelledby="job-form-title"
  >
    <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
      <div>
        <span class="eyebrow">{{ isEditing ? 'Urejanje osnutka' : 'Nov oglas' }}</span>
        <h2 id="job-form-title" class="mt-3 text-2xl font-black tracking-[-0.035em] text-slate-900">
          {{ isEditing ? `Uredi: ${initialJob?.title}` : 'Pripravite nov osnutek' }}
        </h2>
        <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-500">
          {{
            $t(
              'Osnutek ni javno viden. Pred objavo dodajte datum poteka in vse podatke, ki kandidatu pomagajo sprejeti dobro odločitev.',
            )
          }}
        </p>
      </div>
      <button v-if="isEditing" class="btn-ghost shrink-0" type="button" @click="$emit('cancel')">
        {{ $t('Prekliči urejanje') }}
      </button>
    </div>

    <form class="mt-8 space-y-8" @submit.prevent="submit">
      <fieldset>
        <legend class="form-label">{{ $t('Vrsta oglasa') }}</legend>
        <div class="grid gap-3 sm:grid-cols-2">
          <label class="cursor-pointer">
            <input
              v-model="form.type"
              class="peer sr-only"
              type="radio"
              value="student"
              :disabled="isEditing"
            />
            <span
              class="flex min-h-20 items-center gap-3 rounded-2xl border border-slate-200 p-4 transition peer-checked:border-brand-500 peer-checked:bg-brand-50 peer-focus-visible:ring-3 peer-focus-visible:ring-brand-200"
            >
              <span class="grid size-10 place-items-center rounded-xl bg-white text-xl shadow-sm"
                >🎓</span
              >
              <span
                ><strong class="block text-sm text-slate-900">{{ $t('Študentsko delo') }}</strong
                ><small class="text-xs text-slate-500">{{
                  $t('Urna postavka in prilagodljiv urnik')
                }}</small></span
              >
            </span>
          </label>
          <label class="cursor-pointer">
            <input
              v-model="form.type"
              class="peer sr-only"
              type="radio"
              value="career"
              :disabled="isEditing"
            />
            <span
              class="flex min-h-20 items-center gap-3 rounded-2xl border border-slate-200 p-4 transition peer-checked:border-brand-500 peer-checked:bg-brand-50 peer-focus-visible:ring-3 peer-focus-visible:ring-brand-200"
            >
              <span class="grid size-10 place-items-center rounded-xl bg-white text-xl shadow-sm"
                >💼</span
              >
              <span
                ><strong class="block text-sm text-slate-900">{{
                  $t('Karierna zaposlitev')
                }}</strong
                ><small class="text-xs text-slate-500">{{
                  $t('Pogodba, plača in senioriteta')
                }}</small></span
              >
            </span>
          </label>
        </div>
      </fieldset>

      <fieldset class="grid gap-5 sm:grid-cols-2">
        <legend class="mb-5 text-base font-black text-slate-900">
          {{ $t('Osnovni podatki') }}
        </legend>
        <div>
          <label class="form-label" for="job-company">{{ $t('Podjetje') }}</label>
          <select
            id="job-company"
            v-model="form.company_id"
            class="form-input disabled:bg-slate-100 disabled:text-slate-500"
            required
            :disabled="isEditing"
          >
            <option v-for="company in companies" :key="company.id" :value="String(company.id)">
              {{ company.name }}
            </option>
          </select>
        </div>
        <div>
          <label class="form-label" for="job-title">{{ $t('Naziv delovnega mesta') }}</label>
          <input
            id="job-title"
            v-model="form.title"
            class="form-input"
            required
            maxlength="160"
            :placeholder="$t('npr. Vue razvijalec')"
            :aria-invalid="Boolean(errors.title)"
          />
          <p v-if="errors.title?.[0]" class="mt-1.5 text-xs font-semibold text-rose-600">
            {{ errors.title[0] }}
          </p>
        </div>
        <div>
          <label class="form-label" for="job-category">{{ $t('Kategorija') }}</label>
          <select
            id="job-category"
            v-model="form.category_id"
            class="form-input"
            required
            :aria-invalid="Boolean(errors.category_id)"
          >
            <option value="" disabled>{{ $t('Izberite kategorijo') }}</option>
            <option
              v-for="category in taxonomies.categories"
              :key="category.id"
              :value="String(category.id)"
            >
              {{ $t(category.name) }}
            </option>
          </select>
        </div>
        <div>
          <label class="form-label" for="job-location">{{ $t('Lokacija') }}</label>
          <select
            id="job-location"
            v-model="form.location_id"
            class="form-input"
            required
            :aria-invalid="Boolean(errors.location_id)"
          >
            <option value="" disabled>{{ $t('Izberite lokacijo') }}</option>
            <option
              v-for="location in taxonomies.locations"
              :key="location.id"
              :value="String(location.id)"
            >
              {{ $t(location.name) }}
            </option>
          </select>
        </div>
        <div>
          <label class="form-label" for="job-workplace">{{ $t('Način dela') }}</label>
          <select id="job-workplace" v-model="form.workplace" class="form-input" required>
            <option value="on_site">{{ $t('Na lokaciji') }}</option>
            <option value="hybrid">{{ $t('Hibridno') }}</option>
            <option value="remote">{{ $t('Na daljavo') }}</option>
          </select>
        </div>
        <div>
          <label class="form-label" for="job-expires">{{ $t('Datum poteka oglasa') }}</label>
          <input id="job-expires" v-model="form.expires_at" class="form-input" type="date" />
        </div>
        <div class="sm:col-span-2">
          <label class="form-label" for="job-description">{{ $t('Opis dela') }}</label>
          <textarea
            id="job-description"
            v-model="form.description"
            class="form-input min-h-44 resize-y"
            required
            minlength="20"
            maxlength="12000"
            :placeholder="$t('Opišite naloge, ekipo, pričakovanja in kaj ponujate.')"
            :aria-invalid="Boolean(errors.description)"
          />
          <p v-if="errors.description?.[0]" class="mt-1.5 text-xs font-semibold text-rose-600">
            {{ errors.description[0] }}
          </p>
        </div>
      </fieldset>

      <fieldset v-if="form.type === 'student'" class="grid gap-5 sm:grid-cols-2">
        <legend class="mb-5 text-base font-black text-slate-900">
          {{ $t('Pogoji študentskega dela') }}
        </legend>
        <div>
          <label class="form-label" for="student-gross-rate">{{
            $t('Bruto urna postavka (€)')
          }}</label>
          <input
            id="student-gross-rate"
            v-model="form.gross_hourly_rate"
            class="form-input"
            type="number"
            inputmode="decimal"
            min="4"
            max="100"
            step="0.01"
            required
            :aria-invalid="Boolean(errors['student_details.gross_hourly_rate'])"
          />
          <p
            v-if="errors['student_details.gross_hourly_rate']?.[0]"
            class="mt-1.5 text-xs font-semibold text-rose-600"
          >
            {{ errors['student_details.gross_hourly_rate'][0] }}
          </p>
        </div>
        <div>
          <label class="form-label" for="student-net-rate">{{
            $t('Ocenjena neto postavka (€)')
          }}</label>
          <input
            id="student-net-rate"
            v-model="form.estimated_net_hourly_rate"
            class="form-input"
            type="number"
            inputmode="decimal"
            min="0"
            :max="form.gross_hourly_rate || undefined"
            step="0.01"
          />
        </div>
        <div>
          <label class="form-label" for="student-hours">{{ $t('Ur na teden') }}</label>
          <input
            id="student-hours"
            v-model="form.weekly_hours"
            class="form-input"
            type="number"
            inputmode="numeric"
            min="1"
            max="40"
          />
        </div>
        <div>
          <label class="form-label" for="student-schedule">{{ $t('Urnik') }}</label>
          <input
            id="student-schedule"
            v-model="form.schedule"
            class="form-input"
            maxlength="255"
            :placeholder="$t('npr. dopoldne, po dogovoru')"
          />
        </div>
        <div>
          <label class="form-label" for="student-start">{{ $t('Začetek dela') }}</label>
          <input id="student-start" v-model="form.start_date" class="form-input" type="date" />
        </div>
        <div>
          <label class="form-label" for="student-end">{{ $t('Konec dela') }}</label>
          <input
            id="student-end"
            v-model="form.end_date"
            class="form-input"
            type="date"
            :min="form.start_date || undefined"
          />
        </div>
        <div class="sm:col-span-2 grid gap-3 sm:grid-cols-2">
          <label
            class="flex cursor-pointer items-start gap-3 rounded-xl bg-slate-50 p-4 text-sm font-semibold text-slate-700"
          >
            <input
              v-model="form.referral_required"
              class="mt-0.5 size-4 accent-brand-600"
              type="checkbox"
            />
            {{ $t('Potrebna je študentska napotnica') }}
          </label>
          <label
            class="flex cursor-pointer items-start gap-3 rounded-xl bg-slate-50 p-4 text-sm font-semibold text-slate-700"
          >
            <input
              v-model="form.paid_training"
              class="mt-0.5 size-4 accent-brand-600"
              type="checkbox"
            />
            {{ $t('Uvajanje je plačano') }}
          </label>
        </div>
      </fieldset>

      <fieldset v-else class="grid gap-5 sm:grid-cols-2">
        <legend class="mb-5 text-base font-black text-slate-900">
          {{ $t('Pogoji zaposlitve') }}
        </legend>
        <div>
          <label class="form-label" for="career-salary-min">{{ $t('Plača od (€)') }}</label>
          <input
            id="career-salary-min"
            v-model="form.salary_min"
            class="form-input"
            type="number"
            inputmode="decimal"
            min="500"
            max="1000000"
            step="0.01"
          />
        </div>
        <div>
          <label class="form-label" for="career-salary-max">{{ $t('Plača do (€)') }}</label>
          <input
            id="career-salary-max"
            v-model="form.salary_max"
            class="form-input"
            type="number"
            inputmode="decimal"
            min="500"
            max="1000000"
            step="0.01"
          />
        </div>
        <div>
          <label class="form-label" for="career-salary-basis">{{ $t('Obdobje plače') }}</label>
          <select id="career-salary-basis" v-model="form.salary_basis" class="form-input" required>
            <option value="monthly">{{ $t('Mesečno') }}</option>
            <option value="annual">{{ $t('Letno') }}</option>
          </select>
        </div>
        <div>
          <label class="form-label" for="career-employment">{{ $t('Obseg dela') }}</label>
          <select id="career-employment" v-model="form.employment_type" class="form-input" required>
            <option value="full_time">{{ $t('Polni delovni čas') }}</option>
            <option value="part_time">{{ $t('Krajši delovni čas') }}</option>
          </select>
        </div>
        <div>
          <label class="form-label" for="career-contract">{{ $t('Vrsta pogodbe') }}</label>
          <select id="career-contract" v-model="form.contract_type" class="form-input" required>
            <option value="permanent">{{ $t('Nedoločen čas') }}</option>
            <option value="fixed_term">{{ $t('Določen čas') }}</option>
          </select>
        </div>
        <div>
          <label class="form-label" for="career-seniority">{{ $t('Raven') }}</label>
          <select id="career-seniority" v-model="form.seniority_level" class="form-input" required>
            <option value="entry">{{ $t('Začetna') }}</option>
            <option value="mid">{{ $t('Samostojna') }}</option>
            <option value="senior">{{ $t('Višja') }}</option>
            <option value="lead">{{ $t('Vodstvena') }}</option>
          </select>
        </div>
        <div>
          <label class="form-label" for="career-experience">{{ $t('Leta izkušenj') }}</label>
          <input
            id="career-experience"
            v-model="form.experience_years"
            class="form-input"
            type="number"
            inputmode="numeric"
            min="0"
            max="50"
          />
        </div>
        <div>
          <label class="form-label" for="career-probation">{{
            $t('Poskusna doba (mesecev)')
          }}</label>
          <input
            id="career-probation"
            v-model="form.probation_months"
            class="form-input"
            type="number"
            inputmode="numeric"
            min="0"
            max="24"
          />
        </div>
        <div>
          <label class="form-label" for="career-deadline">{{ $t('Rok prijave') }}</label>
          <input
            id="career-deadline"
            v-model="form.application_deadline"
            class="form-input"
            type="date"
          />
        </div>
        <div class="sm:col-span-2">
          <label class="form-label" for="career-benefits">{{ $t('Ugodnosti') }}</label>
          <textarea
            id="career-benefits"
            v-model="form.benefits"
            class="form-input min-h-28 resize-y"
            maxlength="3000"
            :placeholder="$t('npr. izobraževanja, dodatno zavarovanje, prilagodljiv urnik')"
          />
        </div>
      </fieldset>

      <fieldset>
        <legend class="form-label">{{ $t('Znanja in spretnosti') }}</legend>
        <div class="mt-3 flex flex-wrap gap-2">
          <label v-for="skill in taxonomies.skills" :key="skill.id" class="cursor-pointer">
            <input
              v-model="form.skill_ids"
              class="peer sr-only"
              type="checkbox"
              :value="skill.id"
              :required="form.skill_ids.length === 0"
            />
            <span
              class="inline-flex rounded-lg border border-slate-200 px-3 py-2 text-sm font-semibold text-slate-600 transition peer-checked:border-brand-500 peer-checked:bg-brand-50 peer-checked:text-brand-800 peer-focus-visible:ring-3 peer-focus-visible:ring-brand-200"
            >
              {{ skill.name }}
            </span>
          </label>
        </div>
        <p v-if="errors.skill_ids?.[0]" class="mt-2 text-xs font-semibold text-rose-600">
          {{ errors.skill_ids[0] }}
        </p>
      </fieldset>

      <div
        class="flex flex-col-reverse gap-3 border-t border-slate-100 pt-6 sm:flex-row sm:justify-end"
      >
        <button v-if="isEditing" class="btn-secondary" type="button" @click="$emit('cancel')">
          {{ $t('Prekliči') }}
        </button>
        <button class="btn-primary" type="submit" :disabled="submitting">
          {{
            $t(submitting ? 'Shranjevanje ...' : isEditing ? 'Shrani spremembe' : 'Shrani osnutek')
          }}
        </button>
      </div>
    </form>
  </section>
</template>
