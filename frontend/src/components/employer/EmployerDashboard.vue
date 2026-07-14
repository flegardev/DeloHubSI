<script setup lang="ts">
import { computed, nextTick, onMounted, ref } from 'vue'
import CompanyCreateForm from './CompanyCreateForm.vue'
import CompanyVerificationResubmission from './CompanyVerificationResubmission.vue'
import EmployerJobForm from './EmployerJobForm.vue'
import EmployerJobList from './EmployerJobList.vue'
import EmployerJobAnalyticsPanel from './EmployerJobAnalyticsPanel.vue'
import EmployerApplicationPipeline from './EmployerApplicationPipeline.vue'
import EmployerTeamPanel from './EmployerTeamPanel.vue'
import StatusPanel from '@/components/StatusPanel.vue'
import { ApiError } from '@/api/client'
import { employerApi, jobsApi } from '@/api/jobs'
import { employerOperationsApi } from '@/api/operations'
import type { FieldErrors, PaginatedResponse, PaginationMeta } from '@/types/api'
import type {
  CompanyStatus,
  CreateCompanyPayload,
  CreateJobPayload,
  EmployerCompany,
  EmployerJob,
  SubmitCompanyVerificationPayload,
} from '@/types/employer'
import type { JobTaxonomies } from '@/types/jobs'
import { formatNumberValue, translate } from '@/i18n'

defineProps<{ userName: string }>()

const companies = ref<EmployerCompany[]>([])
const jobs = ref<EmployerJob[]>([])
const jobPagination = ref<PaginationMeta | null>(null)
const requestedJobPage = ref(1)
const taxonomies = ref<JobTaxonomies>({ categories: [], locations: [], skills: [] })
const isLoading = ref(true)
const isJobsLoading = ref(false)
const isTaxonomyLoading = ref(false)
const loadError = ref('')
const jobsLoadError = ref('')
const taxonomyLoadError = ref('')
const operationError = ref('')
const successMessage = ref('')
const companyErrors = ref<FieldErrors>({})
const jobErrors = ref<FieldErrors>({})
const verificationErrors = ref<FieldErrors>({})
const isCreatingCompany = ref(false)
const isSavingJob = ref(false)
const busyJobId = ref<number | null>(null)
const busyCompanyId = ref<number | null>(null)
const verificationErrorCompanyId = ref<number | null>(null)
const editingJob = ref<EmployerJob | null>(null)
const formVersion = ref(0)
const formAnchor = ref<HTMLElement | null>(null)
const jobListAnchor = ref<HTMLElement | null>(null)
const pipelineAnchor = ref<HTMLElement | null>(null)
const analyticsAnchor = ref<HTMLElement | null>(null)
const selectedApplicantsJob = ref<EmployerJob | null>(null)
const selectedAnalyticsJob = ref<EmployerJob | null>(null)

const publishedCount = computed(() => jobs.value.filter((job) => job.is_public).length)
const draftCount = computed(() => jobs.value.filter((job) => job.status === 'draft').length)
const applicationCount = computed(() =>
  jobs.value.reduce(
    (total, job) => total + (job.applications_count ?? job.applicant_count ?? 0),
    0,
  ),
)
const totalJobCount = computed(() => jobPagination.value?.total ?? jobs.value.length)
const verifiedCompanyIds = computed(() =>
  companies.value
    .filter((company) => companyStatus(company) === 'verified')
    .map((company) => company.id),
)
const hasRequiredTaxonomies = computed(
  () => taxonomies.value.categories.length > 0 && taxonomies.value.locations.length > 0,
)

function companyStatus(company: EmployerCompany): CompanyStatus {
  if (company.verification_status) return company.verification_status
  if (company.status) return company.status
  return company.verified ? 'verified' : 'pending'
}

const companyStatusLabels: Record<CompanyStatus, string> = {
  pending: 'V pregledu',
  verified: 'Potrjeno',
  rejected: 'Zavrnjeno',
}

const companyStatusClasses: Record<CompanyStatus, string> = {
  pending: 'bg-amber-50 text-amber-800',
  verified: 'bg-emerald-50 text-emerald-700',
  rejected: 'bg-rose-50 text-rose-700',
}

