<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import ApplicationMessageThread from '@/components/applications/ApplicationMessageThread.vue'
import StatusPanel from '@/components/StatusPanel.vue'
import { ApiError } from '@/api/client'
import { applicationsEmployerApi } from '@/api/applications'
import type { ApplicationNote, ApplicationStatus, EmployerApplication } from '@/types/applications'
import type { PaginationMeta } from '@/types/api'
import type { EmployerJob } from '@/types/employer'
import {
  applicationEventStatus,
  applicationStatusClasses,
  applicationStatusLabels,
  employerStatusTransitions,
  formatApplicationDate,
} from '@/utils/applications'
import { resumeScanClasses, resumeScanDescriptions, resumeScanLabels } from '@/utils/resumes'
import { formatNumberValue, translate } from '@/i18n'

const props = defineProps<{ job: EmployerJob }>()
defineEmits<{ close: [] }>()

const applications = ref<EmployerApplication[]>([])
const pagination = ref<PaginationMeta | null>(null)
const selectedId = ref<number | null>(null)
const detail = ref<EmployerApplication | null>(null)
const notes = ref<ApplicationNote[]>([])
const isLoading = ref(true)
const loadError = ref('')
const isLoadingDetail = ref(false)
const detailError = ref('')
const operationError = ref('')
const successMessage = ref('')
const selectedStatus = ref<ApplicationStatus>('reviewing')
const statusNote = ref('')
const newNote = ref('')
const isUpdatingStatus = ref(false)
const isAddingNote = ref(false)
const isDownloading = ref(false)

const candidate = computed(() => detail.value?.candidate ?? detail.value?.applicant ?? null)
const candidateProfile = computed(() => candidate.value?.profile ?? null)
const availableStatuses = computed(() =>
  detail.value ? employerStatusTransitions[detail.value.status] : [],
)

function displayLocation(): string {
  const location = candidateProfile.value?.location ?? candidate.value?.location
  if (!location) return ''
  return typeof location === 'string' ? location : location.name
}

async function loadApplications(page = 1) {
  isLoading.value = true
  loadError.value = ''
  selectedId.value = null
  detail.value = null
  try {
    const response = await applicationsEmployerApi.getJobApplications(props.job.id, page)
    applications.value = response.data
    pagination.value = response.meta ?? null
  } catch (error) {
    loadError.value =
      error instanceof ApiError ? error.message : translate('Prijav trenutno ni mogoče naložiti.')
  } finally {
    isLoading.value = false
  }
}

async function selectApplication(application: EmployerApplication) {
  if (selectedId.value === application.id && detail.value) return
  selectedId.value = application.id
  detail.value = null
  notes.value = []
  isLoadingDetail.value = true
  detailError.value = ''
  operationError.value = ''
  successMessage.value = ''
  try {
    const [applicationDetail, applicationNotes] = await Promise.all([
      applicationsEmployerApi.getApplication(application.id),
      applicationsEmployerApi.getNotes(application.id),
    ])
    detail.value = applicationDetail
    notes.value = applicationNotes
    selectedStatus.value =
      employerStatusTransitions[applicationDetail.status][0] ?? applicationDetail.status
  } catch (error) {
    detailError.value =
      error instanceof ApiError
        ? error.message
        : translate('Podrobnosti prijave trenutno niso dosegljive.')
  } finally {
    isLoadingDetail.value = false
  }
}

async function updateStatus() {
  if (!detail.value || selectedStatus.value === detail.value.status) return
  const currentDetail = detail.value
  isUpdatingStatus.value = true
  operationError.value = ''
  successMessage.value = ''
  try {
    const updated = await applicationsEmployerApi.updateStatus(
      currentDetail.id,
      selectedStatus.value,
      statusNote.value,
    )
    if (selectedId.value !== currentDetail.id) return
    const merged: EmployerApplication = { ...currentDetail, ...updated }
    if (!updated.history && currentDetail.history) merged.history = currentDetail.history
    if (!updated.notes && currentDetail.notes) merged.notes = currentDetail.notes
    detail.value = merged
    applications.value = applications.value.map((application) =>
      application.id === updated.id ? { ...application, ...updated } : application,
    )
    statusNote.value = ''
    successMessage.value = translate('Stanje je posodobljeno na »{status}«.', {
      status: translate(applicationStatusLabels[updated.status]),
    })
    selectedStatus.value = employerStatusTransitions[updated.status][0] ?? updated.status
  } catch (error) {
    operationError.value =
      error instanceof ApiError ? error.message : translate('Stanja trenutno ni mogoče posodobiti.')
    selectedStatus.value =
      employerStatusTransitions[currentDetail.status][0] ?? currentDetail.status
  } finally {
    isUpdatingStatus.value = false
  }
}

