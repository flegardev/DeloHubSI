<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { storeToRefs } from 'pinia'
import { ApiError } from '@/api/client'
import { companyInvitationApi } from '@/api/employer'
import { useAuthStore } from '@/stores/auth'
import type {
  CompanyInvitationAcceptance,
  CompanyInvitationPreview,
  CompanyInvitationStatus,
} from '@/types/employer'
import { formatDateValue, translate } from '@/i18n'

const invitationTokenStorageKey = 'delohub.company-invitation-token'

function tokenFromHash(hash: string): string {
  const rawHash = hash.replace(/^#/, '').trim()
  if (!rawHash) return ''

  const parameterToken = new URLSearchParams(rawHash).get('token')
  const rawToken = parameterToken ?? rawHash

  try {
    return decodeURIComponent(rawToken).trim()
  } catch {
    return rawToken.trim()
  }
}

const hashToken = tokenFromHash(window.location.hash)
if (hashToken) window.sessionStorage.setItem(invitationTokenStorageKey, hashToken)
if (window.location.hash) {
  window.history.replaceState(
    window.history.state,
    document.title,
    `${window.location.pathname}${window.location.search}`,
  )
}

const auth = useAuthStore()
const { isAuthenticated, status, token: authToken, user } = storeToRefs(auth)
const token = ref(hashToken || window.sessionStorage.getItem(invitationTokenStorageKey) || '')
const preview = ref<CompanyInvitationPreview | null>(null)
const accepted = ref<CompanyInvitationAcceptance | null>(null)
const isLoadingPreview = ref(false)
const previewError = ref('')
const isAccepting = ref(false)
const acceptError = ref('')
const acceptRefreshFailed = ref(false)

const isResolvingSession = computed(
  () => status.value === 'loading' || (status.value === 'idle' && Boolean(authToken.value)),
)
const canAccept = computed(
  () =>
    isAuthenticated.value &&
    user.value?.role === 'employer' &&
    user.value.email_verified &&
    preview.value?.status === 'pending',
)

const terminalStatusCopy: Record<
  Exclude<CompanyInvitationStatus, 'pending'>,
  { title: string; message: string }
> = {
  accepted: {
    title: 'Povabilo je že sprejeto',
    message: 'Ta povezava je bila že uporabljena. Podjetje je morda že na vaši nadzorni plošči.',
  },
  revoked: {
    title: 'Povabilo je preklicano',
    message: 'Lastnik podjetja je to povabilo preklical. Za nov dostop se obrnite nanj.',
  },
  expired: {
    title: 'Povabilo je poteklo',
    message: 'Zaradi varnosti povabil ni mogoče uporabiti po izteku. Prosite lastnika za novo.',
  },
}

function messageFrom(error: unknown, fallback: string): string {
  return error instanceof ApiError ? error.message : fallback
}

async function loadPreview() {
  preview.value = null
  accepted.value = null
  previewError.value = ''
  acceptError.value = ''
  acceptRefreshFailed.value = false
  if (!token.value) return

  isLoadingPreview.value = true
  try {
    preview.value = await companyInvitationApi.preview(token.value)
    if (preview.value.status !== 'pending') {
      window.sessionStorage.removeItem(invitationTokenStorageKey)
    }
  } catch (error) {
    previewError.value = messageFrom(error, translate('Povabila trenutno ni mogoče preveriti.'))
    if (error instanceof ApiError && [404, 410, 422].includes(error.status)) {
      window.sessionStorage.removeItem(invitationTokenStorageKey)
    }
  } finally {
    isLoadingPreview.value = false
  }
}

async function acceptInvitation() {
  if (!canAccept.value) return

  acceptError.value = ''
  acceptRefreshFailed.value = false
  isAccepting.value = true
  try {
    accepted.value = await companyInvitationApi.accept(token.value)
    window.sessionStorage.removeItem(invitationTokenStorageKey)
    token.value = ''
  } catch (error) {
    const unavailableMessage = messageFrom(
      error,
      translate('Povabila trenutno ni mogoče sprejeti.'),
    )
    acceptError.value = unavailableMessage

    if (error instanceof ApiError && error.status === 422) {
      try {
        preview.value = await companyInvitationApi.preview(token.value)
        if (preview.value.status !== 'pending') {
          acceptError.value = ''
          window.sessionStorage.removeItem(invitationTokenStorageKey)
        }
      } catch (refreshError) {
        acceptRefreshFailed.value = true
        acceptError.value = `${unavailableMessage} ${messageFrom(
          refreshError,
          translate('Stanja povabila ni bilo mogoče osvežiti.'),
        )}`
      }
    }
  } finally {
    isAccepting.value = false
  }
}

onMounted(loadPreview)
</script>

<template>
  <main id="main-content" class="bg-slate-50 py-12 sm:py-16">
    <div class="page-container">
      <section
        class="mx-auto max-w-2xl overflow-hidden rounded-[1.75rem] border border-slate-200 bg-white shadow-card"
      >
        <div class="bg-brand-950 px-6 py-8 text-white sm:px-10">
          <span class="eyebrow !text-coral-400">{{ $t('Povabilo v ekipo') }}</span>
          <h1 class="mt-3 text-3xl font-black tracking-[-0.04em]">
            {{ $t('Pridružite se podjetju.') }}
          </h1>
          <p class="mt-3 text-sm leading-6 text-slate-300">
            {{
              $t(
                'Povezavo najprej varno preverimo, nato lahko potrjeni delodajalski račun sprejme dostop.',
              )
            }}
          </p>
        </div>

        <div class="p-6 sm:p-10">
          <div
            v-if="!token && !accepted"
            class="rounded-2xl border border-rose-200 bg-rose-50 p-6 text-rose-900"
            role="alert"
          >
            <h2 class="text-lg font-black">{{ $t('Povezava nima veljavnega žetona') }}</h2>
            <p class="mt-2 text-sm leading-6">
              {{
                $t(
                  'Odprite celotno povezavo iz povabila ali prosite lastnika podjetja za novo povabilo.',
                )
              }}
            </p>
          </div>

          <div v-else-if="isLoadingPreview" class="py-10 text-center" aria-busy="true">
            <span
              class="mx-auto block size-9 animate-spin rounded-full border-3 border-brand-100 border-t-brand-600"
            />
            <p class="mt-4 text-sm font-bold text-slate-600">
              {{ $t('Preverjanje povabila ...') }}
            </p>
          </div>

          <div
            v-else-if="previewError"
            class="rounded-2xl border border-rose-200 bg-rose-50 p-6 text-rose-900"
            role="alert"
          >
            <h2 class="text-lg font-black">{{ $t('Povabila ni mogoče preveriti') }}</h2>
            <p class="mt-2 text-sm leading-6">{{ previewError }}</p>
            <button class="btn-secondary mt-5" type="button" @click="loadPreview">
              {{ $t('Poskusi znova') }}
            </button>
          </div>

          <div v-else-if="accepted" class="text-center" role="status">
            <span
              class="mx-auto grid size-14 place-items-center rounded-2xl bg-emerald-50 text-2xl text-emerald-700"
              >✓</span
            >
            <h2 class="mt-5 text-2xl font-black text-slate-900">{{ $t('Dobrodošli v ekipi') }}</h2>
            <p class="mt-2 text-sm leading-6 text-slate-600">
              {{
                $t(
                  'Povabilo za {company} je sprejeto. Dostop je zdaj v vašem delodajalskem prostoru.',
                  {
                    company: accepted.company.name,
                  },
                )
              }}
            </p>
            <RouterLink class="btn-primary mt-6" to="/employers">{{
              $t('Odpri nadzorno ploščo')
            }}</RouterLink>
          </div>

          <div
            v-else-if="preview && preview.status !== 'pending'"
            class="rounded-2xl border border-slate-200 bg-slate-50 p-6 text-center"
            role="status"
          >
            <h2 class="text-xl font-black text-slate-900">
              {{ $t(terminalStatusCopy[preview.status].title) }}
            </h2>
            <p class="mt-2 text-sm leading-6 text-slate-600">
              {{ $t(terminalStatusCopy[preview.status].message) }}
            </p>
            <RouterLink class="btn-secondary mt-5" to="/employers">{{
              $t('Za delodajalce')
            }}</RouterLink>
          </div>

          <template v-else-if="preview">
            <div class="rounded-2xl border border-brand-100 bg-brand-50/50 p-5">
              <p class="text-xs font-extrabold uppercase tracking-wider text-brand-600">
                {{ $t('Podjetje') }}
              </p>
              <h2 class="mt-2 text-2xl font-black text-slate-900">{{ preview.company.name }}</h2>
              <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2">
                <div>
                  <dt class="font-semibold text-slate-500">{{ $t('Povabljeni naslov') }}</dt>
                  <dd class="mt-1 font-extrabold text-slate-900">{{ preview.email_hint }}</dd>
                </div>
                <div>
                  <dt class="font-semibold text-slate-500">{{ $t('Povabilo velja do') }}</dt>
                  <dd class="mt-1 font-extrabold text-slate-900">
                    {{ formatDateValue(preview.expires_at, 'dateTime') }}
                  </dd>
                </div>
              </dl>
            </div>

            <div v-if="isResolvingSession" class="py-8 text-center" aria-busy="true">
              <span
                class="mx-auto block size-8 animate-spin rounded-full border-3 border-brand-100 border-t-brand-600"
              />
              <p class="mt-3 text-sm font-bold text-slate-600">
                {{ $t('Preverjanje računa ...') }}
              </p>
            </div>

            <div v-else-if="!isAuthenticated" class="mt-6">
              <h3 class="text-lg font-black text-slate-900">
                {{ $t('Prijavite se kot delodajalec') }}
              </h3>
              <p class="mt-2 text-sm leading-6 text-slate-600">
                {{
                  $t(
                    'Žeton ostane samo v tej seji brskalnika in ga ne dodamo v naslov prijavne strani.',
                  )
                }}
              </p>
              <div class="mt-5 flex flex-col gap-3 sm:flex-row">
                <RouterLink
                  class="btn-primary"
                  :to="{ path: '/login', query: { redirect: '/company-invitation' } }"
                >
                  {{ $t('Prijava') }}
                </RouterLink>
                <RouterLink
                  class="btn-secondary"
                  :to="{
                    path: '/register',
                    query: { role: 'employer', redirect: '/company-invitation' },
                  }"
                >
                  {{ $t('Ustvari delodajalski račun') }}
                </RouterLink>
              </div>
            </div>

            <div
              v-else-if="user?.role !== 'employer'"
              class="mt-6 rounded-2xl border border-amber-200 bg-amber-50 p-5 text-amber-900"
              role="alert"
            >
              <h3 class="font-black">{{ $t('Potreben je delodajalski račun') }}</h3>
              <p class="mt-2 text-sm leading-6">
                {{
                  $t(
                    'Prijavljeni ste kot {role}. Povabilo lahko sprejme samo račun z vlogo delodajalca.',
                    {
                      role: $t(user?.role === 'candidate' ? 'kandidat' : 'skrbnik'),
                    },
                  )
                }}
              </p>
            </div>

            <div
              v-else-if="!user.email_verified"
              class="mt-6 rounded-2xl border border-amber-200 bg-amber-50 p-5 text-amber-900"
              role="alert"
            >
              <h3 class="font-black">{{ $t('Najprej potrdite e-poštni naslov') }}</h3>
              <p class="mt-2 text-sm leading-6">
                {{
                  $t(
                    'Zaradi varnosti lahko povabilo sprejme le delodajalec s potrjenim e-poštnim naslovom. Po potrditvi se vrnite na to stran.',
                  )
                }}
              </p>
            </div>

            <div v-else class="mt-6">
              <div
                v-if="acceptError"
                class="mb-4 rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800"
                role="alert"
              >
                {{ acceptError }}
                <button
                  v-if="acceptRefreshFailed"
                  class="mt-3 block font-extrabold underline underline-offset-2"
                  type="button"
                  @click="loadPreview"
                >
                  {{ $t('Preveri stanje povabila') }}
                </button>
              </div>
              <p class="text-sm leading-6 text-slate-600">
                {{
                  $t(
                    'Prijavljeni ste kot {email}. S sprejemom boste postali upravljavec podjetja.',
                    {
                      email: user.email,
                    },
                  )
                }}
              </p>
              <button
                class="btn-primary mt-5 w-full sm:w-auto"
                type="button"
                :disabled="isAccepting"
                @click="acceptInvitation"
              >
                {{ $t(isAccepting ? 'Sprejemanje ...' : 'Sprejmi povabilo') }}
              </button>
            </div>
          </template>
        </div>
      </section>
    </div>
  </main>
</template>