function clearFeedback() {
  operationError.value = ''
  successMessage.value = ''
  companyErrors.value = {}
  jobErrors.value = {}
  verificationErrors.value = {}
  verificationErrorCompanyId.value = null
}

function prefersReducedMotion() {
  return (
    typeof window.matchMedia === 'function' &&
    window.matchMedia('(prefers-reduced-motion:' + 'reduce)').matches
  )
}

function scrollToWorkspaceElement(element: HTMLElement | null) {
  element?.scrollIntoView?.({
    behavior: prefersReducedMotion() ? 'auto' : 'smooth',
    block: 'start',
  })
}

function captureError(error: unknown, target: 'company' | 'verification' | 'job' | 'operation') {
  const message =
    error instanceof ApiError ? error.message : translate('Prišlo je do nepričakovane napake.')
  operationError.value = message
  if (error instanceof ApiError) {
    if (target === 'company') companyErrors.value = error.errors
    if (target === 'job') jobErrors.value = error.errors
    if (target === 'verification') verificationErrors.value = error.errors
  }
}

function applyJobPage(response: PaginatedResponse<EmployerJob>) {
  jobs.value = response.data
  jobPagination.value = response.meta ?? null
  requestedJobPage.value = response.meta?.current_page ?? 1

  if (
    selectedApplicantsJob.value &&
    !jobs.value.some((job) => job.id === selectedApplicantsJob.value?.id)
  ) {
    selectedApplicantsJob.value = null
  }
  if (
    selectedAnalyticsJob.value &&
    !jobs.value.some((job) => job.id === selectedAnalyticsJob.value?.id)
  ) {
    selectedAnalyticsJob.value = null
  }
}

async function submitCompanyVerification(
  company: EmployerCompany,
  payload: SubmitCompanyVerificationPayload,
) {
  clearFeedback()
  busyCompanyId.value = company.id
  try {
    const updated = await employerApi.submitCompanyVerification(company.id, payload)
    companies.value = companies.value.map((item) => (item.id === updated.id ? updated : item))
    successMessage.value = translate('Zahteva za preverjanje je ponovno oddana.')
  } catch (error) {
    verificationErrorCompanyId.value = company.id
    captureError(error, 'verification')
  } finally {
    busyCompanyId.value = null
  }
}

async function loadWorkspace() {
  isLoading.value = true
  isJobsLoading.value = true
  isTaxonomyLoading.value = true
  loadError.value = ''
  jobsLoadError.value = ''
  taxonomyLoadError.value = ''

  const [companyResult, jobResult, taxonomyResult] = await Promise.allSettled([
    employerApi.getCompanies(),
    employerApi.getJobs(),
    jobsApi.getTaxonomies(),
  ])

  if (companyResult.status === 'fulfilled') {
    companies.value = companyResult.value
  } else {
    loadError.value =
      companyResult.reason instanceof ApiError
        ? companyResult.reason.message
        : translate('Podjetij trenutno ni mogoče naložiti.')
  }

  if (jobResult.status === 'fulfilled') {
    applyJobPage(jobResult.value)
  } else {
    jobs.value = []
    jobPagination.value = null
    requestedJobPage.value = 1
    jobsLoadError.value =
      jobResult.reason instanceof ApiError
        ? jobResult.reason.message
        : translate('Oglasov trenutno ni mogoče naložiti.')
  }

  if (taxonomyResult.status === 'fulfilled') {
    taxonomies.value = taxonomyResult.value
  } else {
    taxonomies.value = { categories: [], locations: [], skills: [] }
    taxonomyLoadError.value =
      taxonomyResult.reason instanceof ApiError
        ? taxonomyResult.reason.message
        : translate('Šifrantov trenutno ni mogoče naložiti.')
  }

  isJobsLoading.value = false
  isTaxonomyLoading.value = false
  isLoading.value = false
}

async function loadJobs(page = requestedJobPage.value): Promise<boolean> {
  if (isJobsLoading.value) return false

  const targetPage = Math.max(1, Math.trunc(page))
  isJobsLoading.value = true
  requestedJobPage.value = targetPage
  jobsLoadError.value = ''
  try {
    applyJobPage(await employerApi.getJobs(targetPage))
    return true
  } catch (error) {
    jobsLoadError.value =
      error instanceof ApiError ? error.message : translate('Oglasov trenutno ni mogoče naložiti.')
    return false
  } finally {
    isJobsLoading.value = false
  }
}

