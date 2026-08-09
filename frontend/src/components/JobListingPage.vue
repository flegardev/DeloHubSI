<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { storeToRefs } from 'pinia'
import { useRoute, useRouter } from 'vue-router'
import JobCard from './JobCard.vue'
import StatusPanel from './StatusPanel.vue'
import ListingAlertAction from './jobs/ListingAlertAction.vue'
import { ApiError } from '@/api/client'
import { candidateDiscoveryApi } from '@/api/discovery'
import { jobsApi } from '@/api/jobs'
import { useJobListings } from '@/composables/useJobListings'
import { useAuthStore } from '@/stores/auth'
import type {
  JobContractFilter,
  JobFilters,
  JobSeniorityFilter,
  JobSort,
  JobSortDirection,
} from '@/composables/useJobListings'
import type { JobAlertPayload } from '@/types/discovery'
import type { JobKind, TaxonomyItem, Workplace } from '@/types/jobs'
import { formatNumberValue, translate } from '@/i18n'

const props = defineProps<{ kind: JobKind }>()
const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const { isAuthenticated, status, token, user } = storeToRefs(auth)
const kindRef = computed(() => props.kind)

const copy = computed(() =>
  props.kind === 'student'
    ? {
        eyebrow: 'Za dijake in študente',
        title: 'Delo, ki se prilagodi tvojemu urniku.',
        description: 'Poišči preverjene priložnosti z jasno urno postavko, urnikom in pogoji dela.',
        searchPlaceholder: 'npr. administracija, strežba ...',
      }
    : {
        eyebrow: 'Naslednji karierni korak',
        title: 'Najdi delo, kjer boš lahko napredoval.',
        description:
          'Primerjaj kakovostne zaposlitve, način dela in pogoje pri slovenskih delodajalcih.',
        searchPlaceholder: 'npr. PHP razvijalec, marketing ...',
      },
)

const routeWorkplace =
  typeof route.query.workplace === 'string' &&
  ['remote', 'hybrid', 'on_site'].includes(route.query.workplace)
    ? (route.query.workplace as Workplace)
    : ''

function routeString(key: string): string {
  const value = route.query[key]
  return typeof value === 'string' ? value : ''
}

function routeEnum<T extends string>(key: string, options: readonly T[]): T | '' {
  const value = routeString(key)
  return options.includes(value as T) ? (value as T) : ''
}

interface JobFilterForm {
  search: string
  location: string
  workplace: Workplace | ''
  category: string
  skill: string
  featured: boolean
  published_after: string
  published_before: string
  min_compensation: string
  max_compensation: string
  seniority: JobSeniorityFilter | ''
  contract: JobContractFilter | ''
  sort: JobSort | ''
  direction: JobSortDirection
  page: number
}

const filters = reactive<JobFilterForm>({
  search: routeString('search'),
  location: routeString('location'),
  workplace: routeWorkplace,
  category: routeString('category'),
  skill: routeString('skill'),
  featured: ['1', 'true'].includes(routeString('featured')),
  published_after: routeString('published_after'),
  published_before: routeString('published_before'),
  min_compensation: routeString('min_compensation'),
  max_compensation: routeString('max_compensation'),
  seniority: routeEnum('seniority', ['entry', 'mid', 'senior', 'lead'] as const),
  contract: routeEnum('contract', ['permanent', 'fixed_term'] as const),
  sort: routeEnum('sort', ['relevance', 'date', 'compensation'] as const),
  direction: routeEnum('direction', ['asc', 'desc'] as const) || 'desc',
  page: Number(routeString('page')) > 0 ? Number(routeString('page')) : 1,
})
const categories = ref<TaxonomyItem[]>([])
const locations = ref<TaxonomyItem[]>([])
const skills = ref<TaxonomyItem[]>([])
const isLoadingTaxonomies = ref(true)
const taxonomyError = ref('')
const savedJobIds = ref<Set<number>>(new Set())
const isLoadingSavedStatuses = ref(false)
const savedStatusError = ref('')
let savedStatusRequest = 0

const initialFilters = cleanFilters()
const appliedFilters = ref<JobFilters>({ ...initialFilters })
const { jobs, meta, searchMetadata, isLoading, errorMessage, load } = useJobListings(
  kindRef,
  initialFilters,
)

