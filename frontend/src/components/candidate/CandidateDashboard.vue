<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import ApplicationTracker from './ApplicationTracker.vue'
import CandidateProfileForm from './CandidateProfileForm.vue'
import JobAlertsPanel from './JobAlertsPanel.vue'
import NotificationFeed from './NotificationFeed.vue'
import ResumeManager from './ResumeManager.vue'
import SavedJobsPanel from './SavedJobsPanel.vue'
import CandidatePrivacyPanel from './CandidatePrivacyPanel.vue'
import StatusPanel from '@/components/StatusPanel.vue'
import { ApiError } from '@/api/client'
import { candidateApi } from '@/api/applications'
import { jobsApi } from '@/api/jobs'
import type { FieldErrors, PaginationMeta } from '@/types/api'
import type {
  CandidateApplication,
  CandidateProfile,
  CandidateProfilePayload,
  CandidateResume,
} from '@/types/applications'
import type { TaxonomyItem } from '@/types/jobs'
import { formatNumberValue, translate } from '@/i18n'

withDefaults(
  defineProps<{
    userName: string
    emailVerified: boolean
    processingRestrictedAt?: string | null
  }>(),
  { processingRestrictedAt: null },
)

const profile = ref<CandidateProfile | null>(null)
const resumes = ref<CandidateResume[]>([])
const applications = ref<CandidateApplication[]>([])
const applicationMeta = ref<PaginationMeta | null>(null)
const locations = ref<TaxonomyItem[]>([])
const isLoading = ref(true)
const loadError = ref('')
const operationError = ref('')
const successMessage = ref('')
const profileErrors = ref<FieldErrors>({})
const resumeErrors = ref<FieldErrors>({})
const isSavingProfile = ref(false)
const resumeBusyId = ref<number | 'upload' | null>(null)
const withdrawingId = ref<number | null>(null)
const isLoadingApplications = ref(false)
const resumeFormVersion = ref(0)

const applicationCount = computed(() => applicationMeta.value?.total ?? applications.value.length)
const profileIsReady = computed(() => profile.value !== null)

function clearFeedback() {
  operationError.value = ''
  successMessage.value = ''
  profileErrors.value = {}
  resumeErrors.value = {}
}

function captureError(error: unknown, target?: 'profile' | 'resume') {
  operationError.value =
    error instanceof ApiError ? error.message : translate('Prišlo je do nepričakovane napake.')
  if (error instanceof ApiError) {
    if (target === 'profile') profileErrors.value = error.errors
    if (target === 'resume') resumeErrors.value = error.errors
  }
}

async function getProfileOrNull(): Promise<CandidateProfile | null> {
  try {
    return await candidateApi.getProfile()
  } catch (error) {
    if (error instanceof ApiError && error.status === 404) return null
    throw error
  }
}

async function loadWorkspace() {
  isLoading.value = true
  loadError.value = ''
  try {
    const [profileResponse, resumeResponse, applicationResponse, locationResponse] =
      await Promise.all([
        getProfileOrNull(),
        candidateApi.getResumes(),
        candidateApi.getApplications(),
        jobsApi.getLocations(),
      ])
    profile.value = profileResponse
    resumes.value = resumeResponse
    applications.value = applicationResponse.data
    applicationMeta.value = applicationResponse.meta ?? null
    locations.value = locationResponse
  } catch (error) {
    loadError.value =
      error instanceof ApiError
        ? error.message
        : translate('Kandidatnega prostora trenutno ni mogoče naložiti.')
  } finally {
    isLoading.value = false
  }
}

async function loadApplicationPage(page: number) {
  isLoadingApplications.value = true
  operationError.value = ''
  try {
    const response = await candidateApi.getApplications(undefined, page)
    applications.value = response.data
    applicationMeta.value = response.meta ?? null
  } catch (error) {
    captureError(error)
  } finally {
    isLoadingApplications.value = false
  }
}

async function saveProfile(payload: CandidateProfilePayload) {
  clearFeedback()
  isSavingProfile.value = true
  try {
    profile.value = await candidateApi.updateProfile(payload)
    successMessage.value = translate('Profil je varno shranjen.')
  } catch (error) {
    captureError(error, 'profile')
  } finally {
    isSavingProfile.value = false
  }
}

