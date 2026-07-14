<script setup lang="ts">
import { ref } from 'vue'
import { authApi } from '@/api/auth'
import { ApiError } from '@/api/client'
import { translate } from '@/i18n'
import type { FieldErrors } from '@/types/api'

const email = ref('')
const isLoading = ref(false)
const successMessage = ref('')
const errorMessage = ref('')
const fieldErrors = ref<FieldErrors>({})

async function submit() {
  isLoading.value = true
  successMessage.value = ''
  errorMessage.value = ''
  fieldErrors.value = {}

  try {
    await authApi.requestPasswordReset({ email: email.value })
    successMessage.value = translate(
      'Če račun s tem naslovom obstaja, smo poslali časovno omejeno povezavo za ponastavitev gesla.',
    )
  } catch (error) {
    if (error instanceof ApiError) {
      errorMessage.value = error.message
      fieldErrors.value = error.errors
    } else {
      errorMessage.value = translate(
        'Povezave trenutno ni mogoče poslati. Poskusite znova pozneje.',
      )
    }
  } finally {
    isLoading.value = false
  }
}
</script>

<template>
  <main id="main-content" class="bg-slate-50 py-12 sm:py-16">
    <div class="page-container">
      <section
        class="mx-auto max-w-xl rounded-[2rem] border border-slate-200 bg-white p-6 shadow-soft sm:p-10"
      >
        <span class="eyebrow">{{ $t('Varnost računa') }}</span>
        <h1 class="mt-4 text-3xl font-black tracking-[-0.04em] text-slate-900">
          {{ $t('Ponastavite geslo') }}
        </h1>
        <p class="mt-3 text-sm leading-6 text-slate-500">
          {{
            $t(
              'Vnesite e-poštni naslov računa. Zaradi zasebnosti je odgovor enak tudi, če naslov ni registriran.',
            )
          }}
        </p>

        <p
          v-if="successMessage"
          class="mt-6 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-semibold text-emerald-800"
          role="status"
        >
          {{ successMessage }}
        </p>
        <p
          v-if="errorMessage"
          class="mt-6 rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800"
          role="alert"
        >
          {{ errorMessage }}
        </p>

        <form class="mt-7 space-y-5" @submit.prevent="submit">
          <div>
            <label class="form-label" for="forgot-password-email">{{
              $t('E-poštni naslov')
            }}</label>
            <input
              id="forgot-password-email"
              v-model="email"
              class="form-input"
              type="email"
              autocomplete="email"
              inputmode="email"
              :placeholder="$t('ime@podjetje.si')"
              required
              :aria-invalid="Boolean(fieldErrors.email)"
              aria-describedby="forgot-password-email-error"
            />
            <p
              v-if="fieldErrors.email?.[0]"
              id="forgot-password-email-error"
              class="mt-1.5 text-xs font-semibold text-rose-600"
            >
              {{ fieldErrors.email[0] }}
            </p>
          </div>

          <button class="btn-primary w-full" type="submit" :disabled="isLoading">
            {{ $t(isLoading ? 'Pošiljanje ...' : 'Pošlji povezavo') }}
          </button>
        </form>

        <p class="mt-7 text-center text-sm text-slate-500">
          <RouterLink class="font-extrabold text-brand-700 hover:text-brand-800" to="/login">{{
            $t('Nazaj na prijavo')
          }}</RouterLink>
        </p>
      </section>
    </div>
  </main>
</template>