const isResolvingSession = computed(
  () => status.value === 'loading' || (status.value === 'idle' && Boolean(token.value)),
)
const isCandidate = computed(() => isAuthenticated.value && user.value?.role === 'candidate')
const selectedCategory = computed(() =>
  categories.value.find((category) => category.slug === appliedFilters.value.category),
)
const selectedLocation = computed(() =>
  locations.value.find((location) => location.slug === appliedFilters.value.location),
)
const alertCriteriaError = computed(() => {
  if (taxonomyError.value) return taxonomyError.value
  if (isLoadingTaxonomies.value) return ''
  if (
    appliedFilters.value.skill ||
    appliedFilters.value.featured ||
    appliedFilters.value.published_after ||
    appliedFilters.value.published_before ||
    appliedFilters.value.min_compensation ||
    appliedFilters.value.max_compensation ||
    appliedFilters.value.seniority ||
    appliedFilters.value.contract
  ) {
    return translate(
      'Opozorila podpirajo iskalni izraz, kategorijo, lokacijo in način dela. Za varno opozorilo počistite druge filtre.',
    )
  }
  if (appliedFilters.value.category && !selectedCategory.value) {
    return translate(
      'Izbrane kategorije ni mogoče pretvoriti v varno opozorilo. Osvežite izbor in poskusite znova.',
    )
  }
  if (appliedFilters.value.location && !selectedLocation.value) {
    return translate(
      'Izbrane lokacije ni mogoče pretvoriti v varno opozorilo. Osvežite izbor in poskusite znova.',
    )
  }

  return ''
})
const alertPayload = computed<Omit<JobAlertPayload, 'frequency' | 'is_active'>>(() => {
  const criteria = [
    appliedFilters.value.search,
    selectedCategory.value?.name,
    selectedLocation.value?.name,
  ].filter((value): value is string => Boolean(value))
  const baseName = translate(props.kind === 'student' ? 'Študentska dela' : 'Karierne zaposlitve')

  return {
    name: `${baseName}${criteria.length ? ` · ${criteria.join(', ')}` : ''}`.slice(0, 120),
    keywords: appliedFilters.value.search || null,
    job_type: props.kind,
    workplace: appliedFilters.value.workplace || null,
    category_id: selectedCategory.value?.id ?? null,
    location_id: selectedLocation.value?.id ?? null,
  }
})
const activeFilterCount = computed(
  () =>
    Object.entries(appliedFilters.value).filter(
      ([key, value]) => key !== 'page' && key !== 'direction' && value !== '' && value !== false,
    ).length,
)
const activeAdvancedFilterCount = computed(
  () =>
    [
      appliedFilters.value.skill,
      appliedFilters.value.featured,
      appliedFilters.value.published_after,
      appliedFilters.value.published_before,
      appliedFilters.value.min_compensation,
      appliedFilters.value.max_compensation,
      appliedFilters.value.seniority,
      appliedFilters.value.contract,
      appliedFilters.value.sort,
    ].filter(Boolean).length,
)

function cleanFilters(): JobFilters {
  return {
    ...(filters.search.trim() ? { search: filters.search.trim() } : {}),
    ...(filters.location.trim() ? { location: filters.location.trim() } : {}),
    ...(filters.workplace ? { workplace: filters.workplace } : {}),
    ...(filters.category ? { category: filters.category } : {}),
    ...(filters.skill ? { skill: filters.skill } : {}),
    ...(filters.featured ? { featured: true } : {}),
    ...(filters.published_after ? { published_after: filters.published_after } : {}),
    ...(filters.published_before ? { published_before: filters.published_before } : {}),
    ...(filters.min_compensation.trim()
      ? { min_compensation: filters.min_compensation.trim() }
      : {}),
    ...(filters.max_compensation.trim()
      ? { max_compensation: filters.max_compensation.trim() }
      : {}),
    ...(props.kind === 'career' && filters.seniority ? { seniority: filters.seniority } : {}),
    ...(props.kind === 'career' && filters.contract ? { contract: filters.contract } : {}),
    ...(filters.sort ? { sort: filters.sort, direction: filters.direction } : {}),
    ...(filters.page > 1 ? { page: filters.page } : {}),
  }
}

