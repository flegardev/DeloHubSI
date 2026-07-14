<script setup lang="ts">
withDefaults(defineProps<{ compact?: boolean; inverse?: boolean }>(), {
  compact: false,
  inverse: false,
})
</script>

<template>
  <RouterLink
    class="focus-ring inline-flex items-center gap-2.5 rounded-lg"
    to="/"
    :aria-label="$t('DeloHub SI, domov')"
  >
    <span
      class="relative grid size-9 shrink-0 place-items-center rounded-xl bg-brand-600 shadow-sm"
    >
      <svg class="size-5 text-white" viewBox="0 0 24 24" fill="none" aria-hidden="true">
        <path
          d="M6 5.5h5.4a6.5 6.5 0 1 1 0 13H6v-13Z"
          stroke="currentColor"
          stroke-width="2.4"
          stroke-linejoin="round"
        />
        <path d="M10 9v6" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" />
      </svg>
      <span
        class="absolute -right-0.5 -top-0.5 size-2.5 rounded-full bg-coral-500 ring-2 ring-white"
      />
    </span>
    <span
      v-if="!compact"
      class="text-[1.06rem] font-extrabold tracking-[-0.03em]"
      :class="inverse ? 'text-white' : 'text-slate-900'"
    >
      {{ $t('DeloHub') }}
      <span :class="inverse ? 'text-brand-200' : 'text-brand-600'">{{ $t('SI') }}</span>
    </span>
  </RouterLink>
</template>
