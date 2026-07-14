<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import StatusPanel from '@/components/StatusPanel.vue'
import { ApiError } from '@/api/client'
import { employerOperationsApi } from '@/api/operations'
import type { EmployerJob } from '@/types/employer'
import type { JobAnalytics } from '@/types/operations'
import { applicationStatusClasses, applicationStatusLabels } from '@/utils/applications'
import { formatDateValue, formatNumberValue, translate } from '@/i18n'

const props = defineProps<{ job: EmployerJob }>()
defineEmits<{ close: [] }>()

const days = ref(30)
const analytics = ref<JobAnalytics | null>(null)
const isLoading = ref(true)
const loadError = ref('')

const maximumDaily = computed(() =>
  Math.max(1, ...(analytics.value?.daily.map((day) => day.views + day.applications) ?? [1])),
)
const statusEntries = computed(() =>
  Object.entries(analytics.value?.status_breakdown ?? {}).filter((entry) => entry[1] > 0),
)

function barHeight(views: number, applications: number): string {
  return String(Math.max(4, ((views + applications) / maximumDaily.value) * 100)) + '%'
}

function analyticsDate(value: string | undefined): string {
  return value ? formatDateValue(value, 'short') : translate('Ni podatka')
}

async function loadAnalytics() {
  if (days.value < 7 || days.value > 365) return
  isLoading.value = true
  loadError.value = ''
  try {
    analytics.value = await employerOperationsApi.getJobAnalytics(props.job.id, days.value)
  } catch (error) {
    loadError.value =
      error instanceof ApiError
        ? error.message
        : translate('Analitike oglasa trenutno ni mogoče naložiti.')
  } finally {
    isLoading.value = false
  }
}

watch(
  () => props.job.id,
  () => void loadAnalytics(),
  { immediate: true },
)
</script>

<template>
  <section class="overflow-hidden rounded-[1.75rem] border border-brand-200 bg-white shadow-soft">
    <header
      class="flex flex-col gap-4 border-b border-slate-200 bg-brand-50/70 p-5 sm:flex-row sm:items-end sm:justify-between sm:p-7"
    >
      <div>
        <span class="eyebrow">{{ $t('Analitika oglasa') }}</span>
        <h2 class="mt-2 text-2xl font-black tracking-[-0.035em] text-slate-950">
          {{ job.title }}
        </h2>
        <p class="mt-1 text-sm text-slate-500">
          {{ $t('Ogledi, prijave in pretvorba v izbranem obdobju.') }}
        </p>
      </div>
      <div class="flex flex-wrap items-end gap-2">
        <form class="flex items-end gap-2" @submit.prevent="loadAnalytics">
          <label>
            <span class="form-label">{{ $t('Število dni') }}</span>
            <input
              v-model.number="days"
              class="form-input w-28"
              type="number"
              min="7"
              max="365"
              required
            />
          </label>
          <button class="btn-primary" type="submit" :disabled="isLoading || days < 7 || days > 365">
            {{ $t('Prikaži') }}
          </button>
        </form>
        <button class="btn-secondary" type="button" @click="$emit('close')">
          {{ $t('Zapri analitiko') }}
        </button>
      </div>
    </header>

    <div class="p-5 sm:p-7">
      <StatusPanel v-if="isLoading" status="loading" />
      <StatusPanel
        v-else-if="loadError"
        status="error"
        :title="$t('Analitike ni mogoče naložiti')"
        :message="loadError"
        @retry="loadAnalytics"
      />

      <template v-else-if="analytics">
        <div class="grid gap-3 sm:grid-cols-3">
          <article class="rounded-2xl border border-slate-200 p-5">
            <p class="text-xs font-extrabold uppercase tracking-wider text-slate-400">
              {{ $t('Ogledi') }}
            </p>
            <p class="mt-2 text-3xl font-black text-slate-950">
              {{ formatNumberValue(analytics.views) }}
            </p>
          </article>
          <article class="rounded-2xl border border-slate-200 p-5">
            <p class="text-xs font-extrabold uppercase tracking-wider text-slate-400">
              {{ $t('Prijave') }}
            </p>
            <p class="mt-2 text-3xl font-black text-slate-950">
              {{ formatNumberValue(analytics.applications) }}
            </p>
          </article>
          <article class="rounded-2xl border border-slate-200 p-5">
            <p class="text-xs font-extrabold uppercase tracking-wider text-slate-400">
              {{ $t('Stopnja prijav') }}
            </p>
            <p class="mt-2 text-3xl font-black text-slate-950">
              {{
                analytics.conversion_rate === null
                  ? $t('Ni podatka')
                  : $t('{value} %', { value: formatNumberValue(analytics.conversion_rate) })
              }}
            </p>
          </article>
        </div>

        <section class="mt-5 rounded-2xl border border-slate-200 p-5 sm:p-6">
          <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
              <h3 class="font-black text-slate-900">{{ $t('Dnevna aktivnost') }}</h3>
              <p class="mt-1 text-xs text-slate-500">
                {{
                  $t('Obdobje od {from} do {to}', {
                    from: analyticsDate(analytics.daily[0]?.date),
                    to: analyticsDate(analytics.daily[analytics.daily.length - 1]?.date),
                  })
                }}
              </p>
            </div>
            <div class="flex gap-3 text-xs font-bold text-slate-500" aria-hidden="true">
              <span
                ><i class="mr-1 inline-block size-2 rounded-full bg-brand-500" />{{
                  $t('Ogledi')
                }}</span
              >
              <span
                ><i class="mr-1 inline-block size-2 rounded-full bg-coral-500" />{{
                  $t('Prijave')
                }}</span
              >
            </div>
          </div>
          <div
            class="mt-5 flex h-40 items-end gap-px overflow-x-auto border-b border-slate-200"
            role="img"
            :aria-label="$t('Graf dnevnih ogledov in prijav')"
          >
            <div
              v-for="day in analytics.daily"
              :key="day.date"
              class="group relative flex h-full min-w-1 flex-1 items-end"
              :title="
                $t('{date}: {views} ogledov, {applications} prijav', {
                  date: formatDateValue(day.date, 'short'),
                  views: formatNumberValue(day.views),
                  applications: formatNumberValue(day.applications),
                })
              "
            >
              <span
                class="block w-1/2 rounded-t-sm bg-brand-500"
                :style="{ height: barHeight(day.views, 0) }"
              />
              <span
                class="block w-1/2 rounded-t-sm bg-coral-500"
                :style="{ height: barHeight(0, day.applications) }"
              />
            </div>
          </div>
        </section>

        <section class="mt-5 rounded-2xl border border-slate-200 p-5 sm:p-6">
          <h3 class="font-black text-slate-900">{{ $t('Stanja prijav') }}</h3>
          <div v-if="statusEntries.length" class="mt-4 flex flex-wrap gap-2">
            <span
              v-for="[status, count] in statusEntries"
              :key="status"
              class="rounded-full px-3 py-1.5 text-xs font-extrabold"
              :class="applicationStatusClasses[status as keyof typeof applicationStatusClasses]"
            >
              {{ $t(applicationStatusLabels[status as keyof typeof applicationStatusLabels]) }}
              · {{ formatNumberValue(count) }}
            </span>
          </div>
          <p v-else class="mt-3 text-sm text-slate-500" role="status">
            {{ $t('V tem obdobju še ni prijav.') }}
          </p>
        </section>
      </template>
    </div>
  </section>
</template>