async function addNote() {
  if (!detail.value || !newNote.value.trim()) return
  isAddingNote.value = true
  operationError.value = ''
  successMessage.value = ''
  try {
    const note = await applicationsEmployerApi.addNote(detail.value.id, newNote.value.trim())
    notes.value.push(note)
    newNote.value = ''
    successMessage.value = translate('Interna opomba je dodana.')
  } catch (error) {
    operationError.value =
      error instanceof ApiError ? error.message : translate('Opombe trenutno ni mogoče shraniti.')
  } finally {
    isAddingNote.value = false
  }
}

async function downloadResume() {
  if (!detail.value) return
  if (detail.value.resume?.scan_status !== 'clean') {
    operationError.value = translate(
      'Življenjepis ni na voljo, dokler varnostni pregled ni uspešno zaključen.',
    )
    return
  }
  isDownloading.value = true
  operationError.value = ''
  try {
    const refreshed = await applicationsEmployerApi.getApplication(detail.value.id)
    detail.value = refreshed
    if (!refreshed.resume?.download_url) {
      operationError.value = translate('Povezava za prenos ni na voljo. Poskusite znova.')
      return
    }
    window.location.assign(refreshed.resume.download_url)
  } catch (error) {
    operationError.value =
      error instanceof ApiError
        ? error.message
        : translate('Življenjepisa trenutno ni mogoče prenesti.')
  } finally {
    isDownloading.value = false
  }
}

watch(
  () => props.job.id,
  () => loadApplications(),
  { immediate: true },
)
</script>

