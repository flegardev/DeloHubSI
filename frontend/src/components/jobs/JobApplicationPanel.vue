<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { storeToRefs } from 'pinia'
import { useRoute } from 'vue-router'
import { ApiError } from '@/api/client'
import { candidateApi } from '@/api/applications'
import { useAuthStore } from '@/stores/auth'
import type { FieldErrors } from '@/types/api'
import type { CandidateApplication, CandidateProfile, CandidateResume } from '@/types/applications'
import type { JobDetail } from '@/types/jobs'
import { applicationStatusClasses, applicationStatusLabels } from '@/utils/applications'
import { translate } from '@/i18n'

const props = defineProps<{ job: JobDetail }>()

const route = useRoute()
const auth = useAuthStore()
const { isAuthenticated, status, token, user } = storeToRefs(auth)
const profile = ref<CandidateProfile | null>(null)
const resumes = ref<CandidateResume[]>([])
const existingApplication = ref<CandidateApplication | null>(null)
const selectedResumeId = ref('')
const coverMessage = ref('')
const isLoading = ref(false)
const isSubmitting = ref(false)
const loadError = ref('')
const submitError = ref('')
const fieldErrors = ref<FieldErrors>({})
const successMessage = ref('')

const isResolvingSession = computed(
  () => status.value === 'loading' || (status.value === 'idle' && Boolean(token.value)),
)
const isCandidate = computed(() => isAuthenticated.value && user.value?.role === 'candidate')
const hasProfile = computed(() => profile.value !== null)
const cleanResumes = computed(() =>
  resumes.value.filter((resume) => resume.scan_status === 'clean'),
)
const processingRestricted = computed(() => Boolean(user.value?.processing_restricted_at))
const canApply = computed(
  () =>
    hasProfile.value &&
    cleanResumes.value.length > 0 &&
    !existingApplication.value &&
    !processingRestricted.value,
)
const redirectQuery = computed(() => ({ redirect: route.fullPath }))

function getProfileOrNull(): Promise<CandidateProfile | null> {
  return candidateApi.getProfile().catch((error: unknown) => {
    if (error instanceof ApiError && error.status === 404) return null
    throw error
  })
}

async function loadCandidateContext() {
  if (!isCandidate.value) return
  isLoading.value = true
  loadError.value = ''
  submitError.value = ''
  try {
    const [profileResponse, resumeResponse, applicationResponse] = await Promise.all([
      getProfileOrNull(),
      candidateApi.getResumes(),
      candidateApi.getApplications(props.job.id),
    ])
    profile.value = profileResponse
    resumes.value = resumeResponse
    existingApplication.value =
      applicationResponse.data.find(
        (application) => application.job.id === props.job.id || application.job_id === props.job.id,
      ) ?? null
    selectedResumeId.value = String(
      cleanResumes.value.find((resume) => resume.is_default)?.id ?? cleanResumes.value[0]?.id ?? '',
    )
  } catch (error) {
    loadError.value =
      error instanceof ApiError
        ? error.message
        : translate('Podatkov za prijavo trenutno ni mogoče naložiti.')
  } finally {
    isLoading.value = false
  }
}

async function submitApplication() {
  if (!canApply.value || !selectedResumeId.value) return
  isSubmitting.value = true
  submitError.value = ''
  successMessage.value = ''
  fieldErrors.value = {}
  try {
    existingApplication.value = await candidateApi.apply(props.job.slug, {
      resume_id: Number(selectedResumeId.value),
      ...(coverMessage.value.trim() ? { cover_message: coverMessage.value.trim() } : {}),
    })
    successMessage.value = translate(
      'Prijava je uspešno oddana. Njen potek lahko spremljate v profilu.',
    )
    coverMessage.value = ''
  } catch (error) {
    submitError.value =
      error instanceof ApiError ? error.message : translate('Prijave trenutno ni mogoče oddati.')
    if (error instanceof ApiError) fieldErrors.value = error.errors
  } finally {
    isSubmitting.value = false
  }
}

watch(
  [() => props.job.id, status, () => user.value?.role],
  () => {
    if (!isResolvingSession.value && isCandidate.value) void loadCandidateContext()
  },
  { immediate: true },
)
</script>

