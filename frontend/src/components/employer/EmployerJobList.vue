<script setup lang="ts">
import type { EmployerJob, EmployerJobModerationStatus } from '@/types/employer'
import type { PaginationMeta } from '@/types/api'
import { formatDateValue, formatNumberValue, translate } from '@/i18n'

const props = withDefaults(
  defineProps<{
    jobs: EmployerJob[]
    busyJobId: number | null
    verifiedCompanyIds: number[]
    selectedJobId?: number | null
    selectedView?: 'applications' | 'analytics' | null
    pagination?: PaginationMeta | null
    loadingPage?: boolean
  }>(),
  {
    selectedJobId: null,
    selectedView: null,
    pagination: null,
    loadingPage: false,
  },
)
defineEmits<{
  page: [page: number]
  action: [id: number, action: 'publish' | 'pause' | 'close']
  edit: [job: EmployerJob]
  remove: [job: EmployerJob]
  applications: [job: EmployerJob]
  duplicate: [job: EmployerJob]
  analytics: [job: EmployerJob]
}>()

const statusLabels: Record<EmployerJob['status'], string> = {
  draft: 'Osnutek',
  published: 'Objavljeno',
  paused: 'Začasno ustavljeno',
  closed: 'Zaključeno',
}

const statusClasses: Record<EmployerJob['status'], string> = {
  draft: 'bg-slate-100 text-slate-700',
  published: 'bg-emerald-50 text-emerald-700',
  paused: 'bg-amber-50 text-amber-800',
  closed: 'bg-rose-50 text-rose-700',
}

const moderationLabels: Record<EmployerJobModerationStatus, string> = {
  pending: 'Čaka na pregled',
  approved: 'Moderirano',
  rejected: 'Moderacija zavrnjena',
}

const moderationClasses: Record<EmployerJobModerationStatus, string> = {
  pending: 'bg-amber-50 text-amber-800',
  approved: 'bg-emerald-50 text-emerald-700',
  rejected: 'bg-rose-50 text-rose-700',
}

const workplaceLabels: Record<EmployerJob['workplace'], string> = {
  on_site: 'Na lokaciji',
  hybrid: 'Hibridno',
  remote: 'Na daljavo',
}

function displayTaxonomy(value: EmployerJob['category'] | EmployerJob['location']): string {
  if (!value) return translate('Ni določeno')
  return typeof value === 'string' ? value : value.name
}

function formatDate(value: string | null | undefined): string {
  return value ? formatDateValue(value, 'short') : translate('brez roka')
}

function canPublish(job: EmployerJob): boolean {
  return props.verifiedCompanyIds.includes(job.company_id)
}

function applicationCount(job: EmployerJob): number {
  return job.applications_count ?? job.applicant_count ?? 0
}

function moderationStatus(job: EmployerJob): EmployerJobModerationStatus {
  return job.moderation_status ?? 'pending'
}

function canEdit(job: EmployerJob): boolean {
  if (job.status === 'closed' || job.expired_at) return false
  return job.status === 'draft' || job.status === 'paused' || moderationStatus(job) === 'rejected'
}

function canRequestReview(job: EmployerJob): boolean {
  if (job.status === 'closed' || job.expired_at) return false
  return job.status === 'draft' || job.status === 'paused' || moderationStatus(job) === 'rejected'
}

function isPublic(job: EmployerJob): boolean {
  return job.is_public
}

function publishLabel(job: EmployerJob): string {
  if (moderationStatus(job) === 'rejected') return 'Ponovno v pregled'
  if (job.status === 'paused') return 'Ponovno pošlji v pregled'
  return 'Objavi in pošlji v pregled'
}
</script>

