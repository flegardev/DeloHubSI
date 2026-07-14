<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import StatusPanel from '@/components/StatusPanel.vue'
import { ApiError } from '@/api/client'
import { adminApi } from '@/api/admin'
import type { FieldErrors, PaginationMeta } from '@/types/api'
import type { AdminCompany } from '@/types/admin'
import type { CompanyStatus } from '@/types/employer'
import {
  companyVerificationClasses,
  companyVerificationLabels,
  formatAdminDate,
} from '@/utils/admin'
import { formatNumberValue, translate } from '@/i18n'

const emit = defineEmits<{ moderated: [] }>()

const companies = ref<AdminCompany[]>([])
const pagination = ref<PaginationMeta | null>(null)
const detail = ref<AdminCompany | null>(null)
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
const filters = reactive<{ search: string; status: CompanyStatus | 'all' }>({
  search: '',
  status: 'pending',
})
const appliedFilters = reactive<{ search: string; status: CompanyStatus | 'all' }>({
  search: '',
  status: 'pending',
})

function clearOperationFeedback() {
  operationError.value = ''
  successMessage.value = ''
  fieldErrors.value = {}
}

async function loadCompanies(page = 1) {
  isLoading.value = true
  loadError.value = ''
  detail.value = null
  selectedId.value = null
  try {
    const response = await adminApi.getCompanies({
      page,
      search: appliedFilters.search,
      ...(appliedFilters.status === 'all' ? {} : { status: appliedFilters.status }),
    })
    companies.value = response.data
    pagination.value = response.meta ?? null
  } catch (error) {
    loadError.value =
      error instanceof ApiError
        ? error.message
        : translate('Čakalne vrste podjetij ni mogoče naložiti.')
  } finally {
    isLoading.value = false
  }
}

function applyFilters() {
  appliedFilters.search = filters.search.trim()
  appliedFilters.status = filters.status
  void loadCompanies()
}

function resetFilters() {
  filters.search = ''
  filters.status = 'pending'
  applyFilters()
}

async function selectCompany(company: AdminCompany) {
  selectedId.value = company.id
  detail.value = null
  isLoadingDetail.value = true
  detailError.value = ''
  clearOperationFeedback()
  approveNote.value = ''
  rejectReason.value = ''
  const requestedId = company.id
  try {
    const response = await adminApi.getCompany(requestedId)
    if (selectedId.value === requestedId) detail.value = response
  } catch (error) {
    if (selectedId.value === requestedId) {
      detailError.value =
        error instanceof ApiError
          ? error.message
          : translate('Podrobnosti podjetja niso dosegljive.')
    }
  } finally {
    if (selectedId.value === requestedId) isLoadingDetail.value = false
  }
}

function replaceCompany(updated: AdminCompany) {
  companies.value = companies.value.map((company) =>
    company.id === updated.id ? { ...company, ...updated } : company,
  )
  if (selectedId.value === updated.id) detail.value = updated
}

async function approveCompany() {
  if (!detail.value) return
  const companyId = detail.value.id
  clearOperationFeedback()
  isModerating.value = true
  try {
    const updated = await adminApi.approveCompany(companyId, {
      ...(approveNote.value.trim() ? { note: approveNote.value.trim() } : {}),
    })
    replaceCompany(updated)
    approveNote.value = ''
    successMessage.value = translate('Podjetje je potrjeno.')
    emit('moderated')
  } catch (error) {
    operationError.value =
      error instanceof ApiError ? error.message : translate('Podjetja trenutno ni mogoče potrditi.')
    if (error instanceof ApiError) fieldErrors.value = error.errors
  } finally {
    isModerating.value = false
  }
}

async function rejectCompany() {
  if (!detail.value || !rejectReason.value.trim()) return
  const companyId = detail.value.id
  clearOperationFeedback()
  isModerating.value = true
  try {
    const updated = await adminApi.rejectCompany(companyId, {
      reason: rejectReason.value.trim(),
    })
    replaceCompany(updated)
    rejectReason.value = ''
    successMessage.value = translate('Podjetje je zavrnjeno, razlog pa je shranjen za delodajalca.')
    emit('moderated')
  } catch (error) {
    operationError.value =
      error instanceof ApiError ? error.message : translate('Podjetja trenutno ni mogoče zavrniti.')
    if (error instanceof ApiError) fieldErrors.value = error.errors
  } finally {
    isModerating.value = false
  }
}

onMounted(loadCompanies)
</script>

