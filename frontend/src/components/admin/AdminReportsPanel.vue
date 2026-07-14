<script setup lang="ts">
import { onMounted, ref } from 'vue'
import StatusPanel from '@/components/StatusPanel.vue'
import { ApiError } from '@/api/client'
import { adminOperationsApi } from '@/api/operations'
import type { PaginationMeta } from '@/types/api'
import type { AbuseReport, ReportStatus, ReportTargetType } from '@/types/operations'
import { formatDateValue, formatNumberValue, translate } from '@/i18n'

const reports = ref<AbuseReport[]>([])
const pagination = ref<PaginationMeta | null>(null)
const statusFilter = ref<ReportStatus | ''>('open')
const targetFilter = ref<ReportTargetType | ''>('')
const isLoading = ref(true)
const loadError = ref('')
const operationError = ref('')
const successMessage = ref('')
const reviewingId = ref<number | null>(null)
const nextStatus = ref<Exclude<ReportStatus, 'open'>>('reviewing')
const resolutionNote = ref('')
const isSaving = ref(false)

const statusLabels: Record<ReportStatus, string> = {
  open: 'Odprto',
  reviewing: 'V obravnavi',
  resolved: 'Razrešeno',
  dismissed: 'Zavrnjeno kot neutemeljeno',
}

const statusClasses: Record<ReportStatus, string> = {
  open: 'bg-rose-50 text-rose-700',
  reviewing: 'bg-amber-50 text-amber-800',
  resolved: 'bg-emerald-50 text-emerald-700',
  dismissed: 'bg-slate-100 text-slate-700',
}

const targetLabels: Record<ReportTargetType, string> = {
  job: 'Oglas',
  company: 'Podjetje',
  application: 'Prijava kandidata',
}

const categoryLabels = {
  spam: 'Neželena ali zavajajoča vsebina',
  fraud: 'Sum prevare',
  discrimination: 'Diskriminatorna vsebina',
  privacy: 'Kršitev zasebnosti',
  other: 'Drugo',
} as const

async function loadReports(page = 1) {
  isLoading.value = true
  loadError.value = ''
  try {
    const response = await adminOperationsApi.getReports(
      statusFilter.value || undefined,
      targetFilter.value || undefined,
      page,
    )
    reports.value = response.data
    pagination.value = response.meta ?? null
  } catch (error) {
    loadError.value =
      error instanceof ApiError
        ? error.message
        : translate('Prijav kršitev trenutno ni mogoče naložiti.')
  } finally {
    isLoading.value = false
  }
}

function openReview(report: AbuseReport) {
  reviewingId.value = report.id
  nextStatus.value =
    report.status === 'open'
      ? 'reviewing'
      : report.status === 'reviewing'
        ? 'resolved'
        : 'reviewing'
  resolutionNote.value = report.resolution_note ?? ''
  operationError.value = ''
  successMessage.value = ''
}

function closeReview() {
  reviewingId.value = null
  resolutionNote.value = ''
}

async function saveReview(report: AbuseReport) {
  const needsNote = nextStatus.value === 'resolved' || nextStatus.value === 'dismissed'
  if (needsNote && resolutionNote.value.trim().length < 10) return
  isSaving.value = true
  operationError.value = ''
  successMessage.value = ''
  try {
    const updated = await adminOperationsApi.reviewReport(report.id, {
      status: nextStatus.value,
      resolution_note: resolutionNote.value.trim() || null,
    })
    reports.value = reports.value.map((item) => (item.id === updated.id ? updated : item))
    reviewingId.value = null
    successMessage.value = translate('Prijava {reference} je posodobljena.', {
      reference: updated.reference,
    })
  } catch (error) {
    operationError.value =
      error instanceof ApiError
        ? error.message
        : translate('Prijave kršitve trenutno ni mogoče posodobiti.')
  } finally {
    isSaving.value = false
  }
}

onMounted(loadReports)
</script>