function routeQuery(filtersToApply: JobFilters): Record<string, string> {
  return {
    ...(filtersToApply.search ? { search: filtersToApply.search } : {}),
    ...(filtersToApply.location ? { location: filtersToApply.location } : {}),
    ...(filtersToApply.workplace ? { workplace: filtersToApply.workplace } : {}),
    ...(filtersToApply.category ? { category: filtersToApply.category } : {}),
    ...(filtersToApply.skill ? { skill: filtersToApply.skill } : {}),
    ...(filtersToApply.featured ? { featured: '1' } : {}),
    ...(filtersToApply.published_after ? { published_after: filtersToApply.published_after } : {}),
    ...(filtersToApply.published_before
      ? { published_before: filtersToApply.published_before }
      : {}),
    ...(filtersToApply.min_compensation
      ? { min_compensation: filtersToApply.min_compensation }
      : {}),
    ...(filtersToApply.max_compensation
      ? { max_compensation: filtersToApply.max_compensation }
      : {}),
    ...(filtersToApply.seniority ? { seniority: filtersToApply.seniority } : {}),
    ...(filtersToApply.contract ? { contract: filtersToApply.contract } : {}),
    ...(filtersToApply.sort ? { sort: filtersToApply.sort } : {}),
    ...(filtersToApply.direction ? { direction: filtersToApply.direction } : {}),
    ...(filtersToApply.page ? { page: String(filtersToApply.page) } : {}),
  }
}

function submitSearch() {
  filters.page = 1
  const query = cleanFilters()
  appliedFilters.value = { ...query }
  void router.replace({ query: routeQuery(query) })
  void load(query)
}

function prefersReducedMotion() {
  return (
    typeof window.matchMedia === 'function' &&
    window.matchMedia('(prefers-reduced-motion:' + 'reduce)').matches
  )
}

function changePage(page: number) {
  filters.page = page
  const query = { ...appliedFilters.value, page }
  appliedFilters.value = query
  void router.replace({ query: routeQuery(query) })
  void load(query)
  window.scrollTo({
    top: 260,
    behavior: prefersReducedMotion() ? 'auto' : 'smooth',
  })
}

function applySuggestion(suggestion: string) {
  filters.search = suggestion
  submitSearch()
}

function resetFilters() {
  Object.assign(filters, {
    search: '',
    location: '',
    workplace: '',
    category: '',
    skill: '',
    featured: false,
    published_after: '',
    published_before: '',
    min_compensation: '',
    max_compensation: '',
    seniority: '',
    contract: '',
    sort: '',
    direction: 'desc',
    page: 1,
  } satisfies JobFilterForm)
  submitSearch()
}

function setJobSaved(jobId: number, saved: boolean) {
  const next = new Set(savedJobIds.value)
  if (saved) next.add(jobId)
  else next.delete(jobId)
  savedJobIds.value = next
}

function captureSaveError(message: string) {
  savedStatusError.value = message
}

async function loadTaxonomies() {
  isLoadingTaxonomies.value = true
  taxonomyError.value = ''
  const [categoryResult, locationResult, skillResult] = await Promise.allSettled([
    jobsApi.getCategories(),
    jobsApi.getLocations(),
    jobsApi.getSkills(),
  ])
  categories.value = categoryResult.status === 'fulfilled' ? categoryResult.value : []
  locations.value = locationResult.status === 'fulfilled' ? locationResult.value : []
  skills.value = skillResult.status === 'fulfilled' ? skillResult.value : []
  if (
    categoryResult.status === 'rejected' ||
    locationResult.status === 'rejected' ||
    skillResult.status === 'rejected'
  ) {
    taxonomyError.value = translate(
      'Kategorij, lokacij ali spretnosti trenutno ni mogoče naložiti. Poskusite znova.',
    )
  }
  isLoadingTaxonomies.value = false
}

watch(
  [() => jobs.value.map((job) => job.id).join(','), isCandidate, isResolvingSession],
  async () => {
    const requestId = ++savedStatusRequest
    savedStatusError.value = ''

    if (isResolvingSession.value || !isCandidate.value || jobs.value.length === 0) {
      savedJobIds.value = new Set()
      isLoadingSavedStatuses.value = false
      return
    }

    isLoadingSavedStatuses.value = true
    try {
      const ids = await candidateDiscoveryApi.getSavedJobIds(jobs.value.map((job) => job.id))
      if (requestId === savedStatusRequest) savedJobIds.value = new Set(ids)
    } catch (error) {
      if (requestId !== savedStatusRequest) return
      savedJobIds.value = new Set()
      savedStatusError.value =
        error instanceof ApiError
          ? error.message
          : translate('Shranjene oglase trenutno ni mogoče preveriti.')
    } finally {
      if (requestId === savedStatusRequest) isLoadingSavedStatuses.value = false
    }
  },
  { immediate: true },
)