<template>
  <section class="rounded-2xl bg-brand-950 p-6 text-white shadow-soft">
    <div v-if="isResolvingSession" class="py-3 text-center" aria-live="polite">
      <span
        class="mx-auto block size-7 animate-spin rounded-full border-2 border-brand-200/40 border-t-white"
      />
      <p class="mt-3 text-sm font-semibold text-brand-100">{{ $t('Preverjamo prijavo ...') }}</p>
    </div>

    <template v-else-if="!isAuthenticated">
      <p class="text-sm font-extrabold text-brand-200">{{ $t('Te zanima priložnost?') }}</p>
      <h2 class="mt-2 text-xl font-black">{{ $t('Prijavi se varno prek DeloHub.') }}</h2>
      <p class="mt-3 text-sm leading-6 text-slate-300">
        {{ $t('Za oddajo prijave potrebujete kandidatni račun in zasebno shranjen življenjepis.') }}
      </p>
      <div class="mt-5 grid gap-2">
        <RouterLink
          class="btn-primary w-full !bg-white !text-brand-800"
          :to="{ path: '/login', query: redirectQuery }"
        >
          {{ $t('Prijava') }}
        </RouterLink>
        <RouterLink
          class="btn-ghost w-full !text-brand-100 hover:!bg-white/10 hover:!text-white"
          :to="{ path: '/register', query: { role: 'candidate', ...redirectQuery } }"
        >
          {{ $t('Ustvari kandidatni račun') }}
        </RouterLink>
      </div>
    </template>

    <template v-else-if="user?.role !== 'candidate'">
      <p class="text-sm font-extrabold text-brand-200">{{ $t('Prijave kandidatov') }}</p>
      <h2 class="mt-2 text-xl font-black">
        {{ $t('Delodajalski račun ne more oddati prijave.') }}
      </h2>
      <p class="mt-3 text-sm leading-6 text-slate-300">
        {{
          $t('Prijavljeni ste kot {role}.', {
            role: $t(user?.role === 'employer' ? 'delodajalec' : 'skrbnik'),
          })
        }}
      </p>
      <RouterLink
        v-if="user?.role === 'employer'"
        class="btn-primary mt-5 w-full !bg-white !text-brand-800"
        to="/employers"
      >
        {{ $t('Odpri nadzorno ploščo') }}
      </RouterLink>
    </template>

    <template v-else-if="isLoading">
      <div class="py-3 text-center" role="status">
        <span
          class="mx-auto block size-7 animate-spin rounded-full border-2 border-brand-200/40 border-t-white"
        />
        <p class="mt-3 text-sm font-semibold text-brand-100">
          {{ $t('Pripravljamo obrazec ...') }}
        </p>
      </div>
    </template>

    <template v-else-if="loadError">
      <p class="text-sm font-extrabold text-rose-200">{{ $t('Prijavni obrazec ni dosegljiv') }}</p>
      <p class="mt-2 text-sm leading-6 text-slate-300" role="alert">{{ loadError }}</p>
      <button
        class="btn-primary mt-5 w-full !bg-white !text-brand-800"
        type="button"
        @click="loadCandidateContext"
      >
        {{ $t('Poskusi znova') }}
      </button>
    </template>

    <template v-else-if="existingApplication">
      <div
        v-if="successMessage"
        class="mb-4 rounded-xl bg-emerald-500/20 p-3 text-sm font-semibold text-emerald-100"
        role="status"
      >
        {{ successMessage }}
      </div>
      <p class="text-sm font-extrabold text-brand-200">{{ $t('Vaša prijava') }}</p>
      <h2 class="mt-2 text-xl font-black">{{ $t('Prijava je že zabeležena.') }}</h2>
      <div class="mt-4 flex items-center justify-between gap-3 rounded-xl bg-white/10 p-3">
        <span class="text-sm text-brand-100">{{ $t('Trenutno stanje') }}</span>
        <span
          class="rounded-full px-3 py-1 text-xs font-extrabold"
          :class="applicationStatusClasses[existingApplication.status]"
        >
          {{ $t(applicationStatusLabels[existingApplication.status]) }}
        </span>
      </div>
      <RouterLink class="btn-primary mt-5 w-full !bg-white !text-brand-800" to="/candidate">
        {{ $t('Spremljaj prijavo') }}
      </RouterLink>
    </template>

    <template v-else-if="processingRestricted">
      <p class="text-sm font-extrabold text-amber-200">{{ $t('Obdelava je omejena') }}</p>
      <h2 class="mt-2 text-xl font-black">{{ $t('Nove prijave so začasno ustavljene.') }}</h2>
      <p class="mt-3 text-sm leading-6 text-slate-300">
        {{ $t('Omejitev lahko prekličete v nastavitvah zasebnosti kandidatnega prostora.') }}
      </p>
      <RouterLink class="btn-primary mt-5 w-full !bg-white !text-brand-800" to="/candidate">
        {{ $t('Odpri nastavitve zasebnosti') }}
      </RouterLink>
    </template>

    <template v-else-if="!hasProfile || resumes.length === 0">
      <p class="text-sm font-extrabold text-brand-200">{{ $t('Še en korak') }}</p>
      <h2 class="mt-2 text-xl font-black">{{ $t('Pripravite podatke za prijavo.') }}</h2>
      <ul class="mt-4 space-y-2 text-sm text-slate-300">
        <li class="flex items-center gap-2">
          <span :class="hasProfile ? 'text-emerald-300' : 'text-coral-400'">{{
            hasProfile ? '✓' : '○'
          }}</span>
          {{ $t('Kandidatni profil') }}
        </li>
        <li class="flex items-center gap-2">
          <span :class="resumes.length ? 'text-emerald-300' : 'text-coral-400'">{{
            resumes.length ? '✓' : '○'
          }}</span>
          {{ $t('Vsaj en življenjepis') }}
        </li>
      </ul>
      <RouterLink class="btn-primary mt-5 w-full !bg-white !text-brand-800" to="/candidate">
        {{ $t('Dokončaj kandidatni profil') }}
      </RouterLink>
    </template>

    <template v-else-if="cleanResumes.length === 0">
      <p class="text-sm font-extrabold text-amber-200">{{ $t('Varnostni pregled') }}</p>
      <h2 class="mt-2 text-xl font-black">{{ $t('Življenjepis še ni pripravljen.') }}</h2>
      <p class="mt-3 text-sm leading-6 text-slate-300">
        {{
          $t(
            'Za prijavo potrebujete vsaj en varnostno preverjen življenjepis. Stanje dokumentov preverite v kandidatnem prostoru.',
          )
        }}
      </p>
      <RouterLink class="btn-primary mt-5 w-full !bg-white !text-brand-800" to="/candidate">
        {{ $t('Preveri življenjepise') }}
      </RouterLink>
    </template>

    <template v-else>
      <p class="text-sm font-extrabold text-brand-200">{{ $t('Oddaja prijave') }}</p>
      <h2 class="mt-2 text-xl font-black">{{ $t('Naredite naslednji korak.') }}</h2>
      <div
        v-if="successMessage"
        class="mt-4 rounded-xl bg-emerald-500/20 p-3 text-sm font-semibold text-emerald-100"
        role="status"
      >
        {{ successMessage }}
      </div>
      <div
        v-if="submitError"
        class="mt-4 rounded-xl bg-rose-500/20 p-3 text-sm text-rose-100"
        role="alert"
      >
        {{ submitError }}
      </div>
      <form class="mt-5 space-y-4" novalidate @submit.prevent="submitApplication">
        <label class="block">
          <span class="mb-1.5 block text-xs font-extrabold text-brand-100">{{
            $t('Življenjepis')
          }}</span>
          <select
            v-model="selectedResumeId"
            class="form-input !border-white/20 !bg-white/10 !text-white"
            :aria-invalid="Boolean(fieldErrors.resume_id?.[0])"
            required
          >
            <option
              v-for="resume in cleanResumes"
              :key="resume.id"
              :value="resume.id"
              class="text-slate-900"
            >
              {{ resume.display_name }}{{ resume.is_default ? $t(' (privzeti)') : '' }}
            </option>
          </select>
          <span v-if="fieldErrors.resume_id?.[0]" class="mt-1 block text-xs text-rose-200">{{
            fieldErrors.resume_id[0]
          }}</span>
        </label>
        <label class="block">
          <span class="mb-1.5 block text-xs font-extrabold text-brand-100">
            {{ $t('Spremno sporočilo') }}
            <span class="font-semibold text-brand-200">{{ $t('(neobvezno)') }}</span>
          </span>
          <textarea
            v-model="coverMessage"
            class="form-input min-h-32 resize-y !border-white/20 !bg-white/10 !text-white placeholder:!text-brand-200/70"
            :placeholder="$t('Na kratko povejte, zakaj vas priložnost zanima.')"
            maxlength="10000"
            :aria-invalid="Boolean(fieldErrors.cover_message?.[0])"
          />
          <span v-if="fieldErrors.cover_message?.[0]" class="mt-1 block text-xs text-rose-200">{{
            fieldErrors.cover_message[0]
          }}</span>
        </label>
        <p class="text-xs leading-5 text-brand-200">
          {{
            $t(
              'Z oddajo podjetju posredujete izbrani življenjepis in podatke kandidatnega profila.',
            )
          }}
        </p>
        <button
          class="btn-primary w-full !bg-white !text-brand-800"
          type="submit"
          :disabled="isSubmitting"
        >
          {{ $t(isSubmitting ? 'Oddajamo ...' : 'Oddaj prijavo') }}
        </button>
      </form>
    </template>
  </section>
</template>
