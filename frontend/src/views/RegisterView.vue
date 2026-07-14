<script setup lang="ts">
import { computed, reactive, ref } from 'vue'
import { storeToRefs } from 'pinia'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import type { RegisterPayload } from '@/types/auth'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const { errorMessage, fieldErrors, isLoading } = storeToRefs(auth)
const showPassword = ref(false)
const acceptedTerms = ref(false)
const legalVersion = '2026-07-13'

const requestedRole = route.query.role === 'employer' ? 'employer' : 'candidate'
const redirectTo = computed(() =>
  typeof route.query.redirect === 'string' && route.query.redirect.startsWith('/')
    ? route.query.redirect
    : null,
)
const form = reactive<RegisterPayload>({
  name: '',
  email: '',
  password: '',
  password_confirmation: '',
  role: requestedRole,
  terms_accepted: false,
  terms_version: legalVersion,
  privacy_version: legalVersion,
})

async function submit() {
  if (!acceptedTerms.value) return
  form.terms_accepted = true
  if (await auth.register(form)) {
    const next = redirectTo.value ?? (form.role === 'employer' ? '/employers' : '/candidate')
    await router.push({ path: '/verify-email', query: { next, registered: '1' } })
  }
}
</script>

<template>
  <main id="main-content" class="bg-slate-50 py-12 sm:py-16">
    <div class="page-container grid gap-10 lg:grid-cols-[0.7fr_1.3fr] lg:items-start">
      <aside class="rounded-[1.75rem] bg-brand-950 p-7 text-white lg:sticky lg:top-28 lg:p-9">
        <span class="eyebrow !text-coral-400">{{ $t('Začni danes') }}</span>
        <h1 class="mt-4 text-3xl font-black tracking-[-0.04em]">
          {{ $t('En račun. Vse tvoje priložnosti.') }}
        </h1>
        <p class="mt-4 text-sm leading-6 text-slate-300">
          {{
            $t(
              'Izberi vlogo, ki jo potrebuješ. Podatki so zaščiteni z dostopom po vlogah; kandidati lahko izvozijo podatke, omejijo obdelavo in zahtevajo anonimizacijo računa.',
            )
          }}
        </p>
        <ul class="mt-8 space-y-4 text-sm font-semibold text-brand-100">
          <li class="flex gap-3">
            <span
              class="mt-0.5 grid size-5 shrink-0 place-items-center rounded-full bg-emerald-400 text-[0.65rem] text-emerald-950"
              >✓</span
            >
            {{ $t('Brezplačen profil za iskalce') }}
          </li>
          <li class="flex gap-3">
            <span
              class="mt-0.5 grid size-5 shrink-0 place-items-center rounded-full bg-emerald-400 text-[0.65rem] text-emerald-950"
              >✓</span
            >
            {{ $t('Varnost in zasebnost po zasnovi') }}
          </li>
          <li class="flex gap-3">
            <span
              class="mt-0.5 grid size-5 shrink-0 place-items-center rounded-full bg-emerald-400 text-[0.65rem] text-emerald-950"
              >✓</span
            >
            {{ $t('Pregleden status vsake prijave') }}
          </li>
        </ul>
      </aside>

      <section
        class="rounded-[1.75rem] border border-slate-200 bg-white p-6 shadow-card sm:p-9 lg:p-11"
      >
        <div class="max-w-2xl">
          <span class="eyebrow">{{ $t('Ustvari račun') }}</span>
          <h2 class="mt-3 text-3xl font-black tracking-[-0.04em] text-slate-900">
            {{ $t('Kako boste uporabljali DeloHub?') }}
          </h2>
          <p class="mt-3 text-sm leading-6 text-slate-500">
            {{ $t('Vloge po registraciji trenutno ni mogoče samostojno spremeniti.') }}
          </p>

          <fieldset class="mt-7 grid gap-3 sm:grid-cols-2">
            <legend class="sr-only">{{ $t('Vrsta računa') }}</legend>
            <label class="cursor-pointer">
              <input v-model="form.role" class="peer sr-only" type="radio" value="candidate" />
              <span
                class="block rounded-2xl border border-slate-200 p-4 transition peer-checked:border-brand-500 peer-checked:bg-brand-50 peer-focus-visible:ring-3 peer-focus-visible:ring-brand-200"
              >
                <span class="flex items-center gap-3"
                  ><span
                    class="grid size-10 place-items-center rounded-xl bg-white text-xl shadow-sm"
                    >👋</span
                  ><span
                    ><strong class="block text-sm text-slate-900">{{ $t('Iščem delo') }}</strong
                    ><small class="text-xs text-slate-500">{{
                      $t('Študent ali kandidat')
                    }}</small></span
                  ></span
                >
              </span>
            </label>
            <label class="cursor-pointer">
              <input v-model="form.role" class="peer sr-only" type="radio" value="employer" />
              <span
                class="block rounded-2xl border border-slate-200 p-4 transition peer-checked:border-brand-500 peer-checked:bg-brand-50 peer-focus-visible:ring-3 peer-focus-visible:ring-brand-200"
              >
                <span class="flex items-center gap-3"
                  ><span
                    class="grid size-10 place-items-center rounded-xl bg-white text-xl shadow-sm"
                    >🏢</span
                  ><span
                    ><strong class="block text-sm text-slate-900">{{ $t('Zaposlujem') }}</strong
                    ><small class="text-xs text-slate-500">{{
                      $t('Podjetje ali ekipa')
                    }}</small></span
                  ></span
                >
              </span>
            </label>
          </fieldset>

          <div
            v-if="errorMessage"
            class="mt-6 rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800"
            role="alert"
          >
            {{ errorMessage }}
          </div>

          <form class="mt-7 space-y-5" @submit.prevent="submit">
            <div>
              <label class="form-label" for="register-name">{{ $t('Ime in priimek') }}</label>
              <input
                id="register-name"
                v-model="form.name"
                class="form-input"
                type="text"
                autocomplete="name"
                :placeholder="$t('Nina Novak')"
                required
                :aria-invalid="Boolean(fieldErrors.name)"
              />
              <p v-if="fieldErrors.name?.[0]" class="mt-1.5 text-xs font-semibold text-rose-600">
                {{ fieldErrors.name[0] }}
              </p>
            </div>
            <div>
              <label class="form-label" for="register-email">{{ $t('E-poštni naslov') }}</label>
              <input
                id="register-email"
                v-model="form.email"
                class="form-input"
                type="email"
                autocomplete="email"
                inputmode="email"
                :placeholder="$t('nina@primer.si')"
                required
                :aria-invalid="Boolean(fieldErrors.email)"
              />
              <p v-if="fieldErrors.email?.[0]" class="mt-1.5 text-xs font-semibold text-rose-600">
                {{ fieldErrors.email[0] }}
              </p>
            </div>
            <div class="grid gap-5 sm:grid-cols-2">
              <div>
                <label class="form-label" for="register-password">{{ $t('Geslo') }}</label>
                <div class="relative">
                  <input
                    id="register-password"
                    v-model="form.password"
                    class="form-input !pr-11"
                    :type="showPassword ? 'text' : 'password'"
                    autocomplete="new-password"
                    minlength="12"
                    :placeholder="$t('Najmanj 12 znakov')"
                    required
                    :aria-invalid="Boolean(fieldErrors.password)"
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
                  class="mt-1.5 text-xs font-semibold text-rose-600"
                >
                  {{ fieldErrors.password[0] }}
                </p>
                <p v-else class="mt-1.5 text-xs leading-5 text-slate-500">
                  {{ $t('Uporabite vsaj 12 znakov, veliko in malo črko, številko ter simbol.') }}
                </p>
              </div>
              <div>
                <label class="form-label" for="register-password-confirmation">{{
                  $t('Ponovite geslo')
                }}</label>
                <input
                  id="register-password-confirmation"
                  v-model="form.password_confirmation"
                  class="form-input"
                  :type="showPassword ? 'text' : 'password'"
                  autocomplete="new-password"
                  minlength="12"
                  :placeholder="$t('Ponovite geslo')"
                  required
                />
              </div>
            </div>

            <label
              class="flex cursor-pointer items-start gap-3 rounded-xl bg-slate-50 p-4 text-sm leading-6 text-slate-600"
            >
              <input
                v-model="acceptedTerms"
                class="mt-1 size-4 shrink-0 accent-brand-600"
                type="checkbox"
                required
              />
              <span>
                {{ $t('Strinjam se s') }}
                <RouterLink
                  class="font-extrabold text-brand-700 hover:text-brand-800"
                  to="/terms"
                  >{{ $t('pogoji uporabe portfeljskega okolja') }}</RouterLink
                >
                {{ $t('in potrjujem, da sem prebral/-a') }}
                <RouterLink
                  class="font-extrabold text-brand-700 hover:text-brand-800"
                  to="/privacy"
                  >{{ $t('informacije o zasebnosti') }}</RouterLink
                >.
              </span>
            </label>

            <button
              class="btn-primary w-full"
              type="submit"
              :disabled="isLoading || !acceptedTerms"
            >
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
              {{ $t(isLoading ? 'Ustvarjanje računa ...' : 'Ustvari račun') }}
            </button>
          </form>

          <p class="mt-7 text-center text-sm text-slate-500">
            {{ $t('Že imate račun?') }}
            <RouterLink class="font-extrabold text-brand-700" to="/login">{{
              $t('Prijavite se')
            }}</RouterLink>
          </p>
        </div>
      </section>
    </div>
  </main>
</template>
