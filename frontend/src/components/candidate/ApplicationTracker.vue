<script setup lang="ts">
import { ref, watch } from 'vue'
import ApplicationMessageThread from '@/components/applications/ApplicationMessageThread.vue'
import { ApiError } from '@/api/client'
import { candidateApi } from '@/api/applications'
import type { CandidateApplication } from '@/types/applications'
import type { PaginationMeta } from '@/types/api'
import {
  activeApplicationStatuses,
  applicationEventStatus,
  applicationStatusClasses,
  applicationStatusLabels,
  formatApplicationDate,
} from '@/utils/applications'
import { formatNumberValue, translate } from '@/i18n'

const props = withDefaults(
  defineProps<{
    applications: CandidateApplication[]
    withdrawingId: number | null
    pagination: PaginationMeta | null
    loadingPage: boolean
    readOnly?: boolean
  }>(),
  { readOnly: false },
)

defineEmits<{
  withdraw: [application: CandidateApplication]
  page: [page: number]
}>()

const selectedId = ref<number | null>(null)
const selectedApplication = ref<CandidateApplication | null>(null)
const isLoadingDetail = ref(false)
const detailError = ref('')

watch(
  () => props.applications,
  (applications) => {
    if (!selectedId.value) return
    const current = applications.find((application) => application.id === selectedId.value)
    if (current && selectedApplication.value) {
      selectedApplication.value = { ...selectedApplication.value, ...current }
    }
  },
  { deep: true },
)

async function selectApplication(application: CandidateApplication) {
  if (selectedId.value === application.id) {
    selectedId.value = null
    selectedApplication.value = null
    return
  }

  selectedId.value = application.id
  selectedApplication.value = null
  isLoadingDetail.value = true
  detailError.value = ''
  try {
    selectedApplication.value = await candidateApi.getApplication(application.id)
  } catch (error) {
    detailError.value =
      error instanceof ApiError
        ? error.message
        : translate('Podrobnosti prijave trenutno niso dosegljive.')
  } finally {
    isLoadingDetail.value = false
  }
}
</script>

