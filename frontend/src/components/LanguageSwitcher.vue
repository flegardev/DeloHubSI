<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { setLocale, type AppLocale } from '@/i18n'

const { locale, t } = useI18n({ useScope: 'global' })
const activeLocale = computed(() => locale.value as AppLocale)

const options: Array<{ locale: AppLocale; shortLabel: string; key: string }> = [
  { locale: 'sl', shortLabel: 'SL', key: 'Slovenščina' },
  { locale: 'en', shortLabel: 'EN', key: 'Angleščina' },
]
</script>

<template>
  <div
    class="inline-flex rounded-lg border border-slate-200 bg-slate-50 p-0.5"
    role="group"
    :aria-label="t('Jezik vmesnika')"
  >
    <button
      v-for="option in options"
      :key="option.locale"
      class="focus-ring min-h-8 rounded-md px-2 text-[0.7rem] font-black transition"
      :class="
        activeLocale === option.locale
          ? 'bg-white text-brand-700 shadow-sm'
          : 'text-slate-500 hover:text-brand-700'
      "
      type="button"
      :lang="option.locale"
      :aria-label="t(option.key)"
      :aria-pressed="activeLocale === option.locale"
      @click="setLocale(option.locale)"
    >
      {{ option.shortLabel }}
    </button>
  </div>
</template>