<template>
  <section class="rounded-[1.75rem] border border-slate-200 bg-white shadow-card">
    <header class="border-b border-slate-200 p-5 sm:p-7">
      <span class="eyebrow">{{ $t('Preverjanje podjetij') }}</span>
      <div class="mt-2 flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
        <div>
          <h2 class="text-2xl font-black tracking-[-0.035em] text-slate-950">
            {{ $t('Čakalna vrsta podjetij') }}
          </h2>
          <p class="mt-1 text-sm text-slate-500">
            {{ $t('Preverite registracijske podatke in zabeležite utemeljeno odločitev.') }}
          </p>
        </div>
        <form
          class="grid gap-2 sm:grid-cols-[minmax(220px,1fr)_170px_auto]"
          @submit.prevent="applyFilters"
        >
          <label>
            <span class="sr-only">{{ $t('Išči podjetje') }}</span>
            <input
              v-model="filters.search"
              class="form-input !min-h-11"
              type="search"
              :placeholder="$t('Ime ali registrska številka')"
            />
          </label>
          <label>
            <span class="sr-only">{{ $t('Stanje preverjanja') }}</span>
            <select v-model="filters.status" class="form-input !min-h-11">
              <option value="pending">{{ $t('V pregledu') }}</option>
              <option value="verified">{{ $t('Potrjena') }}</option>
              <option value="rejected">{{ $t('Zavrnjena') }}</option>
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
        :title="$t('Podjetij ni mogoče naložiti')"
        :message="loadError"
        @retry="loadCompanies()"
      />
      <div
        v-else-if="companies.length === 0"
        class="rounded-2xl border border-dashed border-slate-300 bg-slate-50 px-5 py-10 text-center"
        role="status"
      >
        <span class="mx-auto grid size-12 place-items-center rounded-xl bg-white text-xl shadow-sm"
          >✓</span
        >
        <h3 class="mt-4 font-black text-slate-900">{{ $t('Ni podjetij za ta filter') }}</h3>
        <p class="mt-2 text-sm text-slate-500">{{ $t('Čakalna vrsta je trenutno prazna.') }}</p>
        <button class="btn-secondary mt-5" type="button" @click="resetFilters">
          {{ $t('Ponastavi filtre') }}
        </button>
      </div>

      <div v-else class="grid items-start gap-6 lg:grid-cols-[340px_minmax(0,1fr)]">
        <div>
          <nav class="space-y-2" :aria-label="$t('Podjetja v moderiranju')">
            <button
              v-for="company in companies"
              :key="company.id"
              class="focus-ring w-full rounded-xl border p-4 text-left transition"
              :class="
                selectedId === company.id
                  ? 'border-brand-300 bg-brand-50'
                  : 'border-slate-200 hover:border-brand-200 hover:bg-slate-50'
              "
              type="button"
              :disabled="isModerating"
              :aria-pressed="selectedId === company.id"
              aria-controls="admin-company-detail"
              @click="selectCompany(company)"
            >
              <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                  <p class="truncate font-black text-slate-900">{{ company.name }}</p>
                  <p class="mt-1 truncate text-xs text-slate-500">
                    {{ company.registration_number || $t('Brez registrske številke') }}
                  </p>
                </div>
                <span
                  class="shrink-0 rounded-full px-2.5 py-1 text-[0.68rem] font-extrabold"
                  :class="companyVerificationClasses[company.verification_status]"
                >
                  {{ $t(companyVerificationLabels[company.verification_status]) }}
                </span>
              </div>
              <p v-if="company.latest_verification" class="mt-2 text-xs text-slate-400">
                {{ $t('Oddano') }} {{ formatAdminDate(company.latest_verification.submitted_at) }}
              </p>
            </button>
          </nav>

          <nav
            v-if="pagination && pagination.last_page > 1"
            class="mt-4 flex items-center justify-between gap-2"
            :aria-label="$t('Strani podjetij')"
          >
            <button
              class="btn-ghost !min-h-9 !px-2"
              type="button"
              :disabled="pagination.current_page <= 1"
              @click="loadCompanies(pagination.current_page - 1)"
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
              @click="loadCompanies(pagination.current_page + 1)"
            >
              {{ $t('Naslednja →') }}
            </button>
          </nav>
        </div>

        <div id="admin-company-detail" class="min-w-0 scroll-mt-40">
          <div
            v-if="!selectedId"
            class="grid min-h-72 place-items-center rounded-2xl border border-dashed border-slate-300 bg-slate-50 p-8 text-center"
            role="status"
          >
            <div>
              <p class="font-black text-slate-900">{{ $t('Izberite podjetje') }}</p>
              <p class="mt-2 text-sm text-slate-500">
                {{ $t('Prikazali se bodo podatki zadnje oddaje.') }}
              </p>
            </div>
          </div>
          <StatusPanel v-else-if="isLoadingDetail" status="loading" />
          <StatusPanel
            v-else-if="detailError"
            status="error"
            :title="$t('Podjetja ni mogoče prikazati')"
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
                    {{ $t('Podjetje') }}
                  </p>
                  <h3 class="mt-1 text-2xl font-black tracking-[-0.03em] text-slate-950">
                    {{ detail.name }}
                  </h3>
                  <p v-if="detail.owner" class="mt-1 text-sm text-slate-500">
                    {{ $t('Skrbnik:') }} {{ detail.owner.name
                    }}<span v-if="detail.owner.email"> · {{ detail.owner.email }}</span>
                  </p>
                </div>
                <span
                  class="w-fit rounded-full px-3 py-1.5 text-xs font-extrabold"
                  :class="companyVerificationClasses[detail.verification_status]"
                >
                  {{ $t(companyVerificationLabels[detail.verification_status]) }}
                </span>
              </div>
              <dl class="mt-5 grid gap-4 text-sm sm:grid-cols-2">
                <div>
                  <dt class="text-xs font-bold text-slate-400">{{ $t('Registrska številka') }}</dt>
                  <dd class="mt-1 font-bold text-slate-800">
                    {{ detail.registration_number || $t('Ni navedena') }}
                  </dd>
                  <dd
                    v-if="fieldErrors.registration_number?.[0]"
                    class="mt-1 text-xs font-semibold text-rose-700"
                  >
                    {{ fieldErrors.registration_number[0] }}
                  </dd>
                </div>
                <div v-if="detail.website">
                  <dt class="text-xs font-bold text-slate-400">{{ $t('Spletna stran') }}</dt>
                  <dd class="mt-1 break-all font-bold">
                    <a
                      class="text-brand-700 hover:text-brand-800"
                      :href="detail.website"
                      target="_blank"
                      rel="noopener noreferrer"
                      >{{ detail.website }} ↗</a
                    >
                  </dd>
                </div>
              </dl>
              <p
                v-if="detail.description"
                class="mt-5 whitespace-pre-line text-sm leading-6 text-slate-600"
              >
                {{ detail.description }}
              </p>
            </section>

            <section class="rounded-2xl border border-slate-200 bg-slate-50 p-5 sm:p-6">
              <h3 class="font-black text-slate-900">{{ $t('Zadnja zahteva za preverjanje') }}</h3>
              <template v-if="detail.latest_verification">
                <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-2">
                  <div>
                    <dt class="text-xs font-bold text-slate-400">{{ $t('Oddano') }}</dt>
                    <dd class="mt-1 font-semibold text-slate-700">
                      {{ formatAdminDate(detail.latest_verification.submitted_at) }}
                    </dd>
                  </div>
                  <div v-if="detail.latest_verification.reviewed_at">
                    <dt class="text-xs font-bold text-slate-400">{{ $t('Pregledano') }}</dt>
                    <dd class="mt-1 font-semibold text-slate-700">
                      {{ formatAdminDate(detail.latest_verification.reviewed_at) }}
                    </dd>
                  </div>
                </dl>
                <div
                  v-if="detail.latest_verification.submission_note"
                  class="mt-4 rounded-xl bg-white p-4 text-sm leading-6 text-slate-600"
                >
                  <span
                    class="block text-xs font-extrabold uppercase tracking-wide text-slate-400"
                    >{{ $t('Sporočilo delodajalca') }}</span
                  >
                  {{ detail.latest_verification.submission_note }}
                </div>
                <div
                  v-if="detail.latest_verification.review_note"
                  class="mt-3 rounded-xl bg-white p-4 text-sm leading-6 text-slate-600"
                >
                  <span
                    class="block text-xs font-extrabold uppercase tracking-wide text-slate-400"
                    >{{ $t('Zadnja odločitev') }}</span
                  >
                  {{ detail.latest_verification.review_note }}
                </div>
              </template>
              <p v-else class="mt-3 text-sm text-slate-500">
                {{ $t('Zahteva še nima zapisane oddaje.') }}
              </p>
            </section>

            <section
              v-if="detail.verification_status === 'pending'"
              class="grid gap-5 md:grid-cols-2"
            >
              <form
                class="rounded-2xl border border-emerald-200 bg-emerald-50/50 p-5"
                @submit.prevent="approveCompany"
              >
                <h3 class="font-black text-emerald-950">{{ $t('Potrdi podjetje') }}</h3>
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
                  {{ $t(isModerating ? 'Shranjujemo ...' : 'Potrdi podjetje') }}
                </button>
              </form>

              <form
                class="rounded-2xl border border-rose-200 bg-rose-50/50 p-5"
                @submit.prevent="rejectCompany"
              >
                <h3 class="font-black text-rose-950">{{ $t('Zavrni zahtevo') }}</h3>
                <label class="mt-4 block">
                  <span class="form-label">{{ $t('Razlog zavrnitve') }}</span>
                  <textarea
                    v-model="rejectReason"
                    class="form-input min-h-24 resize-y !bg-white"
                    required
                    maxlength="5000"
                    :aria-invalid="Boolean(fieldErrors.reason?.[0])"
                    :placeholder="$t('Jasno opišite, kaj mora podjetje popraviti.')"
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
              v-else
              class="rounded-2xl border border-slate-200 bg-slate-50 p-5 text-sm text-slate-600"
              role="status"
            >
              {{
                $t(
                  'Ta zahteva je zaključena. Nova odločitev bo mogoča po naslednji oddaji delodajalca.',
                )
              }}
            </section>
          </article>
        </div>
      </div>
    </div>
  </section>
</template>
