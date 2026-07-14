<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { storeToRefs } from 'pinia'
import { useRoute } from 'vue-router'
import { authApi } from '@/api/auth'
import { ApiError } from '@/api/client'
import { useAuthStore } from '@/stores/auth'
import { translate } from '@/i18n'

type VerificationState = 'idle' | 'verifying' | 'verified' | 'error'

const route = useRoute()
const auth = useAuthStore()
const { isAuthenticated, status, token, user } = storeToRefs(auth)
const verificationUrl =
  typeof route.query.verification_url === 'string' ? route.query.verification_url : ''
const verificationState = ref<VerificationState>(verificationUrl ? 'verifying' : 'idle')
const verificationError = ref('')
const isResending = ref(false)
const resendMessage = ref('')
const resendError = ref('')

const isResolvingSession = computed(
  () => status.value === 'loading' || (status.value === 'idle' && Boolean(token.value)),
)
const hasVerifiedAccount = computed(() => Boolean(user.value?.email_verified))
const requestedDestination = computed(() => {
  const value = route.query.next
  return typeof value === 'string' && value.startsWith('/') && !value.startsWith('//')
    ? value
    : null
})
const destination = computed(() => {
  if (requestedDestination.value) return requestedDestination.value
  if (!user.value) return '/login'
  if (user.value.role === 'candidate') return '/candidate'
  if (user.value.role === 'employer') return '/employers'
  return '/admin'
})
const destinationLabel = computed(() => {
  if (!user.value) return translate('Prijava')
  if (user.value.role === 'candidate') return translate('Odpri kandidatni prostor')
  if (user.value.role === 'employer') return translate('Odpri delodajalski prostor')
  return translate('Odpri skrbniško središče')
})

function messageFrom(error: unknown, fallback: string): string {
  return error instanceof ApiError ? error.message : fallback
}

function removeVerificationUrlFromAddressBar() {
  const cleanUrl = new URL(window.location.href)
  cleanUrl.searchParams.delete('verification_url')
  window.history.replaceState(
    window.history.state,
    document.title,
    `${cleanUrl.pathname}${cleanUrl.search}${cleanUrl.hash}`,
  )
}

async function verifyEmail() {
  verificationState.value = 'verifying'
  verificationError.value = ''
  removeVerificationUrlFromAddressBar()

  try {
    await authApi.verifyEmail(verificationUrl)
    verificationState.value = 'verified'
    if (token.value) await auth.restoreSession()
  } catch (error) {
    verificationState.value = 'error'
    verificationError.value = messageFrom(
      error,
      translate('E-poštnega naslova trenutno ni mogoče potrditi. Zahtevajte novo povezavo.'),
    )
  }
}

async function resendVerification() {
  if (!isAuthenticated.value || hasVerifiedAccount.value) return

  isResending.value = true
  resendMessage.value = ''
  resendError.value = ''

  try {
    await authApi.resendVerification()
    resendMessage.value = translate(
      'Nova povezava je poslana. Preverite tudi mapo z vsiljeno pošto; povezava je časovno omejena.',
    )
  } catch (error) {
    resendError.value = messageFrom(
      error,
      translate('Nove povezave trenutno ni mogoče poslati. Poskusite znova pozneje.'),
    )
  } finally {
    isResending.value = false
  }
}

onMounted(() => {
  if (verificationUrl) void verifyEmail()
})
</script>

