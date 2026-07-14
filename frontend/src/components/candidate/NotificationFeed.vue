<script setup lang="ts">
import { onMounted, ref } from 'vue'
import StatusPanel from '@/components/StatusPanel.vue'
import { ApiError } from '@/api/client'
import { candidateDiscoveryApi } from '@/api/discovery'
import type { CandidateNotification, NotificationJob } from '@/types/discovery'
import type { PaginationMeta } from '@/types/api'
import { formatDateValue, formatNumberValue, translate } from '@/i18n'

const notifications = ref<CandidateNotification[]>([])
const pagination = ref<PaginationMeta | null>(null)
const isLoading = ref(true)
const loadError = ref('')
const operationError = ref('')
const busyId = ref<string | null>(null)

function notificationTitle(notification: CandidateNotification): string {
  return notification.alert_name || notification.title
}

function notificationMessage(notification: CandidateNotification): string {
  return notification.message
}

function notificationJobs(notification: CandidateNotification): NotificationJob[] {
  return notification.jobs
}

function formatDate(value: string): string {
  return formatDateValue(value, 'dateTime')
}

async function loadNotifications(page = 1) {
  isLoading.value = true
  loadError.value = ''
  try {
    const response = await candidateDiscoveryApi.getNotifications(page)
    notifications.value = response.data
    pagination.value = response.meta
  } catch (error) {
    notifications.value = []
    pagination.value = null
    loadError.value =
      error instanceof ApiError ? error.message : translate('Obvestil trenutno ni mogoče naložiti.')
  } finally {
    isLoading.value = false
  }
}

async function markRead(notification: CandidateNotification) {
  if (notification.read_at || busyId.value) return
  busyId.value = notification.id
  operationError.value = ''
  try {
    const updated = await candidateDiscoveryApi.markNotificationRead(notification.id)
    notifications.value = notifications.value.map((item) =>
      item.id === notification.id
        ? (updated ?? { ...item, read_at: new Date().toISOString() })
        : item,
    )
  } catch (error) {
    operationError.value =
      error instanceof ApiError
        ? error.message
        : translate('Obvestila trenutno ni mogoče označiti kot prebrano.')
  } finally {
    busyId.value = null
  }
}

onMounted(() => void loadNotifications())
</script>

<template>
  <section class="rounded-[1.75rem] border border-slate-200 bg-white p-6 shadow-card sm:p-8">
    <div class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <span class="eyebrow">{{ $t('Obvestila') }}</span>
        <h2 class="mt-2 text-2xl font-black tracking-[-0.035em] text-slate-900">
          {{ $t('Novi zadetki opozoril') }}
        </h2>
      </div>
      <span class="rounded-full bg-slate-100 px-3 py-1.5 text-xs font-extrabold text-slate-600">
        {{
          $t('{count} neprebranih na tej strani', {
            count: formatNumberValue(
              notifications.filter((notification) => !notification.read_at).length,
            ),
          })
        }}
      </span>
    </div>

    <p
      v-if="operationError"
      class="mt-4 rounded-xl border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800"
      role="alert"
    >
      {{ operationError }}
    </p>

    <div class="mt-6">
      <StatusPanel v-if="isLoading" status="loading" />
      <StatusPanel
        v-else-if="loadError"
        status="error"
        :title="$t('Obvestil ni mogoče naložiti')"
        :message="loadError"
        @retry="loadNotifications()"
      />
      <div
        v-else-if="notifications.length === 0"
        class="rounded-2xl border border-dashed border-slate-300 bg-slate-50 px-5 py-10 text-center"
        role="status"
      >
        <span class="mx-auto grid size-12 place-items-center rounded-xl bg-white text-xl shadow-sm"
          >◇</span
        >
        <h3 class="mt-4 font-black text-slate-900">{{ $t('Za zdaj je vse pregledano') }}</h3>
        <p class="mx-auto mt-2 max-w-md text-sm leading-6 text-slate-500">
          {{ $t('Ko aktivno opozorilo najde nove oglase, jih boste videli tukaj.') }}
        </p>
      </div>
      <div v-else class="space-y-3">
        <article
          v-for="notification in notifications"
          :key="notification.id"
          class="rounded-2xl border p-4 sm:p-5"
          :class="
            notification.read_at ? 'border-slate-200 bg-white' : 'border-brand-200 bg-brand-50/50'
          "
        >
          <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
            <div class="min-w-0">
              <div class="flex flex-wrap items-center gap-2">
                <span
                  v-if="!notification.read_at"
                  class="size-2 rounded-full bg-brand-500"
                  :aria-label="$t('Neprebrano')"
                />
                <h3 class="font-black text-slate-900">{{ notificationTitle(notification) }}</h3>
              </div>
              <p class="mt-2 text-sm leading-6 text-slate-600">
                {{ notificationMessage(notification) }}
              </p>
              <p class="mt-2 text-xs font-semibold text-slate-400">
                {{ formatDate(notification.created_at) }}
              </p>
            </div>
            <button
              v-if="!notification.read_at"
              class="btn-secondary w-full !min-h-11 sm:w-auto"
              type="button"
              :disabled="busyId === notification.id"
              @click="markRead(notification)"
            >
              {{ $t(busyId === notification.id ? 'Shranjujemo ...' : 'Označi kot prebrano') }}
            </button>
          </div>

          <ul v-if="notificationJobs(notification).length" class="mt-4 grid gap-2 sm:grid-cols-2">
            <li v-for="job in notificationJobs(notification)" :key="job.id">
              <RouterLink
                class="focus-ring block rounded-xl border border-slate-200 bg-white p-3 transition hover:border-brand-300"
                :to="job.url || { name: 'job-detail', params: { slug: job.slug } }"
              >
                <span class="block truncate text-sm font-black text-slate-900">{{
                  job.title
                }}</span>
                <span class="mt-1 block truncate text-xs text-slate-500">
                  {{ job.company }}{{ job.location ? ` · ${job.location}` : '' }}
                </span>
              </RouterLink>
            </li>
          </ul>
        </article>

        <nav
          v-if="pagination && pagination.last_page > 1"
          class="flex items-center justify-between gap-3 pt-3"
          :aria-label="$t('Strani obvestil')"
        >
          <button
            class="btn-secondary !min-h-10"
            type="button"
            :disabled="pagination.current_page <= 1"
            @click="loadNotifications(pagination.current_page - 1)"
          >
            {{ $t('← Prejšnja') }}
          </button>
          <span class="text-xs font-bold text-slate-500">
            {{
              $t('Stran {current} od {last}', {
                current: formatNumberValue(pagination.current_page),
                last: formatNumberValue(pagination.last_page),
              })
            }}
          </span>
          <button
            class="btn-secondary !min-h-10"
            type="button"
            :disabled="pagination.current_page >= pagination.last_page"
            @click="loadNotifications(pagination.current_page + 1)"
          >
            {{ $t('Naslednja →') }}
          </button>
        </nav>
      </div>
    </div>
  </section>
</template>
