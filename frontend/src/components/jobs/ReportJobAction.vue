<script setup lang="ts">
import { computed, ref } from 'vue'
import { storeToRefs } from 'pinia'
import { ApiError } from '@/api/client'
import { reportsApi } from '@/api/operations'
import { useAuthStore } from '@/stores/auth'
import type { FieldErrors } from '@/types/api'
import type { ReportCategory } from '@/types/operations'
import { translate } from '@/i18n'

const props = defineProps<{ jobId: number; jobTitle: string }>()

const auth = useAuthStore()
const { isAuthenticated, user } = storeToRefs(auth)
const isOpen = ref(false)
const category = ref<ReportCategory>('spam')
const details = ref('')
const isSubmitting = ref(false)
const errorMessage = ref('')
const fieldErrors = ref<FieldErrors>({})
const successMessage = ref('')

const canReport = computed(() => isAuthenticated.value && Boolean(user.value?.email_verified))

const categories: Array<{ value: ReportCategory; label: string }> = [
  { value: 'spam', label: 'Neželena ali zavajajoča vsebina' },
  { value: 'fraud', label: 'Sum prevare' },
  { value: 'discrimination', label: 'Diskriminatorna vsebina' },
  { value: 'privacy', label: 'Kršitev zasebnosti' },
  { value: 'other', label: 'Drugo' },
]

async function submitReport() {
  if (!canReport.value || details.value.trim().length < 20) return
  isSubmitting.value = true
  errorMessage.value = ''
  fieldErrors.value = {}
  successMessage.value = ''
  try {
    const report = await reportsApi.create({
      target_type: 'job',
      target_id: props.jobId,
      category: category.value,
      details: details.value.trim(),
    })
    successMessage.value = translate('Prijava je varno zabeležena pod sklicem {reference}.', {
      reference: report.reference,
    })
    details.value = ''
    isOpen.value = false
  } catch (error) {
    errorMessage.value =
      error instanceof ApiError
        ? error.message
        : translate('Prijave oglasa trenutno ni mogoče poslati.')
    if (error instanceof ApiError) fieldErrors.value = error.errors
  } finally {
    isSubmitting.value = false
  }
}
</script>

<template>
  <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card">
    <h2 class="font-black text-slate-900">{{ $t('Varnost oglasa') }}</h2>
    <p class="mt-2 text-xs leading-5 text-slate-500">
      {{ $t('Če je oglas sumljiv, ga pošljite v varen skrbniški pregled.') }}
    </p>

    <div
      v-if="successMessage"
      class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800"
      role="status"
    >
      {{ successMessage }}
    </div>

    <RouterLink
      v-if="!isAuthenticated"
      class="btn-ghost mt-3 !px-0 text-sm"
      :to="{ path: '/login', query: { redirect: $route.fullPath } }"
    >
      {{ $t('Prijavite se za prijavo oglasa') }}
    </RouterLink>
    <p v-else-if="!user?.email_verified" class="mt-3 text-xs font-semibold text-amber-700">
      {{ $t('Za prijavo oglasa najprej potrdite e-poštni naslov.') }}
    </p>
    <button
      v-else-if="!isOpen"
      class="btn-ghost mt-3 !px-0 text-sm !text-rose-700"
      type="button"
      @click="isOpen = true"
    >
      {{ $t('Prijavi sumljiv oglas') }}
    </button>

    <form v-else class="mt-4 space-y-4" @submit.prevent="submitReport">
      <p class="text-xs font-bold text-slate-600">
        {{ $t('Prijavljate oglas »{job}«.', { job: jobTitle }) }}
      </p>
      <label class="block">
        <span class="form-label">{{ $t('Razlog prijave') }}</span>
        <select
          v-model="category"
          class="form-input"
          required
          :aria-invalid="Boolean(fieldErrors.category?.[0])"
        >
          <option v-for="option in categories" :key="option.value" :value="option.value">
            {{ $t(option.label) }}
          </option>
        </select>
        <span v-if="fieldErrors.category?.[0]" class="mt-1 text-xs text-rose-700">
          {{ fieldErrors.category[0] }}
        </span>
      </label>
      <label class="block">
        <span class="form-label">{{ $t('Podrobnosti') }}</span>
        <textarea
          v-model="details"
          class="form-input min-h-28 resize-y"
          required
          minlength="20"
          maxlength="2000"
          :aria-invalid="Boolean(fieldErrors.details?.[0])"
          :placeholder="$t('Opišite konkretne znake težave, brez občutljivih osebnih podatkov ...')"
        />
        <span class="mt-1 flex justify-between gap-3 text-xs text-slate-400">
          <span>{{ $t('Najmanj 20 znakov') }}</span>
          <span>{{ details.length }}/2000</span>
        </span>
        <span v-if="fieldErrors.details?.[0]" class="mt-1 text-xs text-rose-700">
          {{ fieldErrors.details[0] }}
        </span>
      </label>
      <p v-if="fieldErrors.report?.[0]" class="text-xs text-rose-700">
        {{ fieldErrors.report[0] }}
      </p>
      <p v-if="errorMessage" class="text-sm text-rose-700" role="alert">{{ errorMessage }}</p>
      <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
        <button class="btn-ghost" type="button" :disabled="isSubmitting" @click="isOpen = false">
          {{ $t('Prekliči') }}
        </button>
        <button
          class="btn-primary"
          type="submit"
          :disabled="isSubmitting || details.trim().length < 20"
        >
          {{ $t(isSubmitting ? 'Pošiljamo ...' : 'Pošlji v pregled') }}
        </button>
      </div>
    </form>
  </section>
</template>