<template>
  <section class="rounded-[1.75rem] border border-slate-200 bg-white p-5 shadow-card sm:p-7">
    <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
      <div>
        <span class="eyebrow">{{ $t('Prijave kršitev') }}</span>
        <h2 class="mt-2 text-2xl font-black tracking-[-0.035em] text-slate-900">
          {{ $t('Pregled sumljivih vsebin') }}
        </h2>
      </div>
      <form class="grid gap-2 sm:grid-cols-[180px_180px_auto]" @submit.prevent="loadReports(1)">
        <label>
          <span class="form-label">{{ $t('Stanje') }}</span>
          <select v-model="statusFilter" class="form-input">
            <option value="">{{ $t('Vsa stanja') }}</option>
            <option v-for="(label, status) in statusLabels" :key="status" :value="status">
              {{ $t(label) }}
            </option>
          </select>
        </label>
        <label>
          <span class="form-label">{{ $t('Vrsta cilja') }}</span>
          <select v-model="targetFilter" class="form-input">
            <option value="">{{ $t('Vse vrste') }}</option>
            <option v-for="(label, target) in targetLabels" :key="target" :value="target">
              {{ $t(label) }}
            </option>
          </select>
        </label>
        <button class="btn-primary self-end" type="submit" :disabled="isLoading">
          {{ $t('Filtriraj') }}
        </button>
      </form>
    </div>

    <div
      v-if="successMessage"
      class="mt-5 rounded-xl bg-emerald-50 p-3 text-sm text-emerald-800"
      role="status"
    >
      {{ successMessage }}
    </div>
    <div
      v-if="operationError"
      class="mt-5 rounded-xl bg-rose-50 p-3 text-sm text-rose-800"
      role="alert"
    >
      {{ operationError }}
    </div>

    <StatusPanel v-if="isLoading" class="mt-5" status="loading" />
    <StatusPanel
      v-else-if="loadError"
      class="mt-5"
      status="error"
      :title="$t('Prijav ni mogoče naložiti')"
      :message="loadError"
      @retry="loadReports()"
    />
    <div
      v-else-if="reports.length === 0"
      class="mt-5 rounded-2xl border border-dashed border-slate-300 bg-slate-50 p-8 text-center"
      role="status"
    >
      <h3 class="font-black text-slate-900">{{ $t('Ni prijav za izbrane filtre') }}</h3>
      <p class="mt-2 text-sm text-slate-500">
        {{ $t('Ko uporabniki prijavijo vsebino, se pojavi tukaj.') }}
      </p>
    </div>
    <div v-else class="mt-5 space-y-3">
      <article
        v-for="report in reports"
        :key="report.id"
        class="rounded-2xl border border-slate-200 p-4 sm:p-5"
      >
        <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
          <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2">
              <span
                class="rounded-full px-2.5 py-1 text-xs font-extrabold"
                :class="statusClasses[report.status]"
              >
                {{ $t(statusLabels[report.status]) }}
              </span>
              <span class="text-xs font-bold text-brand-700">
                {{ $t(targetLabels[report.target_type]) }} #{{
                  formatNumberValue(report.target_id)
                }}
              </span>
              <span class="text-xs font-bold text-slate-500">{{
                $t(categoryLabels[report.category])
              }}</span>
            </div>
            <p class="mt-3 whitespace-pre-line text-sm leading-6 text-slate-700">
              {{ report.details }}
            </p>
            <p class="mt-3 break-all text-xs text-slate-500">
              {{ report.reporter?.name ?? $t('Neznan prijavitelj') }}
              <template v-if="report.reporter?.email"> · {{ report.reporter.email }}</template>
              <template v-if="report.created_at">
                · {{ formatDateValue(report.created_at, 'dateTime') }}</template
              >
            </p>
            <p
              v-if="report.resolution_note"
              class="mt-3 rounded-xl bg-slate-50 p-3 text-xs leading-5 text-slate-600"
            >
              <strong>{{ $t('Opomba rešitve:') }}</strong> {{ report.resolution_note }}
            </p>
          </div>
          <button
            v-if="report.status === 'open' || report.status === 'reviewing'"
            class="btn-secondary shrink-0"
            type="button"
            :aria-expanded="reviewingId === report.id"
            @click="openReview(report)"
          >
            {{ $t('Obravnavaj') }}
          </button>
        </div>

        <form
          v-if="reviewingId === report.id"
          class="mt-4 grid gap-3 rounded-xl bg-slate-50 p-4 sm:grid-cols-[220px_minmax(0,1fr)_auto]"
          @submit.prevent="saveReview(report)"
        >
          <label>
            <span class="form-label">{{ $t('Naslednje stanje') }}</span>
            <select v-model="nextStatus" class="form-input">
              <option value="reviewing">{{ $t('V obravnavi') }}</option>
              <option value="resolved">{{ $t('Razrešeno') }}</option>
              <option value="dismissed">{{ $t('Zavrnjeno kot neutemeljeno') }}</option>
            </select>
          </label>
          <label>
            <span class="form-label">
              {{ $t('Opomba rešitve') }}
              <span v-if="nextStatus === 'reviewing'" class="font-normal text-slate-400">{{
                $t('(neobvezno)')
              }}</span>
            </span>
            <textarea
              v-model="resolutionNote"
              class="form-input min-h-20 resize-y"
              maxlength="2000"
              :required="nextStatus !== 'reviewing'"
              :minlength="nextStatus === 'reviewing' ? undefined : 10"
            />
          </label>
          <div class="flex items-end gap-2 sm:flex-col sm:justify-end">
            <button
              class="btn-primary"
              type="submit"
              :disabled="
                isSaving || (nextStatus !== 'reviewing' && resolutionNote.trim().length < 10)
              "
            >
              {{ $t(isSaving ? 'Shranjujemo ...' : 'Shrani') }}
            </button>
            <button class="btn-ghost" type="button" :disabled="isSaving" @click="closeReview">
              {{ $t('Prekliči') }}
            </button>
          </div>
        </form>
      </article>
    </div>

    <nav
      v-if="pagination && pagination.last_page > 1"
      class="mt-5 flex items-center justify-between gap-3"
      :aria-label="$t('Strani prijav kršitev')"
    >
      <button
        class="btn-secondary"
        type="button"
        :disabled="isLoading || pagination.current_page <= 1"
        @click="loadReports(pagination.current_page - 1)"
      >
        {{ $t('← Prejšnja') }}
      </button>
      <span class="text-xs font-bold text-slate-500">
        {{
          $t('Stran {current} od {last}', {
            current: pagination.current_page,
            last: pagination.last_page,
          })
        }}
      </span>
      <button
        class="btn-secondary"
        type="button"
        :disabled="isLoading || pagination.current_page >= pagination.last_page"
        @click="loadReports(pagination.current_page + 1)"
      >
        {{ $t('Naslednja →') }}
      </button>
    </nav>
  </section>
</template>
