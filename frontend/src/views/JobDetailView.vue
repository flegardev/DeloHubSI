<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import StatusPanel from '@/components/StatusPanel.vue'
import JobApplicationPanel from '@/components/jobs/JobApplicationPanel.vue'
import ReportJobAction from '@/components/jobs/ReportJobAction.vue'
import SaveJobButton from '@/components/jobs/SaveJobButton.vue'
import { ApiError } from '@/api/client'
import { jobsApi } from '@/api/jobs'
import { setDocumentMetadata } from '@/router/metadata'
import type { CareerJobDetails, JobDetail, StudentJobDetails } from '@/types/jobs'
import { formatCurrencyValue, formatDateValue, formatNumberValue, translate } from '@/i18n'

const route = useRoute()
const job = ref<JobDetail | null>(null)
const isLoading = ref(true)
const errorMessage = ref('')
let controller: AbortController | null = null

const listingRoute = computed(() =>
  job.value?.type === 'student' ? '/student-jobs' : '/career-jobs',
)
const categoryName = computed(() => {
  if (!job.value?.category) return translate('Brez kategorije')
  const name = typeof job.value.category === 'string' ? job.value.category : job.value.category.name
  return translate(name)
})
const companyInitials = computed(() =>
  (job.value?.company.name ?? '')
    .split(/\s+/)
    .slice(0, 2)
    .map((part) => part[0])
    .join('')
    .toUpperCase(),
)

const workplaceLabels = {
  remote: 'Na daljavo',
  hybrid: 'Hibridno',
  on_site: 'Na lokaciji',
} as const

const studentDetails = computed(() =>
  job.value?.type === 'student' ? (job.value.details as StudentJobDetails) : null,
)
const careerDetails = computed(() =>
  job.value?.type === 'career' ? (job.value.details as CareerJobDetails) : null,
)

function formatDate(value: string | null | undefined): string {
  return value ? formatDateValue(value, 'long') : translate('Ni določeno')
}

function formatMoney(value: string | number | null | undefined): string {
  if (value === null || value === undefined || value === '') return translate('Ni določeno')
  const amount = Number(value)
  if (Number.isNaN(amount)) return String(value)
  return formatCurrencyValue(amount)
}

function formatSalaryRange(
  minimum: string | number | null | undefined,
  maximum: string | number | null | undefined,
): string {
  if (minimum !== null && minimum !== undefined && maximum !== null && maximum !== undefined) {
    return `${formatMoney(minimum)}–${formatMoney(maximum)}`
  }
  if (minimum !== null && minimum !== undefined) {
    return translate('Od {amount}', { amount: formatMoney(minimum) })
  }
  if (maximum !== null && maximum !== undefined) {
    return translate('Do {amount}', { amount: formatMoney(maximum) })
  }
  return translate('Ni določeno')
}

const salaryPeriodLabels: Record<string, string> = { monthly: 'mesečno', annual: 'letno' }
const salaryTypeLabels: Record<string, string> = { gross: 'bruto', net: 'neto' }
const employmentTypeLabels: Record<string, string> = {
  full_time: 'Polni delovni čas',
  part_time: 'Krajši delovni čas',
}
const contractTypeLabels: Record<string, string> = {
  permanent: 'Nedoločen čas',
  fixed_term: 'Določen čas',
}
const seniorityLabels: Record<string, string> = {
  entry: 'Začetna raven',
  mid: 'Samostojna raven',
  senior: 'Višja raven',
  lead: 'Vodstvena raven',
}

