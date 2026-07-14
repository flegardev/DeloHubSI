<script setup lang="ts">
import { computed, reactive, ref } from 'vue'
import { storeToRefs } from 'pinia'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const { errorMessage, fieldErrors, isLoading } = storeToRefs(auth)
const showPassword = ref(false)
const form = reactive({ email: '', password: '' })

const redirectTo = computed(() =>
  typeof route.query.redirect === 'string' && route.query.redirect.startsWith('/')
    ? route.query.redirect
    : '/',
)

async function submit() {
  if (await auth.login(form)) await router.push(redirectTo.value)
}
</script>

<template>
  <main id="main-content" class="bg-slate-50">
    <div
      class="page-container grid min-h-[calc(100vh-4.5rem)] items-stretch lg:grid-cols-[0.9fr_1.1fr]"
    >
      <section class="flex items-center py-12 sm:py-16 lg:pr-16">
        <div class="mx-auto w-full max-w-md lg:mx-0">
          <span class="eyebrow">{{ $t('Dobrodošli nazaj') }}</span>
          <h1 class="mt-4 text-3xl font-black tracking-[-0.04em] text-slate-900 sm:text-4xl">
            {{ $t('Prijavite se v DeloHub.') }}
          </h1>
          <p class="mt-3 text-sm leading-6 text-slate-500">
            {{ $t('Nadaljujte z iskanjem priložnosti ali urejanjem zaposlitvenega procesa.') }}
          </p>

          <div
            v-if="errorMessage"
            class="mt-6 rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800"
            role="alert"
          >
            {{ errorMessage }}
          </div>

          <form class="mt-7 space-y-5" @submit.prevent="submit">
            <div>
              <label class="form-label" for="login-email">{{ $t('E-poštni naslov') }}</label>
              <input
                id="login-email"
                v-model="form.email"
                class="form-input"
                type="email"
                autocomplete="email"
                inputmode="email"
                :placeholder="$t('ime@podjetje.si')"
                required
                :aria-invalid="Boolean(fieldErrors.email)"
                aria-describedby="login-email-error"
              />
              <p
                v-if="fieldErrors.email?.[0]"
                id="login-email-error"
                class="mt-1.5 text-xs font-semibold text-rose-600"
              >
                {{ fieldErrors.email[0] }}
              </p>
            </div>
            <div>
              <div class="flex items-center justify-between gap-3">
                <label class="form-label" for="login-password">{{ $t('Geslo') }}</label>
                <RouterLink
                  class="focus-ring mb-1 rounded text-xs font-extrabold text-brand-700 hover:text-brand-800"
                  to="/forgot-password"
                  >{{ $t('Pozabljeno geslo?') }}</RouterLink
                >
              </div>
              <div class="relative">
                <input
                  id="login-password"
                  v-model="form.password"
                  class="form-input !pr-12"
                  :type="showPassword ? 'text' : 'password'"
                  autocomplete="current-password"
                  :placeholder="$t('Vnesite geslo')"
                  required
                  :aria-invalid="Boolean(fieldErrors.password)"
                  aria-describedby="login-password-error"
                />
                <button
                  class="focus-ring absolute right-2 top-1/2 grid size-9 -translate-y-1/2 place-items-center rounded-lg text-slate-500 hover:bg-slate-100"
                  type="button"
                  :aria-label="$t(showPassword ? 'Skrij geslo' : 'Prikaži geslo')"
                  @click="showPassword = !showPassword"
                >
                  <svg class="size-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <path
                      d="M3 12s3.5-6 9-6 9 6 9 6-3.5 6-9 6-9-6-9-6Z"
                      stroke="currentColor"
                      stroke-width="1.7"
                    />
                    <circle cx="12" cy="12" r="2.5" stroke="currentColor" stroke-width="1.7" />
                  </svg>
                </button>
              </div>
              <p
                v-if="fieldErrors.password?.[0]"
                id="login-password-error"
                class="mt-1.5 text-xs font-semibold text-rose-600"
              >
                {{ fieldErrors.password[0] }}
              </p>
            </div>

            <button class="btn-primary w-full" type="submit" :disabled="isLoading">
              <svg
                v-if="isLoading"
                class="size-4 animate-spin"
                viewBox="0 0 24 24"
                fill="none"
                aria-hidden="true"
              >
                <circle
                  cx="12"
                  cy="12"
                  r="9"
                  stroke="currentColor"
                  stroke-opacity=".25"
                  stroke-width="3"
                />
                <path
                  d="M21 12a9 9 0 0 0-9-9"
                  stroke="currentColor"
                  stroke-width="3"
                  stroke-linecap="round"
                />
              </svg>
              {{ $t(isLoading ? 'Prijavljanje ...' : 'Prijava') }}
            </button>
          </form>

          <p class="mt-7 text-center text-sm text-slate-500">
            {{ $t('Še nimate računa?') }}
            <RouterLink class="font-extrabold text-brand-700 hover:text-brand-800" to="/register">{{
              $t('Ustvarite ga brezplačno')
            }}</RouterLink>
          </p>
        </div>
      </section>

      <aside class="relative hidden overflow-hidden bg-brand-950 lg:block">
        <div
          class="absolute inset-0 opacity-20"
          aria-hidden="true"
          style="
            background-image: radial-gradient(circle at 1px 1px, #93b3ff 1px, transparent 0);
            background-size: 26px 26px;
          "
        />
        <div class="relative flex h-full flex-col justify-center px-16 text-white">
          <span class="grid size-12 place-items-center rounded-2xl bg-coral-500"
            ><svg class="size-6" viewBox="0 0 24 24" fill="none" aria-hidden="true">
              <path
                d="m5 13 4 4L19 7"
                stroke="currentColor"
                stroke-width="2.3"
                stroke-linecap="round"
                stroke-linejoin="round"
              /></svg
          ></span>
          <blockquote class="mt-8 text-3xl font-black leading-tight tracking-[-0.04em]">
            {{ $t('»Prava priložnost je lažja, ko so prave informacije na pravem mestu.«') }}
          </blockquote>
          <div class="mt-10 space-y-4 text-sm text-brand-100/80">
            <p class="flex items-center gap-3">
              <span class="size-1.5 rounded-full bg-brand-300" />
              {{ $t('Spremljajte vse prijave na enem mestu') }}
            </p>
            <p class="flex items-center gap-3">
              <span class="size-1.5 rounded-full bg-brand-300" />
              {{ $t('Shranite zanimiva prosta mesta') }}
            </p>
            <p class="flex items-center gap-3">
              <span class="size-1.5 rounded-full bg-brand-300" />
              {{ $t('Ohranite nadzor nad svojimi podatki') }}
            </p>
          </div>
        </div>
      </aside>
    </div>
  </main>
</template>
