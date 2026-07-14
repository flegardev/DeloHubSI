<script setup lang="ts">
import { onMounted, ref } from 'vue'
import StatusPanel from '@/components/StatusPanel.vue'
import { ApiError } from '@/api/client'
import { candidateDiscoveryApi } from '@/api/discovery'
import type { SavedJob } from '@/types/discovery'
import type { PaginationMeta } from '@/types/api'
import { formatDateValue, formatNumberValue, translate } from '@/i18n'

const savedJobs = ref<SavedJob[]>([])
const pagination = ref<PaginationMeta | null>(null)
const isLoading = ref(true)
const loadError = ref('')
const operationError = ref('')
const successMessage = ref('')
const busySlug = ref<string | null>(null)

function formatDate(value: string): string {
  return formatDateValue(value, 'short')
}

async function loadSavedJobs(page = 1) {
  isLoading.value = true
  loadError.value = ''
  try {
    const response = await candidateDiscoveryApi.getSavedJobs(page)
    savedJobs.value = response.data
    pagination.value = response.meta
  } catch (error) {
    savedJobs.value = []
    pagination.value = null
    loadError.value =
      error instanceof ApiError
        ? error.message
        : translate('Shranjenih oglasov trenutno ni mogoče naložiti.')
  } finally {
    isLoading.value = false
  }
}

async function removeSavedJob(savedJob: SavedJob) {
  busySlug.value = savedJob.job.slug
  operationError.value = ''
  successMessage.value = ''
  try {
    await candidateDiscoveryApi.unsaveJob(savedJob.job.slug)
    savedJobs.value = savedJobs.value.filter((item) => item.job.slug !== savedJob.job.slug)
    if (pagination.value) {
      pagination.value = {
        ...pagination.value,
        total: Math.max(0, pagination.value.total - 1),
      }
    }
    successMessage.value = translate('Oglas je odstranjen iz shranjenih.')

    if (savedJobs.value.length === 0 && (pagination.value?.current_page ?? 1) > 1) {
      await loadSavedJobs((pagination.value?.current_page ?? 2) - 1)
    }
  } catch (error) {
    operationError.value =
      error instanceof ApiError ? error.message : translate('Oglasa trenutno ni mogoče odstraniti.')
  } finally {
    busySlug.value = null
  }
}

onMounted(() => void loadSavedJobs())
</script>

<template>
  <section class="rounded-[1.75rem] border border-slate-200 bg-white p-6 shadow-card sm:p-8">
    <div class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <span class="eyebrow">{{ $t('Shranjeni oglasi') }}</span>
        <h2 class="mt-2 text-2xl font-black tracking-[-0.035em] text-slate-900">
          {{ $t('Priložnosti za pozneje') }}
        </h2>
      </div>
      <span class="rounded-full bg-brand-50 px-3 py-1.5 text-xs font-extrabold text-brand-700">
        {{
          $t('{count} shranjenih', {
            count: formatNumberValue(pagination?.total ?? savedJobs.length),
          })
        }}
      </span>
    </div>

    <p v-if="successMessage" class="mt-4 text-sm font-bold text-emerald-700" role="status">
      {{ successMessage }}
    </p>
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
        :title="$t('Shranjenih oglasov ni mogoče naložiti')"
        :message="loadError"
        @retry="loadSavedJobs()"
      />

      <div
        v-else-if="savedJobs.length === 0"
        class="rounded-2xl border border-dashed border-slate-300 bg-slate-50 px-5 py-10 text-center"
        role="status"
      >
        <span class="mx-auto grid size-12 place-items-center rounded-xl bg-white text-xl shadow-sm"
          >♡</span
        >
        <h3 class="mt-4 font-black text-slate-900">{{ $t('Shranite prvo priložnost') }}</h3>
        <p class="mx-auto mt-2 max-w-md text-sm leading-6 text-slate-500">
          {{ $t('Zanimive oglase lahko shranite na seznamu ali njihovi podrobni strani.') }}
        </p>
        <RouterLink class="btn-primary mt-5" to="/career-jobs">{{
          $t('Prebrskaj oglase')
        }}</RouterLink>
      </div>

      <div v-else class="space-y-3">
        <article
          v-for="savedJob in savedJobs"
          :key="savedJob.job.id"
          class="rounded-2xl border border-slate-200 p-4 sm:p-5"
        >
          <div class="flex flex-col gap-4 sm:flex-row sm:items-center">
            <div class="min-w-0 flex-1">
              <p class="truncate text-xs font-bold text-slate-500">
                {{ savedJob.job.company.name }} · {{ savedJob.job.location }}
              </p>
              <RouterLink
                class="focus-ring mt-1 inline-block rounded-md text-base font-black text-slate-900 hover:text-brand-700"
                :to="{ name: 'job-detail', params: { slug: savedJob.job.slug } }"
              >
                {{ savedJob.job.title }}
              </RouterLink>
              <p class="mt-2 text-xs text-slate-400">
                {{ $t('Shranjeno') }} {{ formatDate(savedJob.saved_at) }}
              </p>
            </div>
            <button
              class="btn-secondary w-full !min-h-11 !border-rose-200 !text-rose-700 sm:w-auto"
              type="button"
              :disabled="busySlug === savedJob.job.slug"
              :aria-label="$t('Odstrani {job} iz shranjenih', { job: savedJob.job.title })"
              @click="removeSavedJob(savedJob)"
            >
              {{ $t(busySlug === savedJob.job.slug ? 'Odstranjujemo ...' : 'Odstrani') }}
            </button>
          </div>
        </article>

        <nav
          v-if="pagination && pagination.last_page > 1"
          class="flex items-center justify-between gap-3 pt-3"
          :aria-label="$t('Strani shranjenih oglasov')"
        >
          <button
            class="btn-secondary !min-h-10"
            type="button"
            :disabled="pagination.current_page <= 1"
            @click="loadSavedJobs(pagination.current_page - 1)"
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
            @click="loadSavedJobs(pagination.current_page + 1)"
          >
            {{ $t('Naslednja →') }}
          </button>
        </nav>
      </div>
    </div>
  </section>
</template>