async function changeJobPage(page: number) {
  if (page === jobPagination.value?.current_page || !(await loadJobs(page))) return

  await nextTick()
  scrollToWorkspaceElement(jobListAnchor.value)
}

async function loadTaxonomies() {
  isTaxonomyLoading.value = true
  taxonomyLoadError.value = ''
  try {
    taxonomies.value = await jobsApi.getTaxonomies()
  } catch (error) {
    taxonomyLoadError.value =
      error instanceof ApiError
        ? error.message
        : translate('Šifrantov trenutno ni mogoče naložiti.')
  } finally {
    isTaxonomyLoading.value = false
  }
}

async function createCompany(payload: CreateCompanyPayload) {
  clearFeedback()
  isCreatingCompany.value = true
  try {
    const company = await employerApi.createCompany(payload)
    companies.value.push(company)
    successMessage.value = translate('Profil podjetja je ustvarjen in čaka na pregled.')
  } catch (error) {
    captureError(error, 'company')
  } finally {
    isCreatingCompany.value = false
  }
}

async function saveJob(payload: CreateJobPayload) {
  clearFeedback()
  isSavingJob.value = true
  try {
    if (editingJob.value) {
      const updated = await employerApi.updateJob(editingJob.value.id, payload)
      jobs.value = jobs.value.map((job) => (job.id === updated.id ? updated : job))
      successMessage.value = translate('Spremembe oglasa so shranjene.')
      editingJob.value = null
    } else {
      await employerApi.createJob(payload)
      await loadJobs(1)
      successMessage.value = translate('Oglas je shranjen kot osnutek.')
    }
    formVersion.value += 1
  } catch (error) {
    captureError(error, 'job')
  } finally {
    isSavingJob.value = false
  }
}

async function changeStatus(id: number, action: 'publish' | 'pause' | 'close') {
  clearFeedback()
  busyJobId.value = id
  try {
    const updated = await employerApi.changeJobStatus(id, action)
    jobs.value = jobs.value.map((job) => (job.id === updated.id ? updated : job))
    const messages = {
      publish:
        updated.moderation_status === 'pending'
          ? 'Oglas je poslan v moderiranje in bo javno viden po odobritvi.'
          : 'Oglas je objavljen.',
      pause: 'Oglas je začasno ustavljen.',
      close: 'Oglas je zaključen.',
    }
    successMessage.value = translate(messages[action])
  } catch (error) {
    captureError(error, 'operation')
  } finally {
    busyJobId.value = null
  }
}

async function removeJob(job: EmployerJob) {
  if (
    !window.confirm(
      translate('Izbrišem osnutek »{job}«? Tega dejanja ni mogoče razveljaviti.', {
        job: job.title,
      }),
    )
  ) {
    return
  }

  clearFeedback()
  busyJobId.value = job.id
  try {
    await employerApi.deleteJob(job.id)
    jobs.value = jobs.value.filter((item) => item.id !== job.id)
    if (editingJob.value?.id === job.id) editingJob.value = null
    if (selectedApplicantsJob.value?.id === job.id) selectedApplicantsJob.value = null
    if (selectedAnalyticsJob.value?.id === job.id) selectedAnalyticsJob.value = null

    const total = Math.max(0, (jobPagination.value?.total ?? jobs.value.length + 1) - 1)
    const perPage = jobPagination.value?.per_page ?? 20
    const lastPage = Math.max(1, Math.ceil(total / perPage))
    const targetPage = Math.min(jobPagination.value?.current_page ?? 1, lastPage)
    await loadJobs(targetPage)
    successMessage.value = translate('Osnutek je izbrisan.')
  } catch (error) {
    captureError(error, 'operation')
  } finally {
    busyJobId.value = null
  }
}