async function loadJob() {
  controller?.abort()
  const requestController = new AbortController()
  controller = requestController
  isLoading.value = true
  errorMessage.value = ''
  job.value = null

  try {
    const slug = String(route.params.slug)
    job.value = await jobsApi.getDetail(slug, { signal: requestController.signal })
    setDocumentMetadata({
      title: job.value.title,
      description: job.value.description.replace(/\s+/g, ' ').trim().slice(0, 160),
      canonicalPath: route.path,
      type: 'article',
    })
  } catch (error) {
    if (requestController.signal.aborted) return
    errorMessage.value =
      error instanceof ApiError
        ? error.status === 404
          ? translate('Ta oglas ne obstaja ali ni več javno objavljen.')
          : error.message
        : translate('Oglasa trenutno ni mogoče naložiti.')
  } finally {
    if (!requestController.signal.aborted) isLoading.value = false
  }
}

watch(() => route.params.slug, loadJob, { immediate: true })
onBeforeUnmount(() => controller?.abort())
</script>

<template>
  <main id="main-content" class="detail-page bg-slate-50 pb-24 lg:pb-20">
    <div v-if="isLoading" class="page-container py-12 sm:py-16">
      <StatusPanel status="loading" />
    </div>

    <div v-else-if="errorMessage" class="page-container py-12 sm:py-16">
      <StatusPanel
        status="error"
        :title="$t('Oglasa ni mogoče prikazati')"
        :message="errorMessage"
        @retry="loadJob"
      />
    </div>

    <template v-else-if="job">
      <section class="detail-hero border-b border-slate-200 bg-white py-10 sm:py-14">
        <div class="page-container">
          <RouterLink
            class="focus-ring inline-flex rounded-md text-sm font-bold text-brand-700 hover:text-brand-800"
            :to="listingRoute"
          >
            {{ $t('← Nazaj na oglase') }}
          </RouterLink>

          <div class="mt-8 flex flex-col gap-6 sm:flex-row sm:items-start">
            <div
              class="grid size-16 shrink-0 place-items-center overflow-hidden rounded-2xl border border-slate-200 bg-brand-50 text-lg font-black text-brand-700"
            >
              <img
                v-if="job.company.logo_url"
                :src="job.company.logo_url"
                alt=""
                class="size-full object-cover"
              />
              <span v-else>{{ companyInitials }}</span>
            </div>
            <div class="min-w-0 flex-1">
              <div class="flex flex-wrap items-center gap-2 text-sm font-bold text-slate-500">
                <span>{{ job.company.name }}</span>
                <span v-if="job.company.verified" class="text-emerald-700">{{
                  $t('✓ Preverjeno podjetje')
                }}</span>
              </div>
              <h1
                class="mt-2 max-w-4xl text-3xl font-black leading-tight tracking-[-0.045em] text-slate-950 sm:text-5xl"
              >
                {{ job.title }}
              </h1>
              <div class="mt-5 flex flex-wrap gap-2 text-sm font-semibold text-slate-600">
                <span class="rounded-full bg-slate-100 px-3 py-1.5">{{ job.location }}</span>
                <span class="rounded-full bg-slate-100 px-3 py-1.5">{{
                  $t(workplaceLabels[job.workplace])
                }}</span>
                <span class="rounded-full bg-brand-50 px-3 py-1.5 text-brand-700">{{
                  categoryName
                }}</span>
                <span
                  v-if="job.compensation"
                  class="rounded-full bg-emerald-50 px-3 py-1.5 text-emerald-800"
                  >{{ job.compensation }}</span
                >
              </div>
            </div>
            <div class="w-full sm:w-48 sm:shrink-0">
              <SaveJobButton
                :job-id="job.id"
                :job-slug="job.slug"
                :job-title="job.title"
                check-status
                variant="full"
              />
            </div>
          </div>
        </div>
      </section>

      <div class="page-container mt-8 grid items-start gap-7 lg:grid-cols-[minmax(0,1fr)_340px]">
        <article class="rounded-[1.75rem] border border-slate-200 bg-white p-6 shadow-card sm:p-9">
          <span class="eyebrow">{{ $t('O prostem mestu') }}</span>
          <h2 class="mt-3 text-2xl font-black tracking-[-0.03em] text-slate-900">
            {{ $t('Opis dela') }}
          </h2>
          <p class="mt-5 whitespace-pre-line text-base leading-8 text-slate-600">
            {{ job.description }}
          </p>

          <template v-if="job.skills.length">
            <div class="my-8 h-px bg-slate-100" />
            <h2 class="text-lg font-black text-slate-900">{{ $t('Znanja in spretnosti') }}</h2>
            <ul class="mt-4 flex flex-wrap gap-2" :aria-label="$t('Zahtevana znanja')">
              <li
                v-for="skill in job.skills"
                :key="skill"
                class="rounded-lg bg-slate-100 px-3 py-2 text-sm font-bold text-slate-700"
              >
                {{ skill }}
              </li>
            </ul>
          </template>

          <template v-if="careerDetails?.benefits?.length">
            <div class="my-8 h-px bg-slate-100" />
            <h2 class="text-lg font-black text-slate-900">{{ $t('Ugodnosti') }}</h2>
            <ul class="mt-4 flex flex-wrap gap-2">
              <li
                v-for="benefit in careerDetails.benefits"
                :key="benefit"
                class="rounded-lg bg-emerald-50 px-3 py-2 text-sm font-bold text-emerald-800"
              >
                {{ benefit }}
              </li>
            </ul>
          </template>
        </article>

        <aside class="order-first flex flex-col gap-5 lg:order-none lg:sticky lg:top-28">
          <section class="order-2 rounded-2xl border border-slate-200 bg-white p-6 shadow-card">
            <h2 class="text-lg font-black text-slate-900">{{ $t('Ključni podatki') }}</h2>

            <dl v-if="studentDetails" class="mt-5 divide-y divide-slate-100 text-sm">
              <div class="flex justify-between gap-4 py-3 first:pt-0">
                <dt class="text-slate-500">{{ $t('Bruto urna postavka') }}</dt>
                <dd class="text-right font-extrabold text-slate-900">
                  {{ formatMoney(studentDetails.gross_hourly_rate) }}
                </dd>
              </div>
              <div
                v-if="studentDetails.estimated_net_hourly_rate"
                class="flex justify-between gap-4 py-3"
              >
                <dt class="text-slate-500">{{ $t('Ocenjena neto postavka') }}</dt>
                <dd class="text-right font-bold text-slate-900">
                  {{ formatMoney(studentDetails.estimated_net_hourly_rate) }}
                </dd>
              </div>
              <div class="flex justify-between gap-4 py-3">
                <dt class="text-slate-500">{{ $t('Tedensko ur') }}</dt>
                <dd class="text-right font-bold text-slate-900">
                  {{
                    studentDetails.weekly_hours === null
                      ? $t('Po dogovoru')
                      : formatNumberValue(studentDetails.weekly_hours)
                  }}
                </dd>
              </div>
              <div v-if="studentDetails.schedule" class="flex justify-between gap-4 py-3">
                <dt class="text-slate-500">{{ $t('Urnik') }}</dt>
                <dd class="max-w-44 text-right font-bold text-slate-900">
                  {{ studentDetails.schedule }}
                </dd>
              </div>
              <div
                v-if="studentDetails.student_status_required !== undefined"
                class="flex justify-between gap-4 py-3"
              >
                <dt class="text-slate-500">{{ $t('Status študenta') }}</dt>
                <dd class="text-right font-bold text-slate-900">
                  {{ $t(studentDetails.student_status_required ? 'Zahtevan' : 'Ni zahtevan') }}
                </dd>
              </div>
              <div
                v-if="
                  studentDetails.minimum_age !== null && studentDetails.minimum_age !== undefined
                "
                class="flex justify-between gap-4 py-3"
              >
                <dt class="text-slate-500">{{ $t('Najnižja starost') }}</dt>
                <dd class="text-right font-bold text-slate-900">
                  {{ formatNumberValue(studentDetails.minimum_age) }} {{ $t('let') }}
                </dd>
              </div>
              <div class="flex justify-between gap-4 py-3">
                <dt class="text-slate-500">{{ $t('Začetek') }}</dt>
                <dd class="text-right font-bold text-slate-900">
                  {{ formatDate(studentDetails.start_date) }}
                </dd>
              </div>
              <div class="flex justify-between gap-4 py-3">
                <dt class="text-slate-500">{{ $t('Napotnica') }}</dt>
                <dd class="text-right font-bold text-slate-900">
                  {{ $t(studentDetails.referral_required ? 'Potrebna' : 'Ni potrebna') }}
                </dd>
              </div>
              <div class="flex justify-between gap-4 py-3 last:pb-0">
                <dt class="text-slate-500">{{ $t('Uvajanje') }}</dt>
                <dd class="text-right font-bold text-slate-900">
                  {{ $t(studentDetails.paid_training ? 'Plačano' : 'Ni plačano') }}
                </dd>
              </div>
            </dl>

            <dl v-else-if="careerDetails" class="mt-5 divide-y divide-slate-100 text-sm">
              <div class="flex justify-between gap-4 py-3 first:pt-0">
                <dt class="text-slate-500">{{ $t('Plača') }}</dt>
                <dd class="text-right font-extrabold text-slate-900">
                  {{ formatSalaryRange(careerDetails.salary_min, careerDetails.salary_max) }}
                  <span class="block text-xs font-semibold text-slate-500">{{
                    [
                      careerDetails.salary_type
                        ? $t(
                            salaryTypeLabels[careerDetails.salary_type] ??
                              careerDetails.salary_type,
                          )
                        : null,
                      $t(
                        salaryPeriodLabels[careerDetails.salary_basis] ??
                          careerDetails.salary_basis,
                      ),
                    ]
                      .filter(Boolean)
                      .join(' · ')
                  }}</span>
                </dd>
              </div>
              <div class="flex justify-between gap-4 py-3">
                <dt class="text-slate-500">{{ $t('Obseg dela') }}</dt>
                <dd class="text-right font-bold text-slate-900">
                  {{
                    $t(
                      employmentTypeLabels[careerDetails.employment_type] ??
                        careerDetails.employment_type,
                    )
                  }}
                </dd>
              </div>
              <div class="flex justify-between gap-4 py-3">
                <dt class="text-slate-500">{{ $t('Pogodba') }}</dt>
                <dd class="text-right font-bold text-slate-900">
                  {{
                    $t(
                      contractTypeLabels[careerDetails.contract_type] ??
                        careerDetails.contract_type,
                    )
                  }}
                </dd>
              </div>
              <div class="flex justify-between gap-4 py-3">
                <dt class="text-slate-500">{{ $t('Raven') }}</dt>
                <dd class="text-right font-bold text-slate-900">
                  {{
                    $t(
                      seniorityLabels[careerDetails.seniority_level] ??
                        careerDetails.seniority_level,
                    )
                  }}
                </dd>
              </div>
              <div
                v-if="careerDetails.experience_years !== null"
                class="flex justify-between gap-4 py-3"
              >
                <dt class="text-slate-500">{{ $t('Izkušnje') }}</dt>
                <dd class="text-right font-bold text-slate-900">
                  {{ formatNumberValue(careerDetails.experience_years) }} {{ $t('let') }}
                </dd>
              </div>
              <div class="flex justify-between gap-4 py-3 last:pb-0">
                <dt class="text-slate-500">{{ $t('Rok prijave') }}</dt>
                <dd class="text-right font-bold text-slate-900">
                  {{ formatDate(careerDetails.application_deadline) }}
                </dd>
              </div>
            </dl>
          </section>

          <JobApplicationPanel class="order-1" :job="job" />
          <ReportJobAction class="order-3" :job-id="job.id" :job-title="job.title" />
        </aside>
      </div>
    </template>
  </main>
</template>
