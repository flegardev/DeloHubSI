<script setup lang="ts">
import { onMounted, ref } from 'vue'
import StatusPanel from '@/components/StatusPanel.vue'
import { ApiError } from '@/api/client'
import { adminApi } from '@/api/admin'
import type { PaginationMeta } from '@/types/api'
import type { AdminAuditLog } from '@/types/admin'
import { formatAdminDate } from '@/utils/admin'
import { formatNumberValue, translate } from '@/i18n'

const logs = ref<AdminAuditLog[]>([])
const pagination = ref<PaginationMeta | null>(null)
const isLoading = ref(true)
const loadError = ref('')

const actionLabels: Record<string, string> = {
  'company.verification.approved': 'Podjetje potrjeno',
  'company.verification.rejected': 'Podjetje zavrnjeno',
  'company.verification.submitted': 'Podjetje poslano v preverjanje',
  'company.verification.resubmitted': 'Preverjanje podjetja ponovno oddano',
  'job.moderation.approved': 'Oglas odobren',
  'job.moderation.rejected': 'Oglas zavrnjen',
  'job.moderation.submitted': 'Oglas poslan v pregled',
}

function actionLabel(action: string): string {
  return actionLabels[action] ? translate(actionLabels[action]) : action.replaceAll(/[._]/g, ' ')
}

function subjectLabel(log: AdminAuditLog): string {
  const type = log.auditable_type ?? log.subject_type
  const id = log.auditable_id ?? log.subject_id
  if (!type) return translate('Sistemski dogodek')
  const shortType = type.split('\\').at(-1) ?? type
  return `${shortType}${id ? ` #${id}` : ''}`
}

async function loadLogs(page = 1) {
  isLoading.value = true
  loadError.value = ''
  try {
    const response = await adminApi.getAuditLogs(page)
    logs.value = response.data
    pagination.value = response.meta ?? null
  } catch (error) {
    loadError.value =
      error instanceof ApiError
        ? error.message
        : translate('Revizijske sledi trenutno ni mogoče naložiti.')
  } finally {
    isLoading.value = false
  }
}

onMounted(loadLogs)
defineExpose({ reload: () => loadLogs(pagination.value?.current_page ?? 1) })
</script>

<template>
  <section class="rounded-[1.75rem] border border-slate-200 bg-white p-5 shadow-card sm:p-7">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
      <div>
        <span class="eyebrow">{{ $t('Revizijska sled') }}</span>
        <h2 class="mt-2 text-2xl font-black tracking-[-0.035em] text-slate-950">
          {{ $t('Nedavne skrbniške aktivnosti') }}
        </h2>
        <p class="mt-1 text-sm text-slate-500">
          {{ $t('Zapisi so samo za branje in se vodijo kot nespremenljiva zgodovina odločitev.') }}
        </p>
      </div>
      <span
        class="w-fit rounded-full bg-slate-100 px-3 py-1.5 text-xs font-extrabold text-slate-600"
      >
        {{ $t('Append-only') }}
      </span>
    </div>

    <div class="mt-6">
      <StatusPanel v-if="isLoading" status="loading" />
      <StatusPanel
        v-else-if="loadError"
        status="error"
        :title="$t('Sledi ni mogoče naložiti')"
        :message="loadError"
        @retry="loadLogs()"
      />
      <div
        v-else-if="logs.length === 0"
        class="rounded-2xl border border-dashed border-slate-300 bg-slate-50 px-5 py-10 text-center"
        role="status"
      >
        <h3 class="font-black text-slate-900">{{ $t('Še brez zabeleženih dogodkov') }}</h3>
        <p class="mt-2 text-sm text-slate-500">
          {{ $t('Prve moderacijske odločitve se bodo pojavile tukaj.') }}
        </p>
      </div>

      <ol v-else class="divide-y divide-slate-100">
        <li v-for="log in logs" :key="log.id" class="flex gap-4 py-5 first:pt-0 last:pb-0">
          <span
            class="mt-1 grid size-10 shrink-0 place-items-center rounded-xl bg-brand-50 font-black text-brand-700"
            >↳</span
          >
          <div class="min-w-0 flex-1">
            <div class="flex flex-col gap-1 sm:flex-row sm:items-start sm:justify-between sm:gap-4">
              <div>
                <h3 class="font-black capitalize text-slate-900">{{ actionLabel(log.action) }}</h3>
                <p class="mt-1 text-sm text-slate-500">
                  {{ log.actor?.name ?? $t('Sistem') }} · {{ subjectLabel(log) }}
                </p>
              </div>
              <time
                class="shrink-0 text-xs font-semibold text-slate-400"
                :datetime="log.created_at"
              >
                {{ formatAdminDate(log.created_at) }}
              </time>
            </div>
            <p v-if="log.description" class="mt-2 text-sm leading-6 text-slate-600">
              {{ log.description }}
            </p>
          </div>
        </li>
      </ol>

      <nav
        v-if="pagination && pagination.last_page > 1"
        class="mt-6 flex items-center justify-between gap-3 border-t border-slate-100 pt-5"
        :aria-label="$t('Strani revizijske sledi')"
      >
        <button
          class="btn-secondary !min-h-10"
          type="button"
          :disabled="pagination.current_page <= 1"
          @click="loadLogs(pagination.current_page - 1)"
        >
          {{ $t('← Prejšnja') }}
        </button>
        <span class="text-xs font-bold text-slate-500">{{
          $t('Stran {current} od {last}', {
            current: formatNumberValue(pagination.current_page),
            last: formatNumberValue(pagination.last_page),
          })
        }}</span>
        <button
          class="btn-secondary !min-h-10"
          type="button"
          :disabled="pagination.current_page >= pagination.last_page"
          @click="loadLogs(pagination.current_page + 1)"
        >
          {{ $t('Naslednja →') }}
        </button>
      </nav>
    </div>
  </section>
</template>