async function uploadResume(formData: FormData) {
  clearFeedback()
  resumeBusyId.value = 'upload'
  try {
    const uploaded = await candidateApi.uploadResume(formData)
    if (uploaded.is_default) {
      resumes.value = resumes.value.map((resume) => ({ ...resume, is_default: false }))
    }
    resumes.value.unshift(uploaded)
    resumeFormVersion.value += 1
    successMessage.value = translate('Življenjepis je naložen in ostaja zaseben.')
  } catch (error) {
    captureError(error, 'resume')
  } finally {
    resumeBusyId.value = null
  }
}

async function removeResume(resume: CandidateResume) {
  clearFeedback()
  resumeBusyId.value = resume.id
  try {
    await candidateApi.deleteResume(resume.id)
    resumes.value = await candidateApi.getResumes()
    successMessage.value = translate('Življenjepis je izbrisan.')
  } catch (error) {
    captureError(error, 'resume')
  } finally {
    resumeBusyId.value = null
  }
}

async function downloadResume(resume: CandidateResume) {
  if (resume.scan_status !== 'clean') {
    operationError.value = translate(
      'Življenjepis lahko prenesete šele po uspešnem varnostnem pregledu.',
    )
    return
  }
  clearFeedback()
  resumeBusyId.value = resume.id
  try {
    const download = await candidateApi.getResumeDownload(resume.id)
    window.location.assign(download.url)
  } catch (error) {
    captureError(error, 'resume')
  } finally {
    resumeBusyId.value = null
  }
}

async function withdrawApplication(application: CandidateApplication) {
  if (!window.confirm(translate('Umaknem prijavo za »{job}«?', { job: application.job.title }))) {
    return
  }

  clearFeedback()
  withdrawingId.value = application.id
  try {
    const updated = await candidateApi.withdrawApplication(application.id)
    applications.value = applications.value.map((item) =>
      item.id === updated.id ? { ...item, ...updated } : item,
    )
    successMessage.value = translate('Prijava je umaknjena.')
  } catch (error) {
    captureError(error)
  } finally {
    withdrawingId.value = null
  }
}

onMounted(loadWorkspace)
</script>