<template>
  <section
    class="rounded-[1.75rem] border border-slate-200 bg-white p-6 shadow-card sm:p-8"
    :aria-busy="loadingPage"
  >
    <div class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <span class="eyebrow">{{ $t('Vaši oglasi') }}</span>
        <h2 class="mt-2 text-2xl font-black tracking-[-0.035em] text-slate-900">
          {{
            jobs.length
              ? $t('{count} oglasov', {
                  count: formatNumberValue(pagination?.total ?? jobs.length),
                })
              : $t('Še brez oglasov')
          }}
        </h2>
      </div>
      <p class="text-xs font-semibold text-slate-400">{{ $t('Osnutki niso javno vidni.') }}</p>
    </div>

    <div
      v-if="jobs.length === 0"
      class="mt-6 rounded-2xl border border-dashed border-slate-300 bg-slate-50 px-5 py-10 text-center"
      role="status"
    >
      <span class="mx-auto grid size-11 place-items-center rounded-xl bg-white text-xl shadow-sm"
        >✦</span
      >
      <h3 class="mt-4 font-black text-slate-900">{{ $t('Pripravite prvi oglas') }}</h3>
      <p class="mx-auto mt-2 max-w-md text-sm leading-6 text-slate-500">
        {{ $t('Izpolnite obrazec spodaj. Oglas se najprej shrani kot varen osnutek.') }}
      </p>
    </div>

    <div v-else class="mt-6 space-y-3 transition-opacity" :class="loadingPage ? 'opacity-60' : ''">
      <article
        v-for="job in jobs"
        :key="job.id"
        class="rounded-2xl border p-5 transition sm:p-6"
        :class="
          selectedJobId === job.id
            ? 'border-brand-300 bg-brand-50/30'
            : 'border-slate-200 hover:border-brand-200'
        "
      >
        <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
          <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2">
              <span
                v-if="job.expired_at"
                class="rounded-full bg-rose-50 px-2.5 py-1 text-xs font-extrabold text-rose-700"
              >
                {{ $t('Potekel') }}
              </span>
              <span
                class="rounded-full px-2.5 py-1 text-xs font-extrabold"
                :class="statusClasses[job.status]"
              >
                {{ $t(statusLabels[job.status]) }}
              </span>
              <span class="text-xs font-bold text-brand-700">
                {{ $t(job.type === 'student' ? 'Študentsko delo' : 'Karierna zaposlitev') }}
              </span>
              <span
                class="rounded-full px-2.5 py-1 text-xs font-extrabold"
                :class="moderationClasses[moderationStatus(job)]"
              >
                {{ $t(moderationLabels[moderationStatus(job)]) }}
              </span>
            </div>
            <h3 class="mt-2 text-lg font-black leading-snug text-slate-900">{{ job.title }}</h3>
            <p class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-sm text-slate-500">
              <span>{{ displayTaxonomy(job.location) }}</span>
              <span>{{ $t(workplaceLabels[job.workplace]) }}</span>
              <span>{{ $t('Rok: {date}', { date: formatDate(job.expires_at) }) }}</span>
            </p>
            <p
              v-if="job.status === 'published' && moderationStatus(job) === 'pending'"
              class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-xs font-semibold leading-5 text-amber-800"
            >
              {{ $t('Oglas je v moderacijski vrsti in še ni javno viden.') }}
            </p>
            <p
              v-if="moderationStatus(job) === 'rejected'"
              class="mt-3 rounded-lg bg-rose-50 px-3 py-2 text-xs leading-5 text-rose-800"
            >
              <strong class="font-extrabold">{{ $t('Potrebna je sprememba.') }}</strong>
              <span class="mt-1 block">{{
                job.moderation_note || $t('Preglejte oglas in ga ponovno pošljite v moderiranje.')
              }}</span>
            </p>
          </div>

          <div class="flex shrink-0 flex-wrap gap-2 sm:max-w-80 sm:justify-end">
            <button
              class="btn-secondary !min-h-10"
              type="button"
              :aria-pressed="selectedJobId === job.id && selectedView === 'applications'"
              @click="$emit('applications', job)"
            >
              {{ $t('Prijave') }}
              <span class="rounded-full bg-brand-50 px-2 py-0.5 text-xs text-brand-700">
                {{ formatNumberValue(applicationCount(job)) }}
              </span>
            </button>
            <button
              class="btn-secondary !min-h-10"
              type="button"
              :aria-pressed="selectedJobId === job.id && selectedView === 'analytics'"
              @click="$emit('analytics', job)"
            >
              {{ $t('Analitika') }}
            </button>
            <button
              class="btn-ghost !min-h-10"
              type="button"
              :disabled="busyJobId === job.id"
              @click="$emit('duplicate', job)"
            >
              {{ $t(busyJobId === job.id ? 'Podvajamo ...' : 'Podvoji') }}
            </button>
            <RouterLink
              v-if="isPublic(job) && job.slug"
              class="btn-ghost !min-h-10"
              :to="{ name: 'job-detail', params: { slug: job.slug } }"
            >
              {{ $t('Javni oglas ↗') }}
            </RouterLink>
            <button
              v-if="canEdit(job)"
              class="btn-ghost !min-h-10"
              type="button"
              :disabled="busyJobId === job.id"
              @click="$emit('edit', job)"
            >
              {{ $t('Uredi') }}
            </button>
            <button
              v-if="canRequestReview(job)"
              class="btn-primary !min-h-10 !px-3"
              type="button"
              :disabled="busyJobId === job.id || !canPublish(job)"
              :title="canPublish(job) ? undefined : $t('Podjetje mora biti pred objavo potrjeno.')"
              @click="$emit('action', job.id, 'publish')"
            >
              {{
                $t(
                  busyJobId === job.id
                    ? 'Počakajte ...'
                    : canPublish(job)
                      ? publishLabel(job)
                      : 'Čaka na potrditev',
                )
              }}
            </button>
            <button
              v-if="job.status === 'published'"
              class="btn-secondary !min-h-10 !px-3"
              type="button"
              :disabled="busyJobId === job.id"
              @click="$emit('action', job.id, 'pause')"
            >
              {{ $t('Začasno ustavi') }}
            </button>
            <button
              v-if="job.status === 'published' || job.status === 'paused'"
              class="btn-secondary !min-h-10 !px-3"
              type="button"
              :disabled="busyJobId === job.id"
              @click="$emit('action', job.id, 'close')"
            >
              {{ $t('Zaključi') }}
            </button>
            <button
              v-if="job.status === 'draft'"
              class="btn-ghost !min-h-10 !text-rose-700 hover:!bg-rose-50"
              type="button"
              :disabled="busyJobId === job.id"
              @click="$emit('remove', job)"
            >
              {{ $t('Izbriši') }}
            </button>
          </div>
        </div>
      </article>
    </div>

    <nav
      v-if="pagination && pagination.last_page > 1"
      class="mt-6 flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-5"
      :aria-label="$t('Strani oglasov')"
    >
      <button
        class="btn-secondary !min-h-10"
        type="button"
        :disabled="loadingPage || pagination.current_page <= 1"
        :aria-label="$t('Prejšnja stran oglasov')"
        @click="$emit('page', pagination.current_page - 1)"
      >
        {{ $t('← Prejšnja') }}
      </button>
      <span class="text-sm font-bold text-slate-600" aria-live="polite">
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
        :aria-label="$t('Naslednja stran oglasov')"
        @click="$emit('page', pagination.current_page + 1)"
      >
        {{ $t('Naslednja →') }}
      </button>
      <span v-if="loadingPage" class="sr-only" role="status">
        {{ $t('Nalaganje strani oglasov ...') }}
      </span>
    </nav>
  </section>
</template>
