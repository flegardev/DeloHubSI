<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import StatusPanel from '@/components/StatusPanel.vue'
import { ApiError } from '@/api/client'
import { adminApi } from '@/api/admin'
import type { FieldErrors, PaginationMeta } from '@/types/api'
import type { AdminJob, JobModerationStatus } from '@/types/admin'
import {
  displayTaxonomy,
  formatAdminDate,
  jobModerationClasses,
  jobModerationLabels,
} from '@/utils/admin'
import { formatNumberValue, translate } from '@/i18n'

const emit = defineEmits<{ moderated: [] }>()

const jobs = ref<AdminJob[]>([])
const pagination = ref<PaginationMeta | null>(null)
const detail = ref<AdminJob | null>(null)
const selectedId = ref<number | null>(null)
const isLoading = ref(true)
const isLoadingDetail = ref(false)
const isModerating = ref(false)
const loadError = ref('')
const detailError = ref('')
const operationError = ref('')
const successMessage = ref('')
const fieldErrors = ref<FieldErrors>({})
const approveNote = ref('')
const rejectReason = ref('')
const filters = reactive<{ search: string; status: JobModerationStatus | 'all' }>({
  search: '',
  status: 'pending',
})
const appliedFilters = reactive<{ search: string; status: JobModerationStatus | 'all' }>({
  search: '',
  status: 'pending',
})

const operationalStatusLabels: Record<AdminJob['status'], string> = {
  draft: 'Osnutek',
  published: 'Objavljen',
  paused: 'Začasno ustavljen',
  closed: 'Zaključen',
}

const workplaceLabels: Record<AdminJob['workplace'], string> = {
  on_site: 'Na lokaciji',
  hybrid: 'Hibridno',
  remote: 'Na daljavo',
}

function skillName(skill: string | { name: string }): string {
  return typeof skill === 'string' ? skill : skill.name
}

function clearOperationFeedback() {
  operationError.value = ''
  successMessage.value = ''
  fieldErrors.value = {}
}

async function loadJobs(page = 1) {
  isLoading.value = true
  loadError.value = ''
  detail.value = null
  selectedId.value = null
  try {
    const response = await adminApi.getJobs({
      page,
      search: appliedFilters.search,
      ...(appliedFilters.status === 'all' ? {} : { status: appliedFilters.status }),
    })
    jobs.value = response.data
    pagination.value = response.meta ?? null
  } catch (error) {
    loadError.value =
      error instanceof ApiError
        ? error.message
        : translate('Čakalne vrste oglasov ni mogoče naložiti.')
  } finally {
    isLoading.value = false
  }
}

function applyFilters() {
  appliedFilters.search = filters.search.trim()
  appliedFilters.status = filters.status
  void loadJobs()
}

function resetFilters() {
  filters.search = ''
  filters.status = 'pending'
  applyFilters()
}

async function selectJob(job: AdminJob) {
  selectedId.value = job.id
  detail.value = null
  isLoadingDetail.value = true
  detailError.value = ''
  clearOperationFeedback()
  approveNote.value = ''
  rejectReason.value = ''
  const requestedId = job.id
  try {
    const response = await adminApi.getJob(requestedId)
    if (selectedId.value === requestedId) detail.value = response
  } catch (error) {
    if (selectedId.value === requestedId) {
      detailError.value =
        error instanceof ApiError ? error.message : translate('Podrobnosti oglasa niso dosegljive.')
    }
  } finally {
    if (selectedId.value === requestedId) isLoadingDetail.value = false
  }
}

function replaceJob(updated: AdminJob) {
  jobs.value = jobs.value.map((job) => (job.id === updated.id ? { ...job, ...updated } : job))
  if (selectedId.value === updated.id) detail.value = updated
}

async function approveJob() {
  if (!detail.value) return
  const jobId = detail.value.id
  clearOperationFeedback()
  isModerating.value = true
  try {
    const updated = await adminApi.approveJob(jobId, {
      ...(approveNote.value.trim() ? { note: approveNote.value.trim() } : {}),
    })
    replaceJob(updated)
    approveNote.value = ''
    successMessage.value = translate('Oglas je odobren za javno objavo.')
    emit('moderated')
  } catch (error) {
    operationError.value =
      error instanceof ApiError ? error.message : translate('Oglasa trenutno ni mogoče odobriti.')
    if (error instanceof ApiError) fieldErrors.value = error.errors
  } finally {
    isModerating.value = false
  }
}