<template>
  <main id="main-content" class="workspace-page min-h-[70vh] bg-slate-50 pb-20">
    <section class="workspace-hero bg-brand-950 py-10 text-white sm:py-14">
      <div class="page-container flex flex-col gap-5 sm:flex-row sm:items-end sm:justify-between">
        <div>
          <span class="eyebrow !text-coral-400">{{ $t('Kandidatni prostor') }}</span>
          <h1 class="mt-3 text-3xl font-black tracking-[-0.045em] sm:text-4xl">
            {{ $t('Pozdravljeni, {name}.', { name: userName }) }}
          </h1>
          <p class="mt-3 max-w-xl text-sm leading-6 text-slate-300">
            {{ $t('Uredite profil in dokumente ter spremljajte vsak korak svojih prijav.') }}
          </p>
        </div>
        <RouterLink class="btn-primary !bg-white !text-brand-800" to="/career-jobs">
          {{ $t('Poišči priložnost') }}
        </RouterLink>
      </div>
    </section>

    <div
      v-if="!isLoading && !loadError"
      class="sticky top-[4.5rem] z-30 border-b border-slate-200/80 bg-white/90 backdrop-blur-xl"
    >
      <nav
        class="page-container flex gap-1 overflow-x-auto py-2"
        :aria-label="$t('Kandidatni prostor')"
      >
        <a v-if="!processingRestrictedAt" class="workspace-nav-link" href="#candidate-profile">
          {{ $t('Profil') }}
        </a>
        <a class="workspace-nav-link" href="#candidate-documents">{{ $t('Dokumenti') }}</a>
        <a class="workspace-nav-link" href="#candidate-applications">{{ $t('Prijave') }}</a>
        <a class="workspace-nav-link" href="#candidate-privacy">{{ $t('Zasebnost') }}</a>
      </nav>
    </div>

    <div class="page-container py-8">
      <StatusPanel v-if="isLoading" status="loading" />
      <StatusPanel
        v-else-if="loadError"
        status="error"
        :title="$t('Kandidatnega prostora ni mogoče naložiti')"
        :message="loadError"
        @retry="loadWorkspace"
      />

      <template v-if="!isLoading && !loadError">
        <div
          v-if="successMessage"
          class="mb-5 flex items-start justify-between gap-4 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-semibold text-emerald-800"
          role="status"
        >
          <span>{{ successMessage }}</span>
          <button type="button" :aria-label="$t('Zapri obvestilo')" @click="successMessage = ''">
            ×
          </button>
        </div>

        <div
          v-if="processingRestrictedAt"
          class="mb-5 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm leading-6 text-amber-950"
          role="status"
        >
          <strong class="font-black">{{ $t('Obdelava računa je omejena.') }}</strong>
          <span class="mt-1 block">
            {{
              $t(
                'Podatke lahko pregledujete in izvozite, spremembe profila, dokumentov, prijav, opozoril in shranjenih oglasov pa so začasno ustavljene.',
              )
            }}
          </span>
        </div>
        <div
          v-if="operationError"
          class="mb-5 rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800"
          role="alert"
        >
          <strong class="font-extrabold">{{ $t('Dejanja ni bilo mogoče dokončati.') }}</strong>
          <span class="mt-1 block">{{ operationError }}</span>
        </div>

        <section
          class="grid gap-4 sm:grid-cols-3"
          :aria-label="$t('Povzetek kandidatnega prostora')"
        >
          <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card">
            <p class="text-xs font-extrabold uppercase tracking-wider text-slate-400">
              {{ $t('Profil') }}
            </p>
            <p class="mt-2 text-lg font-black text-slate-900">
              {{ $t(profileIsReady ? 'Ustvarjen' : 'Še ni izpolnjen') }}
            </p>
          </div>
          <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card">
            <p class="text-xs font-extrabold uppercase tracking-wider text-brand-600">
              {{ $t('Dokumenti') }}
            </p>
            <p class="mt-2 text-3xl font-black text-slate-900">
              {{ formatNumberValue(resumes.length) }}
            </p>
          </div>
          <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card">
            <p class="text-xs font-extrabold uppercase tracking-wider text-emerald-600">
              {{ $t('Vse prijave') }}
            </p>
            <p class="mt-2 text-3xl font-black text-slate-900">
              {{ formatNumberValue(applicationCount) }}
            </p>
          </div>
        </section>
      </template>

      <div v-if="!processingRestrictedAt" class="mt-6 grid gap-6 xl:grid-cols-2">
        <SavedJobsPanel />
        <JobAlertsPanel :email-verified="emailVerified" />
      </div>

      <div v-if="!processingRestrictedAt" class="mt-6">
        <NotificationFeed />
      </div>

      <div v-if="!isLoading && !loadError" class="mt-6 space-y-6">
        <CandidateProfileForm
          v-if="!processingRestrictedAt"
          id="candidate-profile"
          class="scroll-mt-36"
          :profile="profile"
          :locations="locations"
          :submitting="isSavingProfile"
          :errors="profileErrors"
          @save="saveProfile"
        />
        <ResumeManager
          id="candidate-documents"
          :key="resumeFormVersion"
          class="scroll-mt-36"
          :resumes="resumes"
          :busy-id="resumeBusyId"
          :errors="resumeErrors"
          :profile-ready="profileIsReady"
          :read-only="Boolean(processingRestrictedAt)"
          @upload="uploadResume"
          @remove="removeResume"
          @download="downloadResume"
        />
        <ApplicationTracker
          id="candidate-applications"
          class="scroll-mt-36"
          :applications="applications"
          :pagination="applicationMeta"
          :loading-page="isLoadingApplications"
          :read-only="Boolean(processingRestrictedAt)"
          :withdrawing-id="withdrawingId"
          @withdraw="withdrawApplication"
          @page="loadApplicationPage"
        />
        <CandidatePrivacyPanel
          id="candidate-privacy"
          class="scroll-mt-36"
          :processing-restricted-at="processingRestrictedAt"
        />
      </div>
    </div>
  </main>
</template>
