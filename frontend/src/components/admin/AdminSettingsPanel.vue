<script setup lang="ts">
import { onMounted, ref } from 'vue'
import StatusPanel from '@/components/StatusPanel.vue'
import { ApiError } from '@/api/client'
import { adminOperationsApi } from '@/api/operations'
import type { FieldErrors } from '@/types/api'
import type { PlatformSetting, PlatformSettingValue } from '@/types/operations'
import { formatDateValue, translate } from '@/i18n'

const settings = ref<PlatformSetting[]>([])
const drafts = ref<Record<string, string>>({})
const isLoading = ref(true)
const loadError = ref('')
const operationError = ref('')
const successMessage = ref('')
const fieldErrors = ref<FieldErrors>({})
const busyKey = ref<string | null>(null)

const settingLabels: Record<string, string> = {
  support_email: 'E-pošta za podporo',
  maintenance_banner: 'Obvestilo o vzdrževanju',
  job_default_expiry_days: 'Privzeta veljavnost oglasa',
  max_active_job_alerts: 'Največ aktivnih opozoril',
  application_retention_days: 'Hramba prijav',
}

const settingDescriptions: Record<string, string> = {
  support_email: 'Javni naslov za vprašanja uporabnikov in varnostne prijave.',
  maintenance_banner: 'Javno obvestilo uporabnikom; prazna vrednost ga izklopi.',
  job_default_expiry_days: 'Število dni do samodejnega roka novega oglasa.',
  max_active_job_alerts: 'Največ aktivnih opozoril na posamezen kandidatni račun.',
  application_retention_days: 'Obdobje hrambe prijav pred postopkom brisanja ali anonimizacije.',
}

const numericConstraints: Record<string, { min: number; max: number }> = {
  job_default_expiry_days: { min: 7, max: 180 },
  max_active_job_alerts: { min: 1, max: 50 },
  application_retention_days: { min: 90, max: 3650 },
}

function hydrateDrafts() {
  drafts.value = Object.fromEntries(
    settings.value.map((setting) => [
      setting.key,
      setting.value === null ? '' : String(setting.value),
    ]),
  )
}

async function loadSettings() {
  isLoading.value = true
  loadError.value = ''
  try {
    settings.value = await adminOperationsApi.getSettings()
    hydrateDrafts()
  } catch (error) {
    loadError.value =
      error instanceof ApiError
        ? error.message
        : translate('Nastavitev platforme trenutno ni mogoče naložiti.')
  } finally {
    isLoading.value = false
  }
}

function settingValue(setting: PlatformSetting): PlatformSettingValue {
  const draft = drafts.value[setting.key] ?? ''
  if (setting.key === 'maintenance_banner') return draft.trim() || null
  if (numericConstraints[setting.key]) return Number(draft)
  return draft.trim()
}

async function saveSetting(setting: PlatformSetting) {
  busyKey.value = setting.key
  operationError.value = ''
  successMessage.value = ''
  fieldErrors.value = {}
  try {
    const updated = await adminOperationsApi.updateSetting(setting.key, settingValue(setting))
    settings.value = settings.value.map((item) => (item.key === updated.key ? updated : item))
    drafts.value[updated.key] = updated.value === null ? '' : String(updated.value)
    successMessage.value = translate('Nastavitev »{setting}« je shranjena.', {
      setting: translate(settingLabels[updated.key] ?? updated.key),
    })
  } catch (error) {
    operationError.value =
      error instanceof ApiError
        ? error.message
        : translate('Nastavitve trenutno ni mogoče shraniti.')
    if (error instanceof ApiError) fieldErrors.value = error.errors
  } finally {
    busyKey.value = null
  }
}

onMounted(loadSettings)
</script>

