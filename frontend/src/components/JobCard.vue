<script setup lang="ts">
import { computed } from 'vue'
import SaveJobButton from '@/components/jobs/SaveJobButton.vue'
import type { JobSummary } from '@/types/jobs'
import { formatDateValue } from '@/i18n'

const props = withDefaults(
  defineProps<{
    job: JobSummary
    saved?: boolean
    savedStatusLoading?: boolean
  }>(),
  {
    saved: false,
    savedStatusLoading: false,
  },
)

defineEmits<{
  'update:saved': [saved: boolean]
  'save-error': [message: string]
}>()

const initials = computed(() =>
  props.job.company.name
    .split(/\s+/)
    .slice(0, 2)
    .map((part) => part[0])
    .join('')
    .toUpperCase(),
)

const workplaceLabels: Record<JobSummary['workplace'], string> = {
  remote: 'Na daljavo',
  hybrid: 'Hibridno',
  on_site: 'Na lokaciji',
}

const formatDate = (date: string) => formatDateValue(date, 'compact')
</script>

<template>
  <article
    class="group relative rounded-2xl border border-slate-200 bg-white shadow-card transition hover:-translate-y-0.5 hover:border-brand-200 hover:shadow-soft"
  >
    <RouterLink
      class="block rounded-2xl p-5 pr-20 focus-visible:outline-3 focus-visible:outline-offset-2 focus-visible:outline-brand-300 sm:p-6 sm:pr-24"
      :to="{ name: 'job-detail', params: { slug: job.slug } }"
      :aria-label="$t('{job} pri {company}', { job: job.title, company: job.company.name })"
    >
      <div class="flex items-start gap-4">
        <div
          class="grid size-12 shrink-0 place-items-center overflow-hidden rounded-xl border border-slate-100 bg-brand-50 text-sm font-extrabold text-brand-700"
        >
          <img
            v-if="job.company.logo_url"
            :src="job.company.logo_url"
            alt=""
            class="size-full object-cover"
          />
          <span v-else>{{ initials }}</span>
        </div>
        <div class="min-w-0 flex-1">
          <div class="flex flex-wrap items-center gap-2">
            <p class="truncate text-sm font-semibold text-slate-500">{{ job.company.name }}</p>
            <span
              v-if="job.company.verified"
              class="inline-flex items-center gap-1 text-xs font-bold text-emerald-700"
            >
              <svg class="size-3.5" viewBox="0 0 16 16" fill="none" aria-hidden="true">
                <path
                  d="m4 8 2.5 2.5L12 5"
                  stroke="currentColor"
                  stroke-width="2"
                  stroke-linecap="round"
                  stroke-linejoin="round"
                />
              </svg>
              {{ $t('Preverjeno') }}
            </span>
          </div>
          <h2
            class="mt-1 text-lg font-extrabold leading-snug tracking-[-0.02em] text-slate-900 group-hover:text-brand-700"
          >
            {{ job.title }}
          </h2>
        </div>
        <span
          v-if="job.featured"
          class="hidden shrink-0 rounded-full bg-amber-50 px-3 py-1.5 text-xs font-extrabold text-amber-700 sm:inline-flex"
        >
          {{ $t('Izpostavljeno') }}
        </span>
      </div>

      <div class="mt-5 flex flex-wrap gap-x-4 gap-y-2 text-sm text-slate-600">
        <span class="inline-flex items-center gap-1.5">
          <svg class="size-4 text-slate-400" viewBox="0 0 20 20" fill="none" aria-hidden="true">
            <path
              d="M10 18s6-5.1 6-11a6 6 0 1 0-12 0c0 5.9 6 11 6 11Z"
              stroke="currentColor"
              stroke-width="1.5"
            />
            <circle cx="10" cy="7" r="2" stroke="currentColor" stroke-width="1.5" />
          </svg>
          {{ job.location }}
        </span>
        <span class="inline-flex items-center gap-1.5">
          <svg class="size-4 text-slate-400" viewBox="0 0 20 20" fill="none" aria-hidden="true">
            <path
              d="M3 8h14v8H3V8Zm3 0V5h8v3"
              stroke="currentColor"
              stroke-width="1.5"
              stroke-linejoin="round"
            />
          </svg>
          {{ $t(workplaceLabels[job.workplace]) }}
        </span>
        <span
          v-if="job.compensation"
          class="inline-flex items-center gap-1.5 font-bold text-slate-800"
        >
          {{ job.compensation }}
        </span>
      </div>

      <div class="mt-5 flex items-center justify-between gap-3 border-t border-slate-100 pt-4">
        <div class="flex min-w-0 flex-wrap gap-1.5">
          <span
            v-for="skill in job.skills.slice(0, 3)"
            :key="skill"
            class="rounded-md bg-slate-100 px-2 py-1 text-xs font-semibold text-slate-600"
          >
            {{ skill }}
          </span>
        </div>
        <span class="shrink-0 text-xs font-medium text-slate-400"
          >{{ $t('Objavljeno') }} {{ formatDate(job.published_at) }}</span
        >
      </div>
    </RouterLink>

    <div class="absolute right-5 top-5 z-10 sm:right-6 sm:top-6">
      <SaveJobButton
        :job-id="job.id"
        :job-slug="job.slug"
        :job-title="job.title"
        :saved="saved"
        :status-loading="savedStatusLoading"
        @update:saved="$emit('update:saved', $event)"
        @error="$emit('save-error', $event)"
      />
    </div>
  </article>
</template>
