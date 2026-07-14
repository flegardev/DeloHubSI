<script setup lang="ts">
import { reactive, watch } from 'vue'
import type { FieldErrors } from '@/types/api'
import type { EmployerCompany, SubmitCompanyVerificationPayload } from '@/types/employer'

const props = defineProps<{
  company: EmployerCompany
  submitting: boolean
  errors: FieldErrors
}>()

const emit = defineEmits<{ submit: [payload: SubmitCompanyVerificationPayload] }>()

const form = reactive({ registration_number: '', submission_note: '' })

watch(
  () => props.company,
  (company) => {
    form.registration_number = company.registration_number ?? ''
    form.submission_note = ''
  },
  { immediate: true },
)

function submit() {
  if (!form.registration_number.trim()) return
  emit('submit', {
    registration_number: form.registration_number.trim(),
    ...(form.submission_note.trim() ? { submission_note: form.submission_note.trim() } : {}),
  })
}
</script>

<template>
  <section class="mt-4 rounded-xl border border-rose-200 bg-rose-50/70 p-4">
    <p class="text-xs font-extrabold uppercase tracking-wide text-rose-700">
      {{ $t('Potreben popravek') }}
    </p>
    <p
      v-if="company.latest_verification?.review_note"
      class="mt-2 whitespace-pre-line text-xs leading-5 text-rose-900"
    >
      {{ company.latest_verification.review_note }}
    </p>
    <p v-else class="mt-2 text-xs leading-5 text-rose-900">
      {{ $t('Zahteva je bila zavrnjena. Preverite podatke in jo pošljite znova.') }}
    </p>

    <form class="mt-4 space-y-3" @submit.prevent="submit">
      <label class="block">
        <span class="form-label !text-xs">{{ $t('Registrska številka') }}</span>
        <input
          v-model="form.registration_number"
          class="form-input !min-h-11 !bg-white !text-sm"
          type="text"
          required
          maxlength="50"
          :aria-invalid="Boolean(errors.registration_number?.[0])"
        />
        <span v-if="errors.registration_number?.[0]" class="mt-1 block text-xs text-rose-700">
          {{ errors.registration_number[0] }}
        </span>
      </label>
      <label class="block">
        <span class="form-label !text-xs">
          {{ $t('Sporočilo skrbniku') }}
          <span class="font-normal text-slate-400">{{ $t('(neobvezno)') }}</span>
        </span>
        <textarea
          v-model="form.submission_note"
          class="form-input min-h-20 resize-y !bg-white !text-sm"
          maxlength="5000"
          :aria-invalid="Boolean(errors.submission_note?.[0])"
          :placeholder="$t('Opišite, kaj ste popravili.')"
        />
        <span v-if="errors.submission_note?.[0]" class="mt-1 block text-xs text-rose-700">
          {{ errors.submission_note[0] }}
        </span>
      </label>
      <button
        class="btn-primary w-full !min-h-10 !px-3"
        type="submit"
        :disabled="submitting || !form.registration_number.trim()"
      >
        {{ $t(submitting ? 'Pošiljamo ...' : 'Ponovno pošlji v pregled') }}
      </button>
    </form>
  </section>
</template>