async function rejectJob() {
  if (!detail.value || !rejectReason.value.trim()) return
  const jobId = detail.value.id
  clearOperationFeedback()
  isModerating.value = true
  try {
    const updated = await adminApi.rejectJob(jobId, { reason: rejectReason.value.trim() })
    replaceJob(updated)
    rejectReason.value = ''
    successMessage.value = translate('Oglas je zavrnjen, razlog pa je viden delodajalcu.')
    emit('moderated')
  } catch (error) {
    operationError.value =
      error instanceof ApiError ? error.message : translate('Oglasa trenutno ni mogoče zavrniti.')
    if (error instanceof ApiError) fieldErrors.value = error.errors
  } finally {
    isModerating.value = false
  }
}

onMounted(loadJobs)
</script>

<template>
  <section class="rounded-[1.75rem] border border-slate-200 bg-white shadow-card">
    <header class="border-b border-slate-200 p-5 sm:p-7">
      <span class="eyebrow">{{ $t('Moderiranje oglasov') }}</span>
      <div class="mt-2 flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
        <div>
          <h2 class="text-2xl font-black tracking-[-0.035em] text-slate-950">
            {{ $t('Čakalna vrsta oglasov') }}
          </h2>
          <p class="mt-1 text-sm text-slate-500">
            {{ $t('Preglejte vsebino, pogoje in skladnost oglasa pred javno objavo.') }}
          </p>
        </div>
        <form
          class="grid gap-2 sm:grid-cols-[minmax(220px,1fr)_170px_auto]"
          @submit.prevent="applyFilters"
        >
          <label>
            <span class="sr-only">{{ $t('Išči oglas') }}</span>
            <input
              v-model="filters.search"
              class="form-input !min-h-11"
              type="search"
              :placeholder="$t('Naslov ali podjetje')"
            />
          </label>
          <label>
            <span class="sr-only">{{ $t('Stanje moderiranja') }}</span>
            <select v-model="filters.status" class="form-input !min-h-11">
              <option value="pending">{{ $t('V pregledu') }}</option>
              <option value="approved">{{ $t('Odobreni') }}</option>
              <option value="rejected">{{ $t('Zavrnjeni') }}</option>
              <option value="all">{{ $t('Vsa stanja') }}</option>
            </select>
          </label>
          <button class="btn-primary !min-h-11" type="submit">{{ $t('Filtriraj') }}</button>
        </form>
      </div>
    </header>

    <div class="p-5 sm:p-7">
      <StatusPanel v-if="isLoading" status="loading" />
      <StatusPanel
        v-else-if="loadError"
        status="error"
        :title="$t('Oglasov ni mogoče naložiti')"
        :message="loadError"
        @retry="loadJobs()"
      />
      <div
        v-else-if="jobs.length === 0"
        class="rounded-2xl border border-dashed border-slate-300 bg-slate-50 px-5 py-10 text-center"
        role="status"
      >
        <span class="mx-auto grid size-12 place-items-center rounded-xl bg-white text-xl shadow-sm"
          >✓</span
        >
        <h3 class="mt-4 font-black text-slate-900">{{ $t('Ni oglasov za ta filter') }}</h3>
        <p class="mt-2 text-sm text-slate-500">{{ $t('Čakalna vrsta je trenutno prazna.') }}</p>
        <button class="btn-secondary mt-5" type="button" @click="resetFilters">
          {{ $t('Ponastavi filtre') }}
        </button>
      </div>

      <div v-else class="grid items-start gap-6 lg:grid-cols-[340px_minmax(0,1fr)]">
        <div>
          <nav class="space-y-2" :aria-label="$t('Oglasi v moderiranju')">
            <button
              v-for="job in jobs"
              :key="job.id"
              class="focus-ring w-full rounded-xl border p-4 text-left transition"
              :class="
                selectedId === job.id
                  ? 'border-brand-300 bg-brand-50'
                  : 'border-slate-200 hover:border-brand-200 hover:bg-slate-50'
              "
              type="button"
              :disabled="isModerating"
              :aria-pressed="selectedId === job.id"
              aria-controls="admin-job-detail"
              @click="selectJob(job)"
            >
              <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                  <p class="truncate font-black text-slate-900">{{ job.title }}</p>
                  <p class="mt-1 truncate text-xs text-slate-500">{{ job.company.name }}</p>
                </div>
                <span
                  class="shrink-0 rounded-full px-2.5 py-1 text-[0.68rem] font-extrabold"
                  :class="jobModerationClasses[job.moderation_status]"
                >
                  {{ $t(jobModerationLabels[job.moderation_status]) }}
                </span>
              </div>
              <p class="mt-2 text-xs text-slate-400">
                {{ $t(job.type === 'student' ? 'Študentsko delo' : 'Karierna zaposlitev') }} ·
                {{ $t(operationalStatusLabels[job.status]) }}
              </p>
            </button>
          </nav>

          <nav
            v-if="pagination && pagination.last_page > 1"
            class="mt-4 flex items-center justify-between gap-2"
            :aria-label="$t('Strani oglasov')"
          >
            <button
              class="btn-ghost !min-h-9 !px-2"
              type="button"
              :disabled="pagination.current_page <= 1"
              @click="loadJobs(pagination.current_page - 1)"
            >
              {{ $t('← Prejšnja') }}
            </button>
            <span class="text-xs font-bold text-slate-400">{{
              $t('Stran {current} od {last}', {
                current: formatNumberValue(pagination.current_page),
                last: formatNumberValue(pagination.last_page),
              })
            }}</span>
            <button
              class="btn-ghost !min-h-9 !px-2"
              type="button"
              :disabled="pagination.current_page >= pagination.last_page"
              @click="loadJobs(pagination.current_page + 1)"
            >
              {{ $t('Naslednja →') }}
            </button>
          </nav>
        </div>

        <div id="admin-job-detail" class="min-w-0 scroll-mt-40">
          <div
            v-if="!selectedId"
            class="grid min-h-72 place-items-center rounded-2xl border border-dashed border-slate-300 bg-slate-50 p-8 text-center"
            role="status"
          >
            <div>
              <p class="font-black text-slate-900">{{ $t('Izberite oglas') }}</p>
              <p class="mt-2 text-sm text-slate-500">
                {{ $t('Prikazala se bo vsebina za moderiranje.') }}
              </p>
            </div>
          </div>
          <StatusPanel v-else-if="isLoadingDetail" status="loading" />
          <StatusPanel
            v-else-if="detailError"
            status="error"
            :title="$t('Oglasa ni mogoče prikazati')"
            :message="detailError"
          />

          <article v-else-if="detail" class="space-y-5">
            <div
              v-if="successMessage"
              class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-semibold text-emerald-800"
              role="status"
            >
              {{ successMessage }}
            </div>
            <div
              v-if="operationError"
              class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800"
              role="alert"
            >
              {{ operationError }}
            </div>

            <section class="rounded-2xl border border-slate-200 p-5 sm:p-6">
              <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                <div>
                  <p class="text-xs font-extrabold uppercase tracking-wider text-brand-600">
                    {{ detail.company.name }}
                  </p>
                  <h3 class="mt-1 text-2xl font-black tracking-[-0.03em] text-slate-950">
                    {{ detail.title }}
                  </h3>
                </div>
                <span
                  class="w-fit rounded-full px-3 py-1.5 text-xs font-extrabold"
                  :class="jobModerationClasses[detail.moderation_status]"
                >
                  {{ $t(jobModerationLabels[detail.moderation_status]) }}
                </span>
              </div>
              <dl class="mt-5 grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
                <div>
                  <dt class="text-xs font-bold text-slate-400">{{ $t('Vrsta') }}</dt>
                  <dd class="mt-1 font-bold text-slate-800">
                    {{ $t(detail.type === 'student' ? 'Študentsko delo' : 'Karierna zaposlitev') }}
                  </dd>
                </div>
                <div>
                  <dt class="text-xs font-bold text-slate-400">{{ $t('Lokacija') }}</dt>
                  <dd class="mt-1 font-bold text-slate-800">
                    {{ displayTaxonomy(detail.location) }}
                  </dd>
                </div>
                <div>
                  <dt class="text-xs font-bold text-slate-400">{{ $t('Način dela') }}</dt>
                  <dd class="mt-1 font-bold text-slate-800">
                    {{ $t(workplaceLabels[detail.workplace]) }}
                  </dd>
                </div>
                <div>
                  <dt class="text-xs font-bold text-slate-400">{{ $t('Kategorija') }}</dt>
                  <dd class="mt-1 font-bold text-slate-800">
                    {{ displayTaxonomy(detail.category) }}
                  </dd>
                </div>
                <div v-if="detail.compensation">
                  <dt class="text-xs font-bold text-slate-400">{{ $t('Plačilo') }}</dt>
                  <dd class="mt-1 font-bold text-slate-800">{{ detail.compensation }}</dd>
                </div>
                <div>
                  <dt class="text-xs font-bold text-slate-400">{{ $t('Stanje oglasa') }}</dt>
                  <dd class="mt-1 font-bold text-slate-800">
                    {{ $t(operationalStatusLabels[detail.status]) }}
                  </dd>
                </div>
                <div>
                  <dt class="text-xs font-bold text-slate-400">{{ $t('Rok oglasa') }}</dt>
                  <dd class="mt-1 font-bold text-slate-800">
                    {{ formatAdminDate(detail.expires_at, false) }}
                  </dd>
                </div>
                <div>
                  <dt class="text-xs font-bold text-slate-400">{{ $t('Ustvarjen') }}</dt>
                  <dd class="mt-1 font-bold text-slate-800">
                    {{ formatAdminDate(detail.created_at) }}
                  </dd>
                </div>
              </dl>
              <div class="my-5 h-px bg-slate-100" />
              <h4 class="font-black text-slate-900">{{ $t('Opis oglasa') }}</h4>
              <p class="mt-3 whitespace-pre-line text-sm leading-7 text-slate-600">
                {{ detail.description }}
              </p>
              <ul
                v-if="detail.skills?.length"
                class="mt-5 flex flex-wrap gap-2"
                :aria-label="$t('Znanja')"
              >
                <li
                  v-for="skill in detail.skills"
                  :key="skillName(skill)"
                  class="rounded-lg bg-slate-100 px-3 py-1.5 text-xs font-bold text-slate-700"
                >
                  {{ skillName(skill) }}
                </li>
              </ul>
            </section>

            <section
              v-if="detail.moderation_status !== 'pending'"
              class="rounded-2xl border border-slate-200 bg-slate-50 p-5"
            >
              <h3 class="font-black text-slate-900">{{ $t('Zadnja odločitev') }}</h3>
              <p
                v-if="detail.moderation_note"
                class="mt-3 whitespace-pre-line text-sm leading-6 text-slate-600"
              >
                {{ detail.moderation_note }}
              </p>
              <p class="mt-3 text-xs text-slate-400">
                {{ formatAdminDate(detail.moderated_at)
                }}<span v-if="detail.moderator"> · {{ detail.moderator.name }}</span>
              </p>
            </section>

            <section
              v-if="detail.moderation_status !== 'rejected'"
              class="grid gap-5"
              :class="detail.moderation_status === 'pending' ? 'md:grid-cols-2' : ''"
            >
              <form
                v-if="detail.moderation_status === 'pending'"
                class="rounded-2xl border border-emerald-200 bg-emerald-50/50 p-5"
                @submit.prevent="approveJob"
              >
                <h3 class="font-black text-emerald-950">{{ $t('Odobri oglas') }}</h3>
                <label class="mt-4 block">
                  <span class="form-label"
                    >{{ $t('Opomba') }}
                    <span class="font-normal text-slate-400">{{ $t('(neobvezno)') }}</span></span
                  >
                  <textarea
                    v-model="approveNote"
                    class="form-input min-h-24 resize-y !bg-white"
                    maxlength="5000"
                    :aria-invalid="Boolean(fieldErrors.note?.[0])"
                  />
                  <span v-if="fieldErrors.note?.[0]" class="mt-1 block text-xs text-rose-700">{{
                    fieldErrors.note[0]
                  }}</span>
                </label>
                <button
                  class="btn-primary mt-4 w-full !bg-emerald-700 hover:!bg-emerald-800"
                  type="submit"
                  :disabled="isModerating"
                >
                  {{ $t(isModerating ? 'Shranjujemo ...' : 'Odobri oglas') }}
                </button>
              </form>

              <form
                class="rounded-2xl border border-rose-200 bg-rose-50/50 p-5"
                @submit.prevent="rejectJob"
              >
                <h3 class="font-black text-rose-950">
                  {{
                    $t(
                      detail.moderation_status === 'approved' ? 'Umakni odobritev' : 'Zavrni oglas',
                    )
                  }}
                </h3>
                <label class="mt-4 block">
                  <span class="form-label">{{ $t('Razlog zavrnitve') }}</span>
                  <textarea
                    v-model="rejectReason"
                    class="form-input min-h-24 resize-y !bg-white"
                    required
                    maxlength="5000"
                    :aria-invalid="Boolean(fieldErrors.reason?.[0])"
                    :placeholder="$t('Navedite konkretno potrebno spremembo.')"
                  />
                  <span v-if="fieldErrors.reason?.[0]" class="mt-1 block text-xs text-rose-700">{{
                    fieldErrors.reason[0]
                  }}</span>
                </label>
                <button
                  class="btn-secondary mt-4 w-full !border-rose-300 !text-rose-700"
                  type="submit"
                  :disabled="isModerating || !rejectReason.trim()"
                >
                  {{ $t(isModerating ? 'Shranjujemo ...' : 'Zavrni z razlogom') }}
                </button>
              </form>
            </section>
            <section
              v-if="detail.moderation_status === 'rejected'"
              class="rounded-2xl border border-slate-200 bg-slate-50 p-5 text-sm text-slate-600"
              role="status"
            >
              {{
                $t(
                  'Moderiranje je zaključeno. Delodajalec lahko po spremembah oglas ponovno pošlje v pregled.',
                )
              }}
            </section>
          </article>
        </div>
      </div>
    </div>
  </section>
</template>