async function editJob(job: EmployerJob) {
  clearFeedback()
  busyJobId.value = job.id
  try {
    editingJob.value = await employerApi.getJob(job.id)
    formVersion.value += 1
    await nextTick()
    scrollToWorkspaceElement(formAnchor.value)
  } catch (error) {
    captureError(error, 'operation')
  } finally {
    busyJobId.value = null
  }
}

function cancelEditing() {
  editingJob.value = null
  jobErrors.value = {}
  formVersion.value += 1
}

async function openApplications(job: EmployerJob) {
  clearFeedback()
  selectedAnalyticsJob.value = null
  selectedApplicantsJob.value = job
  await nextTick()
  scrollToWorkspaceElement(pipelineAnchor.value)
}

function closeApplications() {
  selectedApplicantsJob.value = null
}

async function duplicateJob(job: EmployerJob) {
  clearFeedback()
  busyJobId.value = job.id
  try {
    await employerOperationsApi.duplicateJob(job.id)
    await loadJobs(1)
    successMessage.value = translate('Kopija oglasa je ustvarjena kot osnutek.')
  } catch (error) {
    captureError(error, 'operation')
  } finally {
    busyJobId.value = null
  }
}

async function openAnalytics(job: EmployerJob) {
  clearFeedback()
  selectedApplicantsJob.value = null
  selectedAnalyticsJob.value = job
  await nextTick()
  scrollToWorkspaceElement(analyticsAnchor.value)
}

function closeAnalytics() {
  selectedAnalyticsJob.value = null
}

onMounted(loadWorkspace)
</script>