onMounted(() => void loadTaxonomies())
</script>

<template>
  <main id="main-content">
    <section class="relative overflow-hidden bg-brand-950 py-14 text-white sm:py-20">
      <div
        class="absolute inset-0 opacity-20"
        aria-hidden="true"
        style="
          background-image: radial-gradient(circle at 1px 1px, #93b3ff 1px, transparent 0);
          background-size: 24px 24px;
        "
      />
      <div class="page-container relative">
        <span class="eyebrow !text-brand-200">{{ $t(copy.eyebrow) }}</span>
        <h1
          class="mt-4 max-w-3xl text-4xl font-black leading-[1.08] tracking-[-0.045em] sm:text-5xl"
        >
          {{ $t(copy.title) }}
        </h1>
        <p class="mt-5 max-w-2xl text-base leading-7 text-brand-100/80 sm:text-lg">
          {{ $t(copy.description) }}
        </p>
      </div>
    </section>

    <section class="bg-slate-50 pb-20">
      <div class="page-container">
        <form
          class="relative -top-6 grid gap-3 rounded-2xl border border-slate-200 bg-white p-3 shadow-soft sm:grid-cols-2 lg:grid-cols-[1.1fr_0.72fr_0.58fr_0.58fr_auto]"
          :aria-label="$t('Filtri prostih mest')"
          @submit.prevent="submitSearch"
        >
          <label class="relative">
            <span class="sr-only">{{ $t('Kaj iščete?') }}</span>
            <svg
              class="pointer-events-none absolute left-3.5 top-1/2 size-5 -translate-y-1/2 text-slate-400"
              viewBox="0 0 24 24"
              fill="none"
              aria-hidden="true"
            >
              <circle cx="11" cy="11" r="7" stroke="currentColor" stroke-width="1.8" />
              <path
                d="m16 16 4 4"
                stroke="currentColor"
                stroke-width="1.8"
                stroke-linecap="round"
              />
            </svg>
            <input
              v-model="filters.search"
              class="form-input !pl-11"
              type="search"
              :placeholder="$t(copy.searchPlaceholder)"
            />
          </label>
          <label>
            <span class="sr-only">{{ $t('Lokacija') }}</span>
            <select v-model="filters.location" class="form-input">
              <option value="">{{ $t('Vse lokacije') }}</option>
              <option v-for="location in locations" :key="location.id" :value="location.slug">
                {{ $t(location.name) }}
              </option>
            </select>
          </label>
          <label>
            <span class="sr-only">{{ $t('Način dela') }}</span>
            <select v-model="filters.workplace" class="form-input">
              <option value="">{{ $t('Vsi načini') }}</option>
              <option value="on_site">{{ $t('Na lokaciji') }}</option>
              <option value="hybrid">{{ $t('Hibridno') }}</option>
              <option value="remote">{{ $t('Na daljavo') }}</option>
            </select>
          </label>
          <label v-if="categories.length">
            <span class="sr-only">{{ $t('Kategorija') }}</span>
            <select v-model="filters.category" class="form-input">
              <option value="">{{ $t('Vse kategorije') }}</option>
              <option v-for="category in categories" :key="category.id" :value="category.slug">
                {{ $t(category.name) }}
              </option>
            </select>
          </label>
          <button class="btn-primary sm:col-span-2 lg:col-span-1 lg:min-w-24" type="submit">
            {{ $t('Išči') }}
          </button>

          <details
            class="col-span-full rounded-xl border border-slate-200 bg-slate-50/70 p-3"
            :open="activeAdvancedFilterCount > 0"
          >
            <summary class="cursor-pointer text-sm font-black text-slate-700">
              {{ $t('Več filtrov') }}
            </summary>
            <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
              <label>
                <span class="form-label">{{ $t('Spretnost') }}</span>
                <select v-model="filters.skill" class="form-input">
                  <option value="">{{ $t('Vse spretnosti') }}</option>
                  <option v-for="skill in skills" :key="skill.id" :value="skill.slug">
                    {{ $t(skill.name) }}
                  </option>
                </select>
              </label>

              <label v-if="kind === 'career'">
                <span class="form-label">{{ $t('Seniornost') }}</span>
                <select v-model="filters.seniority" class="form-input">
                  <option value="">{{ $t('Vse ravni') }}</option>
                  <option value="entry">{{ $t('Začetna raven') }}</option>
                  <option value="mid">{{ $t('Samostojna raven') }}</option>
                  <option value="senior">{{ $t('Višja raven') }}</option>
                  <option value="lead">{{ $t('Vodstvena raven') }}</option>
                </select>
              </label>

              <label v-if="kind === 'career'">
                <span class="form-label">{{ $t('Vrsta pogodbe') }}</span>
                <select v-model="filters.contract" class="form-input">
                  <option value="">{{ $t('Vse pogodbe') }}</option>
                  <option value="permanent">{{ $t('Nedoločen čas') }}</option>
                  <option value="fixed_term">{{ $t('Določen čas') }}</option>
                </select>
              </label>

              <label>
                <span class="form-label">
                  {{ $t(kind === 'student' ? 'Najnižja urna postavka (€)' : 'Najnižja plača (€)') }}
                </span>
                <input
                  v-model="filters.min_compensation"
                  class="form-input"
                  type="number"
                  min="0"
                  :step="kind === 'student' ? '0.01' : '1'"
                />
              </label>

              <label>
                <span class="form-label">
                  {{ $t(kind === 'student' ? 'Najvišja urna postavka (€)' : 'Najvišja plača (€)') }}
                </span>
                <input
                  v-model="filters.max_compensation"
                  class="form-input"
                  type="number"
                  :min="filters.min_compensation || '0'"
                  :step="kind === 'student' ? '0.01' : '1'"
                />
              </label>

              <label>
                <span class="form-label">{{ $t('Objavljeno od') }}</span>
                <input
                  v-model="filters.published_after"
                  class="form-input"
                  type="date"
                  :max="filters.published_before || undefined"
                />
              </label>

              <label>
                <span class="form-label">{{ $t('Objavljeno do') }}</span>
                <input
                  v-model="filters.published_before"
                  class="form-input"
                  type="date"
                  :min="filters.published_after || undefined"
                />
              </label>

              <label>
                <span class="form-label">{{ $t('Razvrsti') }}</span>
                <select v-model="filters.sort" class="form-input">
                  <option value="">{{ $t('Pametna privzeta razvrstitev') }}</option>
                  <option value="relevance">{{ $t('Ustreznost') }}</option>
                  <option value="date">{{ $t('Datum objave') }}</option>
                  <option value="compensation">{{ $t('Plačilo') }}</option>
                </select>
              </label>

              <label v-if="filters.sort">
                <span class="form-label">{{ $t('Smer razvrstitve') }}</span>
                <select v-model="filters.direction" class="form-input">
                  <option value="desc">{{ $t('Padajoče') }}</option>
                  <option value="asc">{{ $t('Naraščajoče') }}</option>
                </select>
              </label>

              <label
                class="flex min-h-12 items-center gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm font-bold text-slate-700"
              >
                <input v-model="filters.featured" class="size-4" type="checkbox" />
                <span>{{ $t('Samo izpostavljeni oglasi') }}</span>
              </label>

              <div class="flex items-end">
                <button class="btn-secondary w-full" type="button" @click="resetFilters">
                  {{ $t('Počisti filtre') }}
                </button>
              </div>
            </div>
          </details>
        </form>

        <div
          v-if="activeFilterCount > 0"
          class="relative -top-3 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-brand-100 bg-brand-50 px-4 py-3 text-sm text-brand-950"
          role="status"
        >
          <span class="font-extrabold">
            {{ $t('Aktivni filtri: {count}', { count: formatNumberValue(activeFilterCount) }) }}
          </span>
          <button
            class="min-h-11 rounded-lg px-3 font-extrabold text-brand-700 hover:bg-white"
            type="button"
            @click="resetFilters"
          >
            {{ $t('Počisti filtre') }}
          </button>
        </div>

        <div
          v-if="taxonomyError"
          class="relative -top-3 flex flex-col gap-3 rounded-xl border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800 sm:flex-row sm:items-center sm:justify-between"
          role="alert"
        >
          <span>{{ taxonomyError }}</span>
          <button
            class="shrink-0 font-black underline decoration-2 underline-offset-4"
            type="button"
            :disabled="isLoadingTaxonomies"
            @click="loadTaxonomies"
          >
            {{ $t(isLoadingTaxonomies ? 'Poskušamo ...' : 'Poskusi znova') }}
          </button>
        </div>

        <div
          v-if="searchMetadata?.suggestions.length"
          class="relative -top-2 flex flex-wrap items-center gap-2 rounded-xl border border-brand-100 bg-brand-50 p-3 text-sm text-brand-950"
          role="status"
        >
          <span class="font-bold">{{ $t('Ste morda mislili:') }}</span>
          <button
            v-for="suggestion in searchMetadata.suggestions"
            :key="suggestion"
            class="rounded-full bg-white px-3 py-1.5 font-black text-brand-700 shadow-sm hover:bg-brand-100"
            type="button"
            @click="applySuggestion(suggestion)"
          >
            {{ suggestion }}
          </button>
        </div>

        <div class="mt-2 grid items-start gap-7 lg:grid-cols-[240px_minmax(0,1fr)]">
          <aside
            class="hidden rounded-2xl border border-slate-200 bg-white p-5 lg:block"
            :aria-label="$t('Namigi za iskanje')"
          >
            <p class="text-sm font-extrabold text-slate-900">{{ $t('Pametnejše iskanje') }}</p>
            <p class="mt-2 text-sm leading-6 text-slate-500">
              {{
                $t('Uporabi naziv, spretnost ali podjetje ter zoži rezultate s podrobnimi filtri.')
              }}
            </p>
            <div class="my-5 h-px bg-slate-100" />
            <p class="text-xs font-bold uppercase tracking-wider text-slate-400">
              {{ $t('Varnost') }}
            </p>
            <p class="mt-2 text-sm leading-6 text-slate-500">
              {{ $t('Preveri pogoje in nikoli ne plačuj za možnost prijave.') }}
            </p>
          </aside>

          <div class="min-w-0">
            <div class="mb-4 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
              <div>
                <p class="text-sm font-bold text-brand-700">{{ $t('Aktualne priložnosti') }}</p>
                <h2 class="mt-1 text-2xl font-black tracking-[-0.035em] text-slate-900">
                  {{
                    isLoading
                      ? $t('Iščemo zate ...')
                      : $t('{count} prostih mest', {
                          count: formatNumberValue(meta?.total ?? jobs.length),
                        })
                  }}
                </h2>
              </div>
              <ListingAlertAction
                :payload="alertPayload"
                :criteria-loading="isLoadingTaxonomies"
                :criteria-error="alertCriteriaError"
              />
            </div>

            <div
              v-if="savedStatusError"
              class="mb-4 flex items-start justify-between gap-3 rounded-xl border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800"
              role="alert"
            >
              <span>{{ savedStatusError }}</span>
              <button
                class="shrink-0 font-black"
                type="button"
                :aria-label="$t('Zapri napako shranjevanja')"
                @click="savedStatusError = ''"
              >
                ×
              </button>
            </div>

            <StatusPanel v-if="isLoading" status="loading" />
            <StatusPanel
              v-else-if="errorMessage"
              status="error"
              :message="errorMessage"
              @retry="load(appliedFilters)"
            />
            <StatusPanel v-else-if="jobs.length === 0" status="empty" />
            <div v-else class="space-y-3">
              <JobCard
                v-for="job in jobs"
                :key="job.id"
                :job="job"
                :saved="savedJobIds.has(job.id)"
                :saved-status-loading="isLoadingSavedStatuses"
                @update:saved="setJobSaved(job.id, $event)"
                @save-error="captureSaveError"
              />
            </div>

            <nav
              v-if="!isLoading && !errorMessage && meta && meta.last_page > 1"
              class="mt-7 flex items-center justify-between gap-4"
              :aria-label="$t('Strani rezultatov')"
            >
              <button
                class="btn-secondary"
                type="button"
                :disabled="meta.current_page <= 1"
                @click="changePage(meta.current_page - 1)"
              >
                {{ $t('← Prejšnja') }}
              </button>
              <span class="text-sm font-semibold text-slate-500">
                {{
                  $t('Stran {current} od {last}', {
                    current: formatNumberValue(meta.current_page),
                    last: formatNumberValue(meta.last_page),
                  })
                }}
              </span>
              <button
                class="btn-secondary"
                type="button"
                :disabled="meta.current_page >= meta.last_page"
                @click="changePage(meta.current_page + 1)"
              >
                {{ $t('Naslednja →') }}
              </button>
            </nav>
          </div>
        </div>
      </div>
    </section>
  </main>
</template>