<template>
  <section class="rounded-[1.75rem] border border-slate-200 bg-white p-5 shadow-card sm:p-7">
    <div>
      <span class="eyebrow">{{ $t('Nastavitve platforme') }}</span>
      <h2 class="mt-2 text-2xl font-black tracking-[-0.035em] text-slate-900">
        {{ $t('Preverjene operativne vrednosti') }}
      </h2>
      <p class="mt-2 text-sm text-slate-500">
        {{ $t('Vsaka sprememba je validirana na strežniku in zapisana v revizijsko sled.') }}
      </p>
    </div>

    <div
      v-if="successMessage"
      class="mt-5 rounded-xl bg-emerald-50 p-3 text-sm text-emerald-800"
      role="status"
    >
      {{ successMessage }}
    </div>
    <div
      v-if="operationError"
      class="mt-5 rounded-xl bg-rose-50 p-3 text-sm text-rose-800"
      role="alert"
    >
      {{ operationError }}
    </div>

    <StatusPanel v-if="isLoading" class="mt-5" status="loading" />
    <StatusPanel
      v-else-if="loadError"
      class="mt-5"
      status="error"
      :title="$t('Nastavitev ni mogoče naložiti')"
      :message="loadError"
      @retry="loadSettings"
    />
    <div
      v-else-if="settings.length === 0"
      class="mt-5 rounded-2xl border border-dashed border-slate-300 p-8 text-center"
      role="status"
    >
      <h3 class="font-black text-slate-900">{{ $t('Ni nastavitev za urejanje') }}</h3>
    </div>
    <div v-else class="mt-5 space-y-3">
      <form
        v-for="setting in settings"
        :key="setting.key"
        class="rounded-2xl border border-slate-200 p-4 sm:p-5"
        @submit.prevent="saveSetting(setting)"
      >
        <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
          <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-2">
              <h3 class="font-black text-slate-900">
                {{ $t(settingLabels[setting.key] ?? setting.key) }}
              </h3>
              <span
                v-if="setting.is_public"
                class="rounded-full bg-brand-50 px-2 py-1 text-xs font-bold text-brand-700"
                >{{ $t('Javno') }}</span
              >
              <span
                v-else
                class="rounded-full bg-slate-100 px-2 py-1 text-xs font-bold text-slate-600"
                >{{ $t('Samo skrbniki') }}</span
              >
            </div>
            <p class="mt-1 text-xs leading-5 text-slate-500">
              {{ $t(settingDescriptions[setting.key] ?? setting.key) }}
            </p>
            <p v-if="setting.updated_at" class="mt-1 text-[0.68rem] text-slate-400">
              {{
                $t('Nazadnje posodobljeno {date}', {
                  date: formatDateValue(setting.updated_at, 'dateTime'),
                })
              }}
            </p>
          </div>
          <div class="w-full lg:w-[28rem]">
            <label>
              <span class="sr-only">{{ $t(settingLabels[setting.key] ?? setting.key) }}</span>
              <textarea
                v-if="setting.key === 'maintenance_banner'"
                v-model="drafts[setting.key]"
                class="form-input min-h-24 resize-y"
                maxlength="300"
                :placeholder="$t('Brez aktivnega obvestila')"
              />
              <input
                v-else-if="numericConstraints[setting.key]"
                v-model="drafts[setting.key]"
                class="form-input"
                type="number"
                required
                :min="numericConstraints[setting.key]?.min"
                :max="numericConstraints[setting.key]?.max"
              />
              <input
                v-else
                v-model="drafts[setting.key]"
                class="form-input"
                :type="setting.key === 'support_email' ? 'email' : 'text'"
                required
                maxlength="255"
              />
            </label>
            <p
              v-if="fieldErrors.value?.[0] && busyKey === setting.key"
              class="mt-1 text-xs text-rose-700"
            >
              {{ fieldErrors.value[0] }}
            </p>
            <button class="btn-primary mt-2 w-full" type="submit" :disabled="busyKey !== null">
              {{ $t(busyKey === setting.key ? 'Shranjujemo ...' : 'Shrani nastavitev') }}
            </button>
          </div>
        </div>
      </form>
    </div>
  </section>
</template>