<template>
  <main id="main-content" class="bg-slate-50 py-12 sm:py-16">
    <div class="page-container">
      <section
        class="mx-auto max-w-2xl overflow-hidden rounded-[2rem] border border-slate-200 bg-white shadow-soft"
      >
        <div class="bg-brand-950 px-6 py-8 text-white sm:px-10 sm:py-10">
          <span class="eyebrow !text-coral-400">{{ $t('Varnost računa') }}</span>
          <h1 class="mt-3 text-3xl font-black tracking-[-0.04em] sm:text-4xl">
            {{ $t('Potrditev e-poštnega naslova') }}
          </h1>
          <p class="mt-3 max-w-xl text-sm leading-6 text-slate-300">
            {{
              $t(
                'Potrjen naslov varuje račun in omogoči dejanja, pri katerih DeloHub pošilja obvestila.',
              )
            }}
          </p>
        </div>

        <div class="p-6 sm:p-10">
          <div
            v-if="verificationState === 'verifying'"
            class="py-5 text-center"
            aria-live="polite"
            aria-busy="true"
          >
            <span
              class="mx-auto block size-10 animate-spin rounded-full border-3 border-brand-100 border-t-brand-600"
              aria-hidden="true"
            />
            <h2 class="mt-5 text-xl font-black text-slate-900">
              {{ $t('Preverjamo varno povezavo ...') }}
            </h2>
            <p class="mt-2 text-sm text-slate-500">
              {{ $t('To običajno traja le nekaj trenutkov.') }}
            </p>
          </div>

          <div
            v-else-if="verificationState === 'verified' || hasVerifiedAccount"
            class="text-center"
            role="status"
          >
            <span
              class="mx-auto grid size-14 place-items-center rounded-2xl bg-emerald-50 text-2xl text-emerald-700"
              aria-hidden="true"
              >✓</span
            >
            <h2 class="mt-5 text-2xl font-black text-slate-900">
              {{ $t('E-poštni naslov je potrjen') }}
            </h2>
            <p class="mx-auto mt-3 max-w-md text-sm leading-6 text-slate-500">
              {{
                $t(
                  'Potrditev je uspešno zabeležena. Če ste povezavo odprli v drugem brskalniku, se prijavite z računom, ki ste ga pravkar potrdili.',
                )
              }}
            </p>
            <RouterLink
              class="btn-primary mt-6"
              :to="
                user
                  ? destination
                  : {
                      path: '/login',
                      query: { redirect: requestedDestination || '/verify-email' },
                    }
              "
            >
              {{ destinationLabel }}
            </RouterLink>
          </div>

          <div v-else>
            <div
              v-if="verificationState === 'error'"
              class="rounded-2xl border border-rose-200 bg-rose-50 p-5 text-rose-900"
              role="alert"
            >
              <h2 class="font-black">{{ $t('Povezave ni bilo mogoče potrditi') }}</h2>
              <p class="mt-2 text-sm leading-6">{{ verificationError }}</p>
            </div>

            <div
              v-if="isResolvingSession"
              class="mt-5 rounded-2xl border border-slate-200 bg-slate-50 p-5 text-center"
              aria-live="polite"
              aria-busy="true"
            >
              <p class="text-sm font-bold text-slate-600">
                {{ $t('Preverjamo stanje vašega računa ...') }}
              </p>
            </div>

            <div v-else-if="isAuthenticated && user" class="mt-5">
              <h2 class="text-xl font-black text-slate-900">{{ $t('Pošljite novo povezavo') }}</h2>
              <p class="mt-2 text-sm leading-6 text-slate-500">
                {{
                  $t(
                    'Potrditveno sporočilo bomo poslali na {email}. Zaradi zaščite pred zlorabami je število zahtev omejeno.',
                    {
                      email: user.email,
                    },
                  )
                }}
              </p>
              <p
                v-if="resendMessage"
                class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-semibold text-emerald-800"
                role="status"
              >
                {{ resendMessage }}
              </p>
              <p
                v-if="resendError"
                class="mt-4 rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800"
                role="alert"
              >
                {{ resendError }}
              </p>
              <button
                class="btn-primary mt-5"
                type="button"
                :disabled="isResending"
                @click="resendVerification"
              >
                {{ $t(isResending ? 'Pošiljanje ...' : 'Pošlji novo povezavo') }}
              </button>
            </div>

            <div v-else class="mt-5 text-center">
              <h2 class="text-xl font-black text-slate-900">
                {{ $t('Za novo povezavo se prijavite') }}
              </h2>
              <p class="mx-auto mt-2 max-w-md text-sm leading-6 text-slate-500">
                {{
                  $t('Prijava je potrebna, da potrditveno sporočilo pošljemo samo lastniku računa.')
                }}
              </p>
              <RouterLink
                class="btn-primary mt-5"
                :to="{
                  path: '/login',
                  query: { redirect: requestedDestination || '/verify-email' },
                }"
              >
                {{ $t('Prijava') }}
              </RouterLink>
            </div>
          </div>
        </div>
      </section>
    </div>
  </main>
</template>