<template>
  <section class="rounded-[1.75rem] border border-slate-200 bg-white p-6 shadow-card sm:p-8">
    <div class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <span class="eyebrow">{{ $t('Moje prijave') }}</span>
        <h2 class="mt-2 text-2xl font-black tracking-[-0.035em] text-slate-900">
          {{ $t('Spremljajte naslednje korake') }}
        </h2>
      </div>
      <span class="rounded-full bg-slate-100 px-3 py-1.5 text-xs font-extrabold text-slate-600">
        {{ $t('{count} prijav', { count: formatNumberValue(applications.length) }) }}
      </span>
    </div>

    <div
      v-if="applications.length === 0"
      class="mt-6 rounded-2xl border border-dashed border-slate-300 bg-slate-50 px-5 py-10 text-center"
      role="status"
    >
      <span class="mx-auto grid size-12 place-items-center rounded-xl bg-white text-xl shadow-sm"
        >✦</span
      >
      <h3 class="mt-4 font-black text-slate-900">{{ $t('Vaša prva priložnost še čaka') }}</h3>
      <p class="mx-auto mt-2 max-w-md text-sm leading-6 text-slate-500">
        {{ $t('Raziščite objavljene oglase in pošljite življenjepis neposredno iz oglasa.') }}
      </p>
      <RouterLink class="btn-primary mt-5" to="/career-jobs">{{
        $t('Prebrskaj oglase')
      }}</RouterLink>
    </div>

    <div v-else class="mt-6 space-y-3">
      <article
        v-for="application in applications"
        :key="application.id"
        class="overflow-hidden rounded-2xl border border-slate-200"
      >
        <button
          class="focus-ring flex w-full flex-col gap-4 p-5 text-left transition hover:bg-slate-50 sm:flex-row sm:items-center sm:justify-between"
          type="button"
          :aria-expanded="selectedId === application.id"
          @click="selectApplication(application)"
        >
          <div class="min-w-0">
            <p class="text-xs font-bold text-slate-500">
              {{ application.job.company?.name ?? $t('Delodajalec') }}
            </p>
            <h3 class="mt-1 truncate text-base font-black text-slate-900">
              {{ application.job.title }}
            </h3>
            <p class="mt-1 text-xs text-slate-500">
              {{ $t('Oddano') }} {{ formatApplicationDate(application.submitted_at) }}
            </p>
          </div>
          <div class="flex shrink-0 items-center gap-3">
            <span
              class="rounded-full px-3 py-1.5 text-xs font-extrabold"
              :class="applicationStatusClasses[application.status]"
            >
              {{ $t(applicationStatusLabels[application.status]) }}
            </span>
            <span class="text-slate-400" aria-hidden="true">{{
              selectedId === application.id ? '−' : '+'
            }}</span>
          </div>
        </button>

        <div
          v-if="selectedId === application.id"
          class="border-t border-slate-100 bg-slate-50/80 p-5"
        >
          <p v-if="isLoadingDetail" class="text-sm font-semibold text-slate-500" role="status">
            {{ $t('Nalagamo podrobnosti ...') }}
          </p>
          <div v-else-if="detailError" class="text-sm text-rose-700" role="alert">
            {{ detailError }}
          </div>
          <div v-else-if="selectedApplication" class="grid gap-6 md:grid-cols-2">
            <div>
              <h4 class="text-sm font-black text-slate-900">{{ $t('Vaše sporočilo') }}</h4>
              <p class="mt-2 whitespace-pre-line text-sm leading-6 text-slate-600">
                {{
                  selectedApplication.cover_message ||
                  $t('Prijava je bila oddana brez spremnega sporočila.')
                }}
              </p>
              <p
                v-if="selectedApplication.resume"
                class="mt-4 text-xs font-semibold text-slate-500"
              >
                {{ $t('Poslan dokument:') }} {{ selectedApplication.resume.display_name }}
              </p>
              <RouterLink
                class="btn-ghost mt-4 !px-0"
                :to="{ name: 'job-detail', params: { slug: selectedApplication.job.slug } }"
              >
                {{ $t('Odpri oglas ↗') }}
              </RouterLink>
            </div>

            <div>
              <h4 class="text-sm font-black text-slate-900">{{ $t('Potek prijave') }}</h4>
              <ol v-if="selectedApplication.history?.length" class="mt-3 space-y-3">
                <li
                  v-for="(event, index) in selectedApplication.history"
                  :key="event.id ?? `${event.created_at}-${index}`"
                  class="flex gap-3 text-sm"
                >
                  <span class="mt-1 size-2 shrink-0 rounded-full bg-brand-500" />
                  <div>
                    <p class="font-bold text-slate-700">
                      {{
                        applicationEventStatus(event)
                          ? $t(applicationStatusLabels[applicationEventStatus(event)!])
                          : $t('Posodobitev prijave')
                      }}
                    </p>
                    <p class="mt-0.5 text-xs text-slate-500">
                      {{ formatApplicationDate(event.created_at) }}
                    </p>
                  </div>
                </li>
              </ol>
              <p v-else class="mt-2 text-sm text-slate-500">
                {{ $t('Prijava je bila uspešno oddana.') }}
              </p>
            </div>

            <ApplicationMessageThread
              class="md:col-span-2"
              :application-id="selectedApplication.id"
              :status="selectedApplication.status"
              :read-only="readOnly"
            />

            <div class="md:col-span-2">
              <button
                v-if="!readOnly && activeApplicationStatuses.includes(selectedApplication.status)"
                class="btn-secondary !border-rose-200 !text-rose-700 hover:!border-rose-300"
                type="button"
                :disabled="withdrawingId === selectedApplication.id"
                @click="$emit('withdraw', selectedApplication)"
              >
                {{
                  $t(withdrawingId === selectedApplication.id ? 'Umikamo ...' : 'Umakni prijavo')
                }}
              </button>
            </div>
          </div>
        </div>
      </article>

      <nav
        v-if="pagination && pagination.last_page > 1"
        class="flex items-center justify-between gap-3 pt-3"
        :aria-label="$t('Strani prijav')"
      >
        <button
          class="btn-secondary !min-h-10"
          type="button"
          :disabled="loadingPage || pagination.current_page <= 1"
          @click="$emit('page', pagination.current_page - 1)"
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
          :disabled="loadingPage || pagination.current_page >= pagination.last_page"
          @click="$emit('page', pagination.current_page + 1)"
        >
          {{ $t('Naslednja →') }}
        </button>
      </nav>
    </div>
  </section>
</template>
