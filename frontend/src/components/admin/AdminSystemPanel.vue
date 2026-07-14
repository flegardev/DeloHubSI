<script setup lang="ts">
import { onMounted, ref } from 'vue'
import StatusPanel from '@/components/StatusPanel.vue'
import { ApiError } from '@/api/client'
import { adminOperationsApi } from '@/api/operations'
import type { PaginationMeta } from '@/types/api'
import type { AdminSystemOverview, DependencyStatus, FailedJob } from '@/types/operations'
import { formatDateValue, formatNumberValue, translate } from '@/i18n'

const system = ref<AdminSystemOverview | null>(null)
const failedJobs = ref<FailedJob[]>([])
const failedPagination = ref<PaginationMeta | null>(null)
const isLoadingSystem = ref(true)
const isLoadingFailed = ref(true)
const systemError = ref('')
const failedError = ref('')

const dependencyLabels = {
  database: 'PostgreSQL',
  redis: 'Redis',
  elasticsearch: 'Elasticsearch',
  rabbitmq: 'RabbitMQ / outbox',
} as const

const dependencyStatusLabels: Record<DependencyStatus, string> = {
  ok: 'Deluje',
  down: 'Nedosegljivo',
  not_configured: 'Ni konfigurirano',
  outbox_monitored: 'Nadzor prek outboxa',
}

function statusClass(status: DependencyStatus): string {
  if (status === 'ok' || status === 'outbox_monitored') return 'bg-emerald-50 text-emerald-700'
  if (status === 'not_configured') return 'bg-slate-100 text-slate-600'
  return 'bg-rose-50 text-rose-700'
}

async function loadSystem() {
  isLoadingSystem.value = true
  systemError.value = ''
  try {
    system.value = await adminOperationsApi.getSystem()
  } catch (error) {
    systemError.value =
      error instanceof ApiError
        ? error.message
        : translate('Stanja sistema trenutno ni mogoče naložiti.')
  } finally {
    isLoadingSystem.value = false
  }
}

async function loadFailedJobs(page = 1) {
  isLoadingFailed.value = true
  failedError.value = ''
  try {
    const response = await adminOperationsApi.getFailedJobs(page)
    failedJobs.value = response.data
    failedPagination.value = response.meta ?? null
  } catch (error) {
    failedError.value =
      error instanceof ApiError
        ? error.message
        : translate('Neuspelih opravil trenutno ni mogoče naložiti.')
  } finally {
    isLoadingFailed.value = false
  }
}

function refreshAll() {
  void Promise.all([loadSystem(), loadFailedJobs()])
}

onMounted(refreshAll)
</script>

