<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { useRoute } from 'vue-router'
import { authApi } from '@/api/auth'
import { ApiError } from '@/api/client'
import { translate } from '@/i18n'
import type { FieldErrors } from '@/types/api'

const route = useRoute()
const fragment = new URLSearchParams(route.hash.replace(/^#/, ''))
const token = fragment.get('token') ?? ''
const email = fragment.get('email') ?? ''
const isLinkValid = computed(() => Boolean(token && email && route.hash.length <= 4096))
const form = reactive({ password: '', password_confirmation: '' })
const showPassword = ref(false)
const isLoading = ref(false)
const isComplete = ref(false)
const errorMessage = ref('')
const fieldErrors = ref<FieldErrors>({})

function removeResetSecretFromAddressBar() {
  window.history.replaceState(window.history.state, document.title, route.path)
}

async function submit() {
  if (!isLinkValid.value) return

  isLoading.value = true
  errorMessage.value = ''
  fieldErrors.value = {}

  try {
    await authApi.resetPassword({ token, email, ...form })
    form.password = ''
    form.password_confirmation = ''
    isComplete.value = true
  } catch (error) {
    if (error instanceof ApiError) {
      errorMessage.value = error.message
      fieldErrors.value = error.errors
    } else {
      errorMessage.value = translate(
        'Gesla trenutno ni mogoče ponastaviti. Zahtevajte novo povezavo in poskusite znova.',
      )
    }
  } finally {
    isLoading.value = false
  }
}

onMounted(removeResetSecretFromAddressBar)
</script>

<template>
  <main id="main-content" class="bg-slate-50 py-12 sm:py-16">
    <div class="page-container">
      <section
        class="mx-auto max-w-xl rounded-[2rem] border border-slate-200 bg-white p-6 shadow-soft sm:p-10"
      >
        <span class="eyebrow">{{ $t('Varnost računa') }}</span>

        <div v-if="isComplete" class="text-center" role="status">
          <span
            class="mx-auto grid size-14 place-items-center rounded-2xl bg-emerald-50 text-2xl text-emerald-700"
            aria-hidden="true"
            >✓</span
          >
          <h1 class="mt-5 text-3xl font-black tracking-[-0.04em] text-slate-900">
            {{ $t('Geslo je ponastavljeno') }}
          </h1>
          <p class="mt-3 text-sm leading-6 text-slate-500">
            {{ $t('Vse prejšnje dostopne žetone smo preklicali. Prijavite se z novim geslom.') }}
          </p>
          <RouterLink class="btn-primary mt-6" to="/login">{{ $t('Prijava') }}</RouterLink>
        </div>

        <div v-else-if="!isLinkValid">
          <h1 class="mt-4 text-3xl font-black tracking-[-0.04em] text-slate-900">
            {{ $t('Povezava ni veljavna') }}
          </h1>
          <p class="mt-3 text-sm leading-6 text-slate-500">
            {{
              $t('Povezava je nepopolna ali je potekla. Zahtevajte novo povezavo za ponastavitev.')
            }}
          </p>
          <RouterLink class="btn-primary mt-6" to="/forgot-password">{{
            $t('Zahtevaj novo povezavo')
          }}</RouterLink>
        </div>

        <div v-else>
          <h1 class="mt-4 text-3xl font-black tracking-[-0.04em] text-slate-900">
            {{ $t('Izberite novo geslo') }}
          </h1>
          <p class="mt-3 text-sm leading-6 text-slate-500">
            {{
              $t('Novo geslo mora imeti vsaj 12 znakov, veliko in malo črko, številko ter simbol.')
            }}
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
              <label class="form-label" for="reset-password">{{ $t('Novo geslo') }}</label>
              <div class="relative">
                <input
                  id="reset-password"
                  v-model="form.password"
                  class="form-input !pr-12"
                  :type="showPassword ? 'text' : 'password'"
                  autocomplete="new-password"
                  minlength="12"
                  required
                  :aria-invalid="Boolean(fieldErrors.password)"
                  aria-describedby="reset-password-error"
                />
                <button
                  class="focus-ring absolute right-2 top-1/2 grid size-9 -translate-y-1/2 place-items-center rounded-lg text-slate-500 hover:bg-slate-100"
                  type="button"
                  :aria-label="$t(showPassword ? 'Skrij geslo' : 'Prikaži geslo')"
                  @click="showPassword = !showPassword"
                >
                  <span aria-hidden="true">◉</span>
                </button>
              </div>
              <p
                v-if="fieldErrors.password?.[0]"
                id="reset-password-error"
                class="mt-1.5 text-xs font-semibold text-rose-600"
              >
                {{ fieldErrors.password[0] }}
              </p>
            </div>

            <div>
              <label class="form-label" for="reset-password-confirmation">{{
                $t('Ponovite geslo')
              }}</label>
              <input
                id="reset-password-confirmation"
                v-model="form.password_confirmation"
                class="form-input"
                :type="showPassword ? 'text' : 'password'"
                autocomplete="new-password"
                minlength="12"
                required
              />
            </div>

            <button class="btn-primary w-full" type="submit" :disabled="isLoading">
              {{ $t(isLoading ? 'Shranjujemo ...' : 'Shrani novo geslo') }}
            </button>
          </form>
        </div>
      </section>
    </div>
  </main>
</template>
