<script setup lang="ts">
import { reactive } from 'vue'
import type { FieldErrors } from '@/types/api'
import type { CreateCompanyPayload } from '@/types/employer'

defineProps<{ submitting: boolean; errors: FieldErrors }>()
const emit = defineEmits<{ create: [payload: CreateCompanyPayload] }>()

const form = reactive({
  name: '',
  registration_number: '',
  website: '',
  description: '',
})

function submit() {
  emit('create', {
    name: form.name.trim(),
    ...(form.registration_number.trim()
      ? { registration_number: form.registration_number.trim() }
      : {}),
    ...(form.website.trim() ? { website: form.website.trim() } : {}),
    ...(form.description.trim() ? { description: form.description.trim() } : {}),
  })
}
</script>

<template>
  <section
    class="rounded-[1.75rem] border border-slate-200 bg-white p-6 shadow-card sm:p-9"
    aria-labelledby="company-form-title"
  >
    <span class="eyebrow">{{ $t('Prvi korak') }}</span>
    <h2 id="company-form-title" class="mt-3 text-2xl font-black tracking-[-0.035em] text-slate-900">
      {{ $t('Ustvarite profil podjetja') }}
    </h2>
    <p class="mt-3 max-w-2xl text-sm leading-6 text-slate-500">
      {{
        $t(
          'Po oddaji bo profil v pregledu. Osnutke oglasov lahko pripravite takoj, javna objava pa je mogoča po potrditvi podjetja.',
        )
      }}
    </p>

    <form class="mt-7 grid gap-5 sm:grid-cols-2" @submit.prevent="submit">
      <div>
        <label class="form-label" for="company-name">{{ $t('Naziv podjetja') }}</label>
        <input
          id="company-name"
          v-model="form.name"
          class="form-input"
          type="text"
          autocomplete="organization"
          required
          maxlength="160"
          :placeholder="$t('Primer d.o.o.')"
          :aria-invalid="Boolean(errors.name)"
        />
        <p v-if="errors.name?.[0]" class="mt-1.5 text-xs font-semibold text-rose-600">
          {{ errors.name[0] }}
        </p>
      </div>

      <div>
        <label class="form-label" for="company-registration">{{ $t('Matična številka') }}</label>
        <input
          id="company-registration"
          v-model="form.registration_number"
          class="form-input"
          type="text"
          inputmode="numeric"
          maxlength="40"
          :placeholder="$t('Neobvezno')"
          :aria-invalid="Boolean(errors.registration_number)"
        />
        <p
          v-if="errors.registration_number?.[0]"
          class="mt-1.5 text-xs font-semibold text-rose-600"
        >
          {{ errors.registration_number[0] }}
        </p>
      </div>

      <div class="sm:col-span-2">
        <label class="form-label" for="company-website">{{ $t('Spletna stran') }}</label>
        <input
          id="company-website"
          v-model="form.website"
          class="form-input"
          type="url"
          inputmode="url"
          autocomplete="url"
          :placeholder="$t('https://podjetje.si')"
          :aria-invalid="Boolean(errors.website)"
        />
        <p v-if="errors.website?.[0]" class="mt-1.5 text-xs font-semibold text-rose-600">
          {{ errors.website[0] }}
        </p>
      </div>

      <div class="sm:col-span-2">
        <label class="form-label" for="company-description">{{ $t('Kratek opis') }}</label>
        <textarea
          id="company-description"
          v-model="form.description"
          class="form-input min-h-32 resize-y"
          maxlength="3000"
          :placeholder="$t('Kaj vaše podjetje počne in kakšno ekipo gradite?')"
          :aria-invalid="Boolean(errors.description)"
        />
        <p v-if="errors.description?.[0]" class="mt-1.5 text-xs font-semibold text-rose-600">
          {{ errors.description[0] }}
        </p>
      </div>

      <div class="sm:col-span-2">
        <button class="btn-primary w-full sm:w-auto" type="submit" :disabled="submitting">
          {{ $t(submitting ? 'Ustvarjanje ...' : 'Ustvari podjetje') }}
        </button>
      </div>
    </form>
  </section>
</template>