<template>
  <section class="rounded-[1.75rem] border border-slate-200 bg-white p-5 shadow-card sm:p-7">
    <div class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <span class="eyebrow">{{ $t('Stanje sistema') }}</span>
        <h2 class="mt-2 text-2xl font-black tracking-[-0.035em] text-slate-900">
          {{ $t('Odvisnosti, vrste in neuspehi') }}
        </h2>
      </div>
      <button
        class="btn-secondary"
        type="button"
        :disabled="isLoadingSystem || isLoadingFailed"
        @click="refreshAll"
      >
        {{ $t(isLoadingSystem || isLoadingFailed ? 'Osvežujemo ...' : 'Osveži stanje') }}
      </button>
    </div>

    <StatusPanel v-if="isLoadingSystem" class="mt-5" status="loading" />
    <StatusPanel
      v-else-if="systemError"
      class="mt-5"
      status="error"
      :title="$t('Stanja sistema ni mogoče naložiti')"
      :message="systemError"
      @retry="loadSystem"
    />
    <template v-else-if="system">
      <div
        class="mt-5 rounded-2xl border p-4 sm:p-5"
        :class="
          system.status === 'ok'
            ? 'border-emerald-200 bg-emerald-50/50'
            : 'border-rose-200 bg-rose-50/50'
        "
        role="status"
      >
        <div class="flex flex-wrap items-center justify-between gap-3">
          <div>
            <p
              class="font-black"
              :class="system.status === 'ok' ? 'text-emerald-900' : 'text-rose-900'"
            >
              {{ $t(system.status === 'ok' ? 'Sistem deluje normalno' : 'Sistem deluje omejeno') }}
            </p>
            <p class="mt-1 text-xs text-slate-500">
              {{ $t('Preverjeno {date}', { date: formatDateValue(system.timestamp, 'dateTime') }) }}
            </p>
          </div>
          <span
            class="rounded-full px-3 py-1.5 text-xs font-extrabold"
            :class="
              system.status === 'ok'
                ? 'bg-emerald-100 text-emerald-800'
                : 'bg-rose-100 text-rose-800'
            "
          >
            {{ system.status.toUpperCase() }}
          </span>
        </div>
      </div>

      <div class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <article
          v-for="(status, dependency) in system.dependencies"
          :key="dependency"
          class="rounded-2xl border border-slate-200 p-4"
        >
          <p class="text-xs font-extrabold uppercase tracking-wider text-slate-400">
            {{ dependencyLabels[dependency] }}
          </p>
          <span
            class="mt-3 inline-flex rounded-full px-2.5 py-1 text-xs font-extrabold"
            :class="statusClass(status)"
          >
            {{ $t(dependencyStatusLabels[status]) }}
          </span>
        </article>
      </div>

      <div class="mt-4 grid gap-3 sm:grid-cols-3">
        <article class="rounded-2xl border border-slate-200 p-4">
          <p class="text-xs font-bold text-slate-500">{{ $t('Čakajoča opravila') }}</p>
          <p class="mt-1 text-2xl font-black text-slate-900">
            {{ formatNumberValue(system.queues.pending) }}
          </p>
        </article>
        <article class="rounded-2xl border border-slate-200 p-4">
          <p class="text-xs font-bold text-slate-500">{{ $t('Neuspela opravila') }}</p>
          <p class="mt-1 text-2xl font-black text-slate-900">
            {{ formatNumberValue(system.queues.failed) }}
          </p>
        </article>
        <article class="rounded-2xl border border-slate-200 p-4">
          <p class="text-xs font-bold text-slate-500">{{ $t('Outbox dogodki') }}</p>
          <p class="mt-1 text-2xl font-black text-slate-900">
            {{
              system.queues.outbox_pending === null
                ? $t('Ni konfigurirano')
                : formatNumberValue(system.queues.outbox_pending)
            }}
          </p>
        </article>
      </div>
    </template>

    <div class="my-7 h-px bg-slate-100" />
    <div>
      <h3 class="text-lg font-black text-slate-900">{{ $t('Zadnja neuspela opravila') }}</h3>
      <p class="mt-1 text-xs text-slate-500">
        {{ $t('Prikazana sta varna povzetka napake in vrsta; vsebina opravila ni razkrita.') }}
      </p>
    </div>

    <StatusPanel v-if="isLoadingFailed" class="mt-4" status="loading" />
    <StatusPanel
      v-else-if="failedError"
      class="mt-4"
      status="error"
      :title="$t('Opravil ni mogoče naložiti')"
      :message="failedError"
      @retry="loadFailedJobs()"
    />
    <div
      v-else-if="failedJobs.length === 0"
      class="mt-4 rounded-2xl border border-dashed border-slate-300 bg-slate-50 p-8 text-center"
      role="status"
    >
      <h4 class="font-black text-slate-900">{{ $t('Ni neuspelih opravil') }}</h4>
      <p class="mt-2 text-sm text-slate-500">
        {{ $t('Vrsta neuspelih opravil je trenutno prazna.') }}
      </p>
    </div>
    <div v-else class="mt-4 overflow-x-auto rounded-2xl border border-slate-200">
      <table class="min-w-full text-left text-sm">
        <thead class="bg-slate-50 text-xs uppercase tracking-wider text-slate-500">
          <tr>
            <th class="px-4 py-3">{{ $t('Vrsta') }}</th>
            <th class="px-4 py-3">{{ $t('Povezava') }}</th>
            <th class="px-4 py-3">{{ $t('Napaka') }}</th>
            <th class="px-4 py-3">{{ $t('Čas') }}</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <tr v-for="job in failedJobs" :key="job.id">
            <td class="whitespace-nowrap px-4 py-3 font-bold text-slate-800">{{ job.queue }}</td>
            <td class="whitespace-nowrap px-4 py-3 text-slate-600">{{ job.connection }}</td>
            <td class="min-w-72 px-4 py-3 text-xs leading-5 text-rose-700">{{ job.error }}</td>
            <td class="whitespace-nowrap px-4 py-3 text-xs text-slate-500">
              {{ formatDateValue(job.failed_at, 'dateTime') }}
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <nav
      v-if="failedPagination && failedPagination.last_page > 1"
      class="mt-5 flex items-center justify-between gap-3"
      :aria-label="$t('Strani neuspelih opravil')"
    >
      <button
        class="btn-secondary"
        type="button"
        :disabled="isLoadingFailed || failedPagination.current_page <= 1"
        @click="loadFailedJobs(failedPagination.current_page - 1)"
      >
        {{ $t('← Prejšnja') }}
      </button>
      <span class="text-xs font-bold text-slate-500">{{
        $t('Stran {current} od {last}', {
          current: failedPagination.current_page,
          last: failedPagination.last_page,
        })
      }}</span>
      <button
        class="btn-secondary"
        type="button"
        :disabled="isLoadingFailed || failedPagination.current_page >= failedPagination.last_page"
        @click="loadFailedJobs(failedPagination.current_page + 1)"
      >
        {{ $t('Naslednja →') }}
      </button>
    </nav>
  </section>
</template>