<template>
  <section class="overflow-hidden rounded-[1.75rem] border border-brand-200 bg-white shadow-soft">
    <header
      class="flex flex-col gap-4 border-b border-slate-200 bg-brand-50/70 p-5 sm:flex-row sm:items-center sm:justify-between sm:p-7"
    >
      <div>
        <span class="eyebrow">{{ $t('Kandidatni lijak') }}</span>
        <h2 class="mt-2 text-2xl font-black tracking-[-0.035em] text-slate-950">{{ job.title }}</h2>
        <p class="mt-1 text-sm text-slate-500">
          {{ $t('Pregled prijav, sprememb stanja in internih opomb.') }}
        </p>
      </div>
      <button class="btn-secondary shrink-0" type="button" @click="$emit('close')">
        {{ $t('Zapri prijave') }}
      </button>
    </header>

    <div class="p-5 sm:p-7">
      <StatusPanel v-if="isLoading" status="loading" />
      <StatusPanel
        v-else-if="loadError"
        status="error"
        :title="$t('Prijav ni mogoče naložiti')"
        :message="loadError"
        @retry="loadApplications"
      />

      <div
        v-else-if="applications.length === 0"
        class="rounded-2xl border border-dashed border-slate-300 bg-slate-50 px-5 py-10 text-center"
        role="status"
      >
        <span class="mx-auto grid size-11 place-items-center rounded-xl bg-white text-xl shadow-sm"
          >◎</span
        >
        <h3 class="mt-4 font-black text-slate-900">{{ $t('Še brez prijav') }}</h3>
        <p class="mt-2 text-sm text-slate-500">{{ $t('Nove prijave se bodo pojavile tukaj.') }}</p>
      </div>

      <div v-else class="grid items-start gap-6 lg:grid-cols-[300px_minmax(0,1fr)]">
        <nav class="space-y-2" :aria-label="$t('Prijavljeni kandidati')">
          <button
            v-for="application in applications"
            :key="application.id"
            class="focus-ring w-full rounded-xl border p-4 text-left transition"
            :class="
              selectedId === application.id
                ? 'border-brand-300 bg-brand-50'
                : 'border-slate-200 hover:border-brand-200 hover:bg-slate-50'
            "
            type="button"
            @click="selectApplication(application)"
          >
            <div class="flex items-start justify-between gap-2">
              <div class="min-w-0">
                <p class="truncate font-black text-slate-900">
                  {{ application.candidate?.name ?? application.applicant?.name ?? $t('Kandidat') }}
                </p>
                <p class="mt-1 text-xs text-slate-500">
                  {{ formatApplicationDate(application.submitted_at) }}
                </p>
              </div>
              <span
                class="shrink-0 rounded-full px-2 py-1 text-[0.68rem] font-extrabold"
                :class="applicationStatusClasses[application.status]"
              >
                {{ $t(applicationStatusLabels[application.status]) }}
              </span>
            </div>
          </button>
          <div
            v-if="pagination && pagination.last_page > 1"
            class="flex items-center justify-between gap-2 pt-2"
          >
            <button
              class="btn-ghost !min-h-9 !px-2"
              type="button"
              :disabled="pagination.current_page <= 1"
              :aria-label="$t('Prejšnja stran kandidatov')"
              @click="loadApplications(pagination.current_page - 1)"
            >
              {{ $t('← Prejšnja') }}
            </button>
            <span class="text-xs font-bold text-slate-400">
              {{
                $t('Stran {current} od {last}', {
                  current: formatNumberValue(pagination.current_page),
                  last: formatNumberValue(pagination.last_page),
                })
              }}
            </span>
            <button
              class="btn-ghost !min-h-9 !px-2"
              type="button"
              :disabled="pagination.current_page >= pagination.last_page"
              :aria-label="$t('Naslednja stran kandidatov')"
              @click="loadApplications(pagination.current_page + 1)"
            >
              {{ $t('Naslednja →') }}
            </button>
          </div>
        </nav>

        <div class="min-w-0">
          <div
            v-if="!selectedId"
            class="grid min-h-64 place-items-center rounded-2xl border border-dashed border-slate-300 bg-slate-50 p-8 text-center"
            role="status"
          >
            <div>
              <p class="font-black text-slate-900">{{ $t('Izberite kandidata') }}</p>
              <p class="mt-2 text-sm text-slate-500">
                {{ $t('Odprli se bodo profil, življenjepis in zgodovina.') }}
              </p>
            </div>
          </div>
          <StatusPanel v-else-if="isLoadingDetail" status="loading" />
          <StatusPanel
            v-else-if="detailError"
            status="error"
            :title="$t('Prijave ni mogoče prikazati')"
            :message="detailError"
          />

          <div v-else-if="detail && candidate" class="space-y-5">
            <div
              v-if="successMessage"
              class="rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm font-semibold text-emerald-800"
              role="status"
            >
              {{ successMessage }}
            </div>
            <div
              v-if="operationError"
              class="rounded-xl border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800"
              role="alert"
            >
              {{ operationError }}
            </div>

            <section class="rounded-2xl border border-slate-200 p-5 sm:p-6">
              <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                <div>
                  <p class="text-xs font-extrabold uppercase tracking-wider text-brand-600">
                    {{ $t('Kandidat') }}
                  </p>
                  <h3 class="mt-1 text-2xl font-black tracking-[-0.03em] text-slate-950">
                    {{ candidate.name }}
                  </h3>
                  <p
                    v-if="candidateProfile?.headline"
                    class="mt-1 text-sm font-semibold text-slate-600"
                  >
                    {{ candidateProfile.headline }}
                  </p>
                </div>
                <span
                  class="w-fit rounded-full px-3 py-1.5 text-xs font-extrabold"
                  :class="applicationStatusClasses[detail.status]"
                >
                  {{ $t(applicationStatusLabels[detail.status]) }}
                </span>
              </div>

              <dl class="mt-5 grid gap-3 text-sm sm:grid-cols-2">
                <div>
                  <dt class="text-xs font-bold text-slate-400">{{ $t('E-pošta') }}</dt>
                  <dd class="mt-1 break-all font-bold text-slate-800">
                    <a
                      class="text-brand-700 hover:text-brand-800"
                      :href="`mailto:${candidate.email}`"
                      >{{ candidate.email }}</a
                    >
                  </dd>
                </div>
                <div v-if="candidateProfile?.phone ?? candidate.phone">
                  <dt class="text-xs font-bold text-slate-400">{{ $t('Telefon') }}</dt>
                  <dd class="mt-1 font-bold text-slate-800">
                    <a :href="`tel:${candidateProfile?.phone ?? candidate.phone}`">{{
                      candidateProfile?.phone ?? candidate.phone
                    }}</a>
                  </dd>
                </div>
                <div v-if="displayLocation()">
                  <dt class="text-xs font-bold text-slate-400">{{ $t('Lokacija') }}</dt>
                  <dd class="mt-1 font-bold text-slate-800">{{ displayLocation() }}</dd>
                </div>
                <div v-if="candidateProfile?.career_profile?.current_title">
                  <dt class="text-xs font-bold text-slate-400">{{ $t('Trenutno področje') }}</dt>
                  <dd class="mt-1 font-bold text-slate-800">
                    {{ candidateProfile.career_profile.current_title }}
                  </dd>
                </div>
              </dl>
              <p
                v-if="candidateProfile?.bio"
                class="mt-5 whitespace-pre-line text-sm leading-6 text-slate-600"
              >
                {{ candidateProfile.bio }}
              </p>
            </section>

            <div class="grid gap-5 md:grid-cols-2">
              <section class="rounded-2xl border border-slate-200 p-5">
                <h3 class="font-black text-slate-900">{{ $t('Spremno sporočilo') }}</h3>
                <p class="mt-3 whitespace-pre-line text-sm leading-6 text-slate-600">
                  {{ detail.cover_message || $t('Kandidat ni dodal spremnega sporočila.') }}
                </p>
              </section>
              <section class="rounded-2xl border border-slate-200 p-5">
                <h3 class="font-black text-slate-900">{{ $t('Življenjepis') }}</h3>
                <p class="mt-3 text-sm font-semibold text-slate-600">
                  {{ detail.resume?.display_name ?? $t('Dokument ni več na voljo') }}
                </p>
                <template v-if="detail.resume">
                  <span
                    class="mt-2 inline-flex rounded-full px-2.5 py-1 text-xs font-extrabold"
                    :class="resumeScanClasses[detail.resume.scan_status]"
                  >
                    {{ $t(resumeScanLabels[detail.resume.scan_status]) }}
                  </span>
                  <p class="mt-2 text-xs leading-5 text-slate-500">
                    {{ $t(resumeScanDescriptions[detail.resume.scan_status]) }}
                  </p>
                </template>
                <button
                  v-if="detail.resume"
                  class="btn-secondary mt-4"
                  type="button"
                  :disabled="isDownloading || detail.resume.scan_status !== 'clean'"
                  @click="downloadResume"
                >
                  {{ $t(isDownloading ? 'Pripravljamo ...' : 'Prenesi življenjepis') }}
                </button>
                <p class="mt-2 text-xs leading-5 text-slate-400">
                  {{ $t('Povezava se ustvari na novo in velja pet minut.') }}
                </p>
              </section>
            </div>

            <ApplicationMessageThread :application-id="detail.id" :status="detail.status" />

            <section class="rounded-2xl border border-slate-200 p-5 sm:p-6">
              <h3 class="font-black text-slate-900">{{ $t('Spremeni stanje') }}</h3>
              <p v-if="availableStatuses.length === 0" class="mt-2 text-sm text-slate-500">
                <template v-if="detail.status === 'withdrawn'">
                  {{ $t('Kandidat je prijavo umaknil, zato sprememba stanja ni več omogočena.') }}
                </template>
                <template v-else-if="detail.status === 'hired'">
                  {{ $t('Kandidat je sprejet. To je končno stanje prijave.') }}
                </template>
                <template v-else>
                  {{ $t('Prijava je zaključena kot zavrnjena. To je končno stanje prijave.') }}
                </template>
              </p>
              <form
                v-else
                class="mt-4 grid gap-4 sm:grid-cols-[minmax(0,220px)_minmax(0,1fr)_auto] sm:items-end"
                @submit.prevent="updateStatus"
              >
                <label class="block">
                  <span class="form-label">{{ $t('Novo stanje') }}</span>
                  <select v-model="selectedStatus" class="form-input">
                    <option
                      v-for="statusOption in availableStatuses"
                      :key="statusOption"
                      :value="statusOption"
                    >
                      {{ $t(applicationStatusLabels[statusOption]) }}
                    </option>
                  </select>
                </label>
                <label class="block">
                  <span class="form-label"
                    >{{ $t('Opomba ob spremembi') }}
                    <span class="font-normal text-slate-400">{{ $t('(neobvezno)') }}</span></span
                  >
                  <input
                    v-model="statusNote"
                    class="form-input"
                    type="text"
                    :placeholder="$t('npr. Razgovor dogovorjen za petek')"
                    maxlength="5000"
                  />
                </label>
                <button class="btn-primary" type="submit" :disabled="isUpdatingStatus">
                  {{ $t(isUpdatingStatus ? 'Shranjujemo ...' : 'Posodobi') }}
                </button>
              </form>
            </section>

            <div class="grid gap-5 md:grid-cols-2">
              <section class="rounded-2xl border border-slate-200 p-5">
                <h3 class="font-black text-slate-900">{{ $t('Zgodovina stanj') }}</h3>
                <ol v-if="detail.history?.length" class="mt-4 space-y-4">
                  <li
                    v-for="(event, index) in detail.history"
                    :key="event.id ?? `${event.created_at}-${index}`"
                    class="flex gap-3 text-sm"
                  >
                    <span class="mt-1.5 size-2 shrink-0 rounded-full bg-brand-500" />
                    <div>
                      <p class="font-bold text-slate-800">
                        {{
                          applicationEventStatus(event)
                            ? $t(applicationStatusLabels[applicationEventStatus(event)!])
                            : $t('Posodobitev')
                        }}
                      </p>
                      <p v-if="event.note" class="mt-1 leading-5 text-slate-600">
                        {{ event.note }}
                      </p>
                      <p class="mt-1 text-xs text-slate-400">
                        {{ formatApplicationDate(event.created_at)
                        }}<span v-if="event.changed_by"> · {{ event.changed_by.name }}</span>
                      </p>
                    </div>
                  </li>
                </ol>
                <p v-else class="mt-3 text-sm text-slate-500">
                  {{ $t('Ni zabeleženih sprememb.') }}
                </p>
              </section>

              <section class="rounded-2xl border border-amber-200 bg-amber-50/50 p-5">
                <div class="flex items-center justify-between gap-3">
                  <h3 class="font-black text-slate-900">{{ $t('Interne opombe') }}</h3>
                  <span
                    class="rounded-full bg-amber-100 px-2 py-1 text-[0.68rem] font-extrabold text-amber-800"
                    >{{ $t('Samo ekipa') }}</span
                  >
                </div>
                <div v-if="notes.length" class="mt-4 space-y-3">
                  <article
                    v-for="note in notes"
                    :key="note.id"
                    class="rounded-xl bg-white p-3 text-sm shadow-sm"
                  >
                    <p class="whitespace-pre-line leading-5 text-slate-700">{{ note.body }}</p>
                    <p class="mt-2 text-xs text-slate-400">
                      {{ note.author?.name ?? $t('Ekipa') }} ·
                      {{ formatApplicationDate(note.created_at) }}
                    </p>
                  </article>
                </div>
                <p v-else class="mt-3 text-sm text-slate-500">
                  {{ $t('Še brez internih opomb.') }}
                </p>
                <form class="mt-4" @submit.prevent="addNote">
                  <label class="form-label" for="pipeline-note">{{
                    $t('Nova interna opomba')
                  }}</label>
                  <textarea
                    id="pipeline-note"
                    v-model="newNote"
                    class="form-input min-h-24 resize-y !bg-white"
                    required
                    maxlength="10000"
                    :placeholder="$t('Dodajte opombo za sodelavce ...')"
                  />
                  <button
                    class="btn-secondary mt-3 w-full"
                    type="submit"
                    :disabled="isAddingNote || !newNote.trim()"
                  >
                    {{ $t(isAddingNote ? 'Shranjujemo ...' : 'Dodaj opombo') }}
                  </button>
                </form>
              </section>
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>
</template>
