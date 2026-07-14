<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import StatusPanel from '@/components/StatusPanel.vue'
import { ApiError } from '@/api/client'
import { adminOperationsApi } from '@/api/operations'
import type { PaginationMeta } from '@/types/api'
import type { AdminPrivacyRequest, AdminPrivacyRequestFilters } from '@/types/operations'
import type { PrivacyRequestStatus, PrivacyRequestType } from '@/types/privacy'
import { formatDateValue, formatNumberValue, translate } from '@/i18n'

const requests = ref<AdminPrivacyRequest[]>([])
const pagination = ref<PaginationMeta | null>(null)
const typeFilter = ref<PrivacyRequestType | ''>('')
const statusFilter = ref<PrivacyRequestStatus | ''>('')
const candidateIdFilter = ref('')
const requestedFromFilter = ref('')
const requestedToFilter = ref('')
const appliedFilters = ref<AdminPrivacyRequestFilters>({})
const requestedPage = ref(1)
const isLoading = ref(true)
const loadError = ref('')

const typeLabels: Record<PrivacyRequestType, string> = {
  export: 'Izvoz podatkov',
  restriction: 'Omejitev obdelave',
  erasure: 'Izbris računa',
}

const statusLabels: Record<PrivacyRequestStatus, string> = {
  pending: 'Čaka',
  processing: 'V obdelavi',
  completed: 'Zaključeno',
  rejected: 'Zavrnjeno',
  cancelled: 'Preklicano',
}

const statusClasses: Record<PrivacyRequestStatus, string> = {
  pending: 'bg-slate-100 text-slate-700',
  processing: 'bg-amber-50 text-amber-800',
  completed: 'bg-emerald-50 text-emerald-700',
  rejected: 'bg-rose-50 text-rose-700',
  cancelled: 'bg-slate-100 text-slate-500',
}

const outcomeLabels: Record<string, string> = {
  json_delivered: 'JSON izvoz je bil dostavljen',
  processing_restricted: 'Obdelava je omejena',
  already_restricted: 'Obdelava je bila že omejena',
  processing_resumed: 'Obdelava se je nadaljevala',
  already_unrestricted: 'Obdelava ni bila omejena',
  account_anonymized: 'Račun je anonimiziran',
  erasure_failed: 'Anonimizacija ni uspela',
}

const invalidDateRange = computed(
  () =>
    Boolean(requestedFromFilter.value) &&
    Boolean(requestedToFilter.value) &&
    requestedFromFilter.value > requestedToFilter.value,
)

const hasFilters = computed(() =>
  Boolean(
    typeFilter.value ||
    statusFilter.value ||
    candidateIdFilter.value ||
    requestedFromFilter.value ||
    requestedToFilter.value,
  ),
)

function currentFilterValues(): AdminPrivacyRequestFilters {
  const candidateId = Number(candidateIdFilter.value)

  return {
    ...(typeFilter.value ? { type: typeFilter.value } : {}),
    ...(statusFilter.value ? { status: statusFilter.value } : {}),
    ...(Number.isInteger(candidateId) && candidateId > 0 ? { candidateId } : {}),
    ...(requestedFromFilter.value ? { requestedFrom: requestedFromFilter.value } : {}),
    ...(requestedToFilter.value ? { requestedTo: requestedToFilter.value } : {}),
  }
}

function outcomeLabel(outcomeCode: string | null): string {
  if (!outcomeCode) return translate('Rezultat še ni zabeležen')
  return translate(outcomeLabels[outcomeCode] ?? 'Rezultat je zabeležen')
}

async function loadRequests(page = requestedPage.value) {
  const targetPage = Math.max(1, Math.trunc(page))
  isLoading.value = true
  requestedPage.value = targetPage
  loadError.value = ''

  try {
    const response = await adminOperationsApi.getPrivacyRequests({
      ...appliedFilters.value,
      page: targetPage,
    })
    requests.value = response.data
    pagination.value = response.meta ?? null
    requestedPage.value = response.meta?.current_page ?? targetPage
  } catch (error) {
    loadError.value =
      error instanceof ApiError
        ? error.message
        : translate('Zahtev za zasebnost trenutno ni mogoče naložiti.')
  } finally {
    isLoading.value = false
  }
}

async function applyFilters() {
  if (invalidDateRange.value) return
  appliedFilters.value = currentFilterValues()
  await loadRequests(1)
}

async function clearFilters() {
  typeFilter.value = ''
  statusFilter.value = ''
  candidateIdFilter.value = ''
  requestedFromFilter.value = ''
  requestedToFilter.value = ''
  appliedFilters.value = {}
  await loadRequests(1)
}

onMounted(loadRequests)
</script>