<template>
  <main id="main-content" class="workspace-page min-h-[70vh] bg-slate-50 pb-20">
    <section class="workspace-hero bg-brand-950 py-10 text-white sm:py-14">
      <div class="page-container flex flex-col gap-5 sm:flex-row sm:items-end sm:justify-between">
        <div>
          <span class="eyebrow !text-coral-400">{{ $t('Delodajalski prostor') }}</span>
          <h1 class="mt-3 text-3xl font-black tracking-[-0.045em] sm:text-4xl">
            {{ $t('Dobrodošli, {name}.', { name: userName }) }}
          </h1>
          <p class="mt-3 max-w-xl text-sm leading-6 text-slate-300">
            {{ $t('Uredite podjetje, pripravite oglase in nadzorujte, kaj je javno objavljeno.') }}
          </p>
        </div>
        <span
          class="inline-flex w-fit rounded-full bg-white/10 px-4 py-2 text-xs font-bold text-brand-100"
        >
          {{ $t('Podatki se shranjujejo prek DeloHub API-ja') }}
        </span>
      </div>
    </section>

    <div
      v-if="!isLoading && !loadError && companies.length > 0"
      class="sticky top-[4.5rem] z-30 border-b border-slate-200/80 bg-white/90 backdrop-blur-xl"
    >
      <nav
        class="page-container flex gap-1 overflow-x-auto py-2"
        :aria-label="$t('Delodajalski prostor')"
      >
        <a class="workspace-nav-link" href="#employer-team">{{ $t('Ekipa') }}</a>
        <a class="workspace-nav-link" href="#employer-companies">{{ $t('Podjetja') }}</a>
        <a class="workspace-nav-link" href="#employer-jobs">{{ $t('Oglasi') }}</a>
        <a class="workspace-nav-link" href="#employer-job-form">{{ $t('Pripravite oglas') }}</a>
      </nav>
    </div>

    <div class="page-container py-8">
      <StatusPanel v-if="isLoading" status="loading" />
      <StatusPanel
        v-else-if="loadError"
        status="error"
        :title="$t('Nadzorne plošče ni mogoče naložiti')"
        :message="loadError"
        @retry="loadWorkspace"
      />

      <template v-else>
        <div
          v-if="successMessage"
          class="mb-5 flex items-start justify-between gap-4 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-semibold text-emerald-800"
          role="status"
        >
          <span>{{ successMessage }}</span>
          <button
            class="shrink-0 text-emerald-800"
            type="button"
            :aria-label="$t('Zapri obvestilo')"
            @click="successMessage = ''"
          >
            ×
          </button>
        </div>
        <div
          v-if="operationError"
          class="mb-5 rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800"
          role="alert"
        >
          <strong class="font-extrabold">{{ $t('Dejanja ni bilo mogoče dokončati.') }}</strong>
          <span class="mt-1 block">{{ operationError }}</span>
        </div>

        <CompanyCreateForm
          v-if="companies.length === 0"
          :submitting="isCreatingCompany"
          :errors="companyErrors"
          @create="createCompany"
        />

        <template v-else>
          <section
            v-if="jobPagination || jobs.length"
            class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4"
            :aria-label="$t('Povzetek oglasov')"
          >
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card">
              <p class="text-xs font-extrabold uppercase tracking-wider text-slate-400">
                {{ $t('Vsi oglasi') }}
              </p>
              <p class="mt-2 text-3xl font-black text-slate-900">
                {{ formatNumberValue(totalJobCount) }}
              </p>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card">
              <p class="text-xs font-extrabold uppercase tracking-wider text-emerald-600">
                {{ $t('Javno vidni') }}
              </p>
              <p class="mt-2 text-3xl font-black text-slate-900">
                {{ formatNumberValue(publishedCount) }}
              </p>
              <p class="mt-1 text-xs font-semibold text-slate-400">
                {{ $t('Na trenutni strani') }}
              </p>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card">
              <p class="text-xs font-extrabold uppercase tracking-wider text-brand-600">
                {{ $t('Osnutki') }}
              </p>
              <p class="mt-2 text-3xl font-black text-slate-900">
                {{ formatNumberValue(draftCount) }}
              </p>
              <p class="mt-1 text-xs font-semibold text-slate-400">
                {{ $t('Na trenutni strani') }}
              </p>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card">
              <p class="text-xs font-extrabold uppercase tracking-wider text-violet-600">
                {{ $t('Prijave') }}
              </p>
              <p class="mt-2 text-3xl font-black text-slate-900">
                {{ formatNumberValue(applicationCount) }}
              </p>
              <p class="mt-1 text-xs font-semibold text-slate-400">
                {{ $t('Na trenutni strani') }}
              </p>
            </div>
          </section>

          <EmployerTeamPanel id="employer-team" class="scroll-mt-36" :companies="companies" />

          <div
            id="employer-companies"
            class="scroll-mt-36 mt-6 grid items-start gap-6 lg:grid-cols-[280px_minmax(0,1fr)]"
          >
            <aside class="space-y-3 lg:sticky lg:top-36" :aria-label="$t('Podjetja')">
              <article
                v-for="company in companies"
                :key="company.id"
                class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card"
              >
                <div class="flex items-start justify-between gap-3">
                  <span
                    class="grid size-11 place-items-center rounded-xl bg-brand-50 font-black text-brand-700"
                    >{{ company.name.slice(0, 2).toUpperCase() }}</span
                  >
                  <span
                    class="rounded-full px-2.5 py-1 text-xs font-extrabold"
                    :class="companyStatusClasses[companyStatus(company)]"
                  >
                    {{ $t(companyStatusLabels[companyStatus(company)]) }}
                  </span>
                </div>
                <h2 class="mt-4 font-black text-slate-900">{{ company.name }}</h2>
                <a
                  v-if="company.website"
                  class="mt-2 block truncate text-sm font-semibold text-brand-700 hover:text-brand-800"
                  :href="company.website"
                  target="_blank"
                  rel="noopener noreferrer"
                >
                  {{ company.website }} ↗
                </a>
                <p
                  v-if="companyStatus(company) === 'pending'"
                  class="mt-4 text-xs leading-5 text-slate-500"
                >
                  {{
                    $t('Profil je v pregledu. Osnutke lahko pripravite, objava pa še ni omogočena.')
                  }}
                </p>
                <CompanyVerificationResubmission
                  v-if="companyStatus(company) === 'rejected'"
                  :company="company"
                  :submitting="busyCompanyId === company.id"
                  :errors="verificationErrorCompanyId === company.id ? verificationErrors : {}"
                  @submit="submitCompanyVerification(company, $event)"
                />
              </article>
            </aside>

            <div id="employer-jobs" ref="jobListAnchor" class="min-w-0 scroll-mt-36">
              <StatusPanel v-if="isJobsLoading && jobs.length === 0" status="loading" />
              <section
                v-else-if="jobsLoadError && jobs.length === 0"
                class="rounded-[1.75rem] border border-rose-200 bg-rose-50 p-6 text-rose-900"
                role="alert"
              >
                <h2 class="font-black">{{ $t('Oglasov ni mogoče naložiti') }}</h2>
                <p class="mt-2 text-sm leading-6">{{ jobsLoadError }}</p>
                <button class="btn-secondary mt-4" type="button" @click="loadJobs()">
                  {{ $t('Poskusi znova') }}
                </button>
              </section>
              <template v-else>
                <section
                  v-if="jobsLoadError"
                  class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-900"
                  role="alert"
                >
                  <span>{{ jobsLoadError }}</span>
                  <button class="btn-secondary" type="button" @click="loadJobs()">
                    {{ $t('Poskusi znova') }}
                  </button>
                </section>
                <EmployerJobList
                  :jobs="jobs"
                  :pagination="jobPagination"
                  :loading-page="isJobsLoading"
                  :busy-job-id="busyJobId"
                  :verified-company-ids="verifiedCompanyIds"
                  :selected-job-id="selectedApplicantsJob?.id ?? selectedAnalyticsJob?.id ?? null"
                  :selected-view="
                    selectedApplicantsJob
                      ? 'applications'
                      : selectedAnalyticsJob
                        ? 'analytics'
                        : null
                  "
                  @page="changeJobPage"
                  @action="changeStatus"
                  @edit="editJob"
                  @remove="removeJob"
                  @applications="openApplications"
                  @duplicate="duplicateJob"
                  @analytics="openAnalytics"
                />
              </template>
            </div>
          </div>

          <div v-if="selectedApplicantsJob" ref="pipelineAnchor" class="scroll-mt-28 mt-7">
            <EmployerApplicationPipeline :job="selectedApplicantsJob" @close="closeApplications" />
          </div>

          <div v-if="selectedAnalyticsJob" ref="analyticsAnchor" class="scroll-mt-28 mt-7">
            <EmployerJobAnalyticsPanel :job="selectedAnalyticsJob" @close="closeAnalytics" />
          </div>

          <div id="employer-job-form" ref="formAnchor" class="scroll-mt-36 mt-7">
            <section
              v-if="isTaxonomyLoading"
              class="rounded-2xl border border-slate-200 bg-white p-6 shadow-card"
              :aria-label="$t('Nalaganje šifrantov')"
              aria-busy="true"
            >
              <div class="h-5 w-48 animate-pulse rounded bg-slate-200" />
              <div class="mt-4 h-11 animate-pulse rounded-xl bg-slate-100" />
              <span class="sr-only">{{ $t('Nalaganje obrazca za oglas') }}</span>
            </section>
            <section
              v-else-if="taxonomyLoadError"
              class="rounded-2xl border border-rose-200 bg-rose-50 p-6 text-rose-900"
              role="alert"
            >
              <h2 class="font-black">{{ $t('Obrazca za oglas ni mogoče pripraviti') }}</h2>
              <p class="mt-2 text-sm leading-6">{{ taxonomyLoadError }}</p>
              <button class="btn-secondary mt-4" type="button" @click="loadTaxonomies">
                {{ $t('Poskusi znova') }}
              </button>
            </section>
            <EmployerJobForm
              v-else-if="hasRequiredTaxonomies"
              :key="`${editingJob?.id ?? 'new'}-${formVersion}`"
              :companies="companies"
              :taxonomies="taxonomies"
              :submitting="isSavingJob"
              :errors="jobErrors"
              :initial-job="editingJob"
              @save="saveJob"
              @cancel="cancelEditing"
            />
            <section
              v-else
              class="rounded-2xl border border-amber-200 bg-amber-50 p-6 text-amber-900"
              role="status"
            >
              <h2 class="font-black">{{ $t('Šifranti še niso pripravljeni') }}</h2>
              <p class="mt-2 text-sm leading-6">
                {{
                  $t(
                    'Za nov oglas morata biti na strežniku na voljo vsaj ena kategorija in lokacija.',
                  )
                }}
              </p>
            </section>
          </div>
        </template>
      </template>
    </div>
  </main>
</template>
