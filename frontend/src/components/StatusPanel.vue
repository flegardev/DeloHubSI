<script setup lang="ts">
withDefaults(
  defineProps<{
    status: 'loading' | 'empty' | 'error'
    title?: string
    message?: string
    loadingLabel?: string
  }>(),
  {
    title: '',
    message: '',
    loadingLabel: '',
  },
)

defineEmits<{ retry: [] }>()
</script>

<template>
  <div
    v-if="status === 'loading'"
    class="surface-panel overflow-hidden p-5 sm:p-6"
    role="status"
    aria-live="polite"
    aria-atomic="true"
    aria-busy="true"
  >
    <span class="sr-only">{{ loadingLabel || $t('Pripravljamo ...') }}</span>
    <div class="animate-pulse" aria-hidden="true">
      <div class="flex items-center gap-4">
        <div class="size-11 shrink-0 rounded-xl bg-slate-200" />
        <div class="min-w-0 flex-1 space-y-2.5">
          <div class="h-3 w-28 max-w-1/3 rounded-full bg-slate-200" />
          <div class="h-5 w-72 max-w-4/5 rounded-full bg-slate-200" />
        </div>
      </div>
      <div class="mt-6 grid gap-3 sm:grid-cols-3">
        <div v-for="index in 3" :key="index" class="rounded-xl bg-slate-100 p-4">
          <div class="h-3 w-2/3 rounded-full bg-slate-200" />
          <div class="mt-3 h-7 w-1/3 rounded-lg bg-slate-200" />
        </div>
      </div>
      <div class="mt-5 space-y-3 border-t border-slate-100 pt-5">
        <div class="h-3 w-full rounded-full bg-slate-100" />
        <div class="h-3 w-5/6 rounded-full bg-slate-100" />
      </div>
    </div>
  </div>

  <section
    v-else
    class="surface-panel px-5 py-12 text-center"
    :role="status === 'error' ? 'alert' : 'status'"
  >
    <div
      class="mx-auto grid size-12 place-items-center rounded-2xl"
      :class="status === 'error' ? 'bg-rose-50 text-rose-700' : 'bg-brand-50 text-brand-700'"
    >
      <svg
        v-if="status === 'error'"
        class="size-6"
        viewBox="0 0 24 24"
        fill="none"
        aria-hidden="true"
      >
        <path
          d="M12 8v4m0 4h.01M10.3 4.5 3.1 17a2 2 0 0 0 1.74 3h14.32a2 2 0 0 0 1.74-3L13.7 4.5a2 2 0 0 0-3.4 0Z"
          stroke="currentColor"
          stroke-width="1.8"
          stroke-linecap="round"
        />
      </svg>
      <svg v-else class="size-6" viewBox="0 0 24 24" fill="none" aria-hidden="true">
        <path
          d="M9.5 4h5M9 18h6m-8.5 3h11a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2h-11a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2Z"
          stroke="currentColor"
          stroke-width="1.8"
          stroke-linecap="round"
        />
        <path d="M8 9h8M8 13h5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
      </svg>
    </div>
    <h2 class="mt-4 text-lg font-extrabold text-slate-900">
      {{ title || $t(status === 'error' ? 'Nekaj se je zataknilo' : 'Za ta izbor še ni zadetkov') }}
    </h2>
    <p class="mx-auto mt-2 max-w-md text-sm leading-6 text-slate-600">
      {{
        message ||
        $t(
          status === 'error'
            ? 'Podatkov trenutno ni mogoče naložiti.'
            : 'Poskusite z manj filtri ali drugim iskalnim izrazom.',
        )
      }}
    </p>
    <button
      v-if="status === 'error'"
      class="btn-secondary mt-5"
      type="button"
      @click="$emit('retry')"
    >
      {{ $t('Poskusi znova') }}
    </button>
  </section>
</template>