<template>
  <section
    class="rounded-[1.75rem] border border-slate-200 bg-white p-5 shadow-card sm:p-7"
    aria-labelledby="admin-privacy-requests-heading"
  >
    <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
      <div>
        <span class="eyebrow">{{ $t('Zahteve za zasebnost') }}</span>
        <h2
          id="admin-privacy-requests-heading"
          class="mt-2 text-2xl font-black tracking-[-0.035em] text-slate-900"
        >
          {{ $t('Nadzor zahtev in življenjskega cikla') }}
        </h2>
        <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-500">
          {{
            $t(
              'Pregled minimalnega nabora podatkov o zahtevah kandidatov, brez upravljalnih dejanj.',
            )
          }}
        </p>
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <span
          v-if="pagination"
          class="rounded-full bg-brand-50 px-3 py-1.5 text-xs font-extrabold text-brand-700"
        >
          {{ $t('{count} zahtev', { count: formatNumberValue(pagination.total) }) }}
        </span>
        <span class="rounded-full bg-slate-100 px-3 py-1.5 text-xs font-extrabold text-slate-600">
          {{ $t('Samo za pregled') }}
        </span>
      </div>
    </div>

    <form
      class="mt-6 grid gap-3 sm:grid-cols-2 xl:grid-cols-5"
      :aria-label="$t('Filtri zahtev za zasebnost')"
      @submit.prevent="applyFilters"
    >
      <label>
        <span class="form-label">{{ $t('Vrsta zahteve') }}</span>
        <select v-model="typeFilter" class="form-input" name="type">
          <option value="">{{ $t('Vse vrste zahtev') }}</option>
          <option v-for="(label, type) in typeLabels" :key="type" :value="type">
            {{ $t(label) }}
          </option>
        </select>
      </label>
      <label>
        <span class="form-label">{{ $t('Stanje zahteve') }}</span>
        <select v-model="statusFilter" class="form-input" name="status">
          <option value="">{{ $t('Vsa stanja') }}</option>
          <option v-for="(label, status) in statusLabels" :key="status" :value="status">
            {{ $t(label) }}
          </option>
        </select>
      </label>
      <label>
        <span class="form-label">{{ $t('ID kandidata') }}</span>
        <input
          v-model="candidateIdFilter"
          class="form-input"
          type="number"
          name="candidate_id"
          inputmode="numeric"
          min="1"
          step="1"
          :placeholder="$t('npr. 42')"
        />
      </label>
      <label>
        <span class="form-label">{{ $t('Zahtevano od') }}</span>
        <input
          v-model="requestedFromFilter"
          class="form-input"
          type="date"
          name="requested_from"
          :max="requestedToFilter || undefined"
        />
      </label>
      <label>
        <span class="form-label">{{ $t('Zahtevano do') }}</span>
        <input
          v-model="requestedToFilter"
          class="form-input"
          type="date"
          name="requested_to"
          :min="requestedFromFilter || undefined"
        />
      </label>

      <p
        v-if="invalidDateRange"
        class="text-sm font-semibold text-rose-700 sm:col-span-2 xl:col-span-5"
        role="alert"
      >
        {{ $t('Začetni datum ne sme biti poznejši od končnega.') }}
      </p>

      <div
        class="flex flex-col-reverse gap-2 sm:col-span-2 sm:flex-row sm:justify-end xl:col-span-5"
      >
        <button
          class="btn-ghost"
          type="button"
          :disabled="isLoading || !hasFilters"
          @click="clearFilters"
        >
          {{ $t('Počisti filtre') }}
        </button>
        <button class="btn-primary" type="submit" :disabled="isLoading || invalidDateRange">
          {{ $t('Filtriraj') }}
        </button>
      </div>
    </form>

    <StatusPanel v-if="isLoading && requests.length === 0" class="mt-6" status="loading" />
    <StatusPanel
      v-else-if="loadError && requests.length === 0"
      class="mt-6"
      status="error"
      :title="$t('Zahtev ni mogoče naložiti')"
      :message="loadError"
      @retry="loadRequests()"
    />
    <template v-else>
      <div
        v-if="loadError"
        class="mt-6 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-900"
        role="alert"
      >
        <span>{{ loadError }}</span>
        <button class="btn-secondary" type="button" @click="loadRequests()">
          {{ $t('Poskusi znova') }}
        </button>
      </div>

      <div
        v-if="requests.length === 0"
        class="mt-6 rounded-2xl border border-dashed border-slate-300 bg-slate-50 p-8 text-center"
        role="status"
      >
        <h3 class="font-black text-slate-900">{{ $t('Ni zahtev za izbrane filtre') }}</h3>
        <p class="mt-2 text-sm leading-6 text-slate-500">
          {{ $t('Spremenite vrsto, stanje, kandidata ali datumsko obdobje.') }}
        </p>
      </div>

      <div
        v-else
        class="mt-6 space-y-3 transition-opacity"
        :class="isLoading ? 'opacity-60' : ''"
        :aria-busy="isLoading"
      >
        <article
          v-for="request in requests"
          :key="request.reference"
          class="grid gap-5 rounded-2xl border border-slate-200 p-4 sm:p-5 lg:grid-cols-[minmax(0,1fr)_minmax(260px,0.65fr)]"
        >
          <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2">
              <span
                class="rounded-full bg-brand-50 px-2.5 py-1 text-xs font-extrabold text-brand-700"
              >
                {{ $t(typeLabels[request.type]) }}
              </span>
              <span
                class="rounded-full px-2.5 py-1 text-xs font-extrabold"
                :class="statusClasses[request.status]"
              >
                {{ $t(statusLabels[request.status]) }}
              </span>
            </div>

            <p class="mt-3 text-xs font-bold uppercase tracking-wider text-slate-400">
              {{ $t('Sklic zahteve') }}
            </p>
            <p class="mt-1 break-all font-mono text-sm font-bold text-slate-800">
              {{ request.reference }}
            </p>

            <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-3">
              <div>
                <dt class="text-xs font-bold text-slate-400">{{ $t('Datum zahteve') }}</dt>
                <dd class="mt-1 font-semibold text-slate-700">
                  {{ formatDateValue(request.requested_at, 'dateTime') }}
                </dd>
              </div>
              <div v-if="request.completed_at">
                <dt class="text-xs font-bold text-slate-400">{{ $t('Zaključeno') }}</dt>
                <dd class="mt-1 font-semibold text-slate-700">
                  {{ formatDateValue(request.completed_at, 'dateTime') }}
                </dd>
              </div>
              <div v-if="request.cancelled_at">
                <dt class="text-xs font-bold text-slate-400">{{ $t('Preklicano') }}</dt>
                <dd class="mt-1 font-semibold text-slate-700">
                  {{ formatDateValue(request.cancelled_at, 'dateTime') }}
                </dd>
              </div>
            </dl>

            <div class="mt-4 rounded-xl bg-slate-50 p-3">
              <p class="text-xs font-bold text-slate-400">{{ $t('Rezultat') }}</p>
              <p class="mt-1 text-sm font-semibold text-slate-700">
                {{ outcomeLabel(request.outcome_code) }}
              </p>
            </div>
          </div>

          <div class="rounded-xl border border-slate-100 bg-slate-50/70 p-4">
            <p class="text-xs font-extrabold uppercase tracking-wider text-slate-400">
              {{ $t('Kandidat') }}
            </p>
            <template v-if="request.candidate">
              <div class="mt-2 flex flex-wrap items-center gap-2">
                <h3 class="font-black text-slate-900">{{ request.candidate.name }}</h3>
                <span
                  v-if="request.candidate.anonymized_at"
                  class="rounded-full bg-slate-200 px-2 py-1 text-xs font-bold text-slate-600"
                >
                  {{ $t('Anonimiziran') }}
                </span>
              </div>
              <p class="mt-1 break-all text-sm text-slate-600">{{ request.candidate.email }}</p>
              <p class="mt-2 text-xs font-semibold text-slate-400">
                {{ $t('Kandidat #{id}', { id: formatNumberValue(request.candidate.id) }) }}
              </p>
              <p v-if="request.candidate.anonymized_at" class="mt-3 text-xs text-slate-500">
                {{
                  $t('Anonimiziran {date}', {
                    date: formatDateValue(request.candidate.anonymized_at, 'dateTime'),
                  })
                }}
              </p>
            </template>
            <p v-else class="mt-2 text-sm text-slate-500">
              {{ $t('Kandidat ni več na voljo') }}
            </p>
          </div>
        </article>
      </div>

      <nav
        v-if="pagination && pagination.last_page > 1"
        class="mt-6 flex items-center justify-between gap-3"
        :aria-label="$t('Strani zahtev za zasebnost')"
      >
        <button
          class="btn-secondary"
          type="button"
          :disabled="isLoading || pagination.current_page <= 1"
          :aria-label="$t('Prejšnja stran zahtev za zasebnost')"
          @click="loadRequests(pagination.current_page - 1)"
        >
          {{ $t('← Prejšnja') }}
        </button>
        <span class="text-xs font-bold text-slate-500" aria-live="polite">
          {{
            $t('Stran {current} od {last}', {
              current: formatNumberValue(pagination.current_page),
              last: formatNumberValue(pagination.last_page),
            })
          }}
        </span>
        <button
          class="btn-secondary"
          type="button"
          :disabled="isLoading || pagination.current_page >= pagination.last_page"
          :aria-label="$t('Naslednja stran zahtev za zasebnost')"
          @click="loadRequests(pagination.current_page + 1)"
        >
          {{ $t('Naslednja →') }}
        </button>
        <span v-if="isLoading" class="sr-only" role="status">
          {{ $t('Nalaganje strani zahtev za zasebnost ...') }}
        </span>
      </nav>
    </template>
  </section>
</template>
