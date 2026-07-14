<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { ApiError } from '@/api/client'
import { candidatePrivacyApi } from '@/api/privacy'
import { useAuthStore } from '@/stores/auth'
import type { PrivacyRequest, PrivacyRequestStatus, PrivacyRequestType } from '@/types/privacy'
import { formatDateValue, translate } from '@/i18n'

const props = defineProps<{ processingRestrictedAt: string | null }>()

const router = useRouter()
const auth = useAuthStore()
const requests = ref<PrivacyRequest[]>([])
const isLoading = ref(true)
const busyAction = ref<'export' | 'restriction' | 'erasure' | null>(null)
const loadError = ref('')
const operationError = ref('')
const successMessage = ref('')
const restrictionPassword = ref('')
const erasurePassword = ref('')
const erasureConfirmation = ref('')
const acknowledgesHistory = ref(false)
const showErasure = ref(false)

const isRestricted = computed(() => Boolean(props.processingRestrictedAt))

const requestTypeLabels: Record<PrivacyRequestType, string> = {
  export: 'Izvoz podatkov',
  restriction: 'Omejitev obdelave',
  erasure: 'Izbris računa',
}

const requestStatusLabels: Record<PrivacyRequestStatus, string> = {
  pending: 'Čaka',
  processing: 'V obdelavi',
  completed: 'Zaključeno',
  rejected: 'Zavrnjeno',
  cancelled: 'Preklicano',
}

const outcomeLabels: Record<string, string> = {
  json_delivered: 'JSON izvoz je bil dostavljen',
  processing_restricted: 'Obdelava je omejena',
  already_restricted: 'Obdelava je bila že omejena',
  processing_resumed: 'Obdelava se je nadaljevala',
  already_unrestricted: 'Obdelava ni bila omejena',
}

function messageFrom(error: unknown, fallback: string): string {
  return error instanceof ApiError ? error.message : fallback
}

function clearFeedback() {
  operationError.value = ''
  successMessage.value = ''
}

async function loadRequests() {
  isLoading.value = true
  loadError.value = ''
  try {
    requests.value = await candidatePrivacyApi.getRequests()
  } catch (error) {
    loadError.value = messageFrom(
      error,
      translate('Zgodovine zahtev za zasebnost trenutno ni mogoče naložiti.'),
    )
  } finally {
    isLoading.value = false
  }
}

async function exportData() {
  if (busyAction.value) return
  clearFeedback()
  busyAction.value = 'export'
  try {
    const data = await candidatePrivacyApi.exportData()
    const blob = new Blob([JSON.stringify({ data }, null, 2)], {
      type: 'application/json;charset=utf-8',
    })
    const url = URL.createObjectURL(blob)
    const link = document.createElement('a')
    link.href = url
    link.download = 'delohub-data-export.json'
    link.click()
    URL.revokeObjectURL(url)
    successMessage.value = translate('Izvoz podatkov je pripravljen.')
    await loadRequests()
  } catch (error) {
    operationError.value = messageFrom(error, translate('Izvoza trenutno ni mogoče pripraviti.'))
  } finally {
    busyAction.value = null
  }
}

async function toggleRestriction() {
  if (!restrictionPassword.value || busyAction.value) return
  if (
    !isRestricted.value &&
    !window.confirm(
      translate(
        'Omejim obdelavo? Urejanje profila, dokumentov, prijav, opozoril in shranjenih oglasov bo začasno ustavljeno.',
      ),
    )
  ) {
    return
  }

  clearFeedback()
  busyAction.value = 'restriction'
  try {
    const result = isRestricted.value
      ? await candidatePrivacyApi.unrestrict(restrictionPassword.value)
      : await candidatePrivacyApi.restrict(restrictionPassword.value)
    auth.setProcessingRestrictedAt(result.processing_restricted_at)
    restrictionPassword.value = ''
    requests.value = [
      result.request,
      ...requests.value.filter((request) => request.reference !== result.request.reference),
    ]
    successMessage.value = translate(
      result.processing_restricted_at
        ? 'Obdelava računa je omejena.'
        : 'Obdelava računa se je nadaljevala.',
    )
  } catch (error) {
    operationError.value = messageFrom(
      error,
      translate('Stanja omejitve obdelave trenutno ni mogoče spremeniti.'),
    )
  } finally {
    busyAction.value = null
  }
}

async function eraseAccount() {
  clearFeedback()
  if (
    !erasurePassword.value ||
    erasureConfirmation.value !== 'DELETE' ||
    !acknowledgesHistory.value
  ) {
    operationError.value = translate(
      'Vnesite geslo, prepišite DELETE in potrdite razumevanje ohranjene zgodovine.',
    )
    return
  }
  if (
    !window.confirm(
      translate(
        'Trajno izbrišem račun? Tega dejanja ni mogoče razveljaviti. Zakonsko in varnostno potrebna zgodovina ostane psevdonimizirana.',
      ),
    )
  ) {
    return
  }

  busyAction.value = 'erasure'
  try {
    await candidatePrivacyApi.eraseAccount({
      password: erasurePassword.value,
      confirmation: 'DELETE',
      acknowledge_retained_history: true,
    })
    auth.clearSession()
    await router.replace('/')
  } catch (error) {
    operationError.value = messageFrom(error, translate('Računa trenutno ni mogoče izbrisati.'))
  } finally {
    busyAction.value = null
  }
}

onMounted(loadRequests)
</script>

<template>
  <section class="rounded-[1.75rem] border border-slate-200 bg-white p-6 shadow-card sm:p-8">
    <div>
      <span class="eyebrow">{{ $t('Zasebnost računa') }}</span>
      <h2 class="mt-2 text-2xl font-black tracking-[-0.035em] text-slate-900">
        {{ $t('Vaši podatki in pravice') }}
      </h2>
      <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-500">
        {{
          $t(
            'Prenesite kopijo svojih podatkov, začasno omejite obdelavo ali zahtevajte trajni izbris računa.',
          )
        }}
      </p>
    </div>

    <div
      v-if="successMessage"
      class="mt-5 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-semibold text-emerald-800"
      role="status"
    >
      {{ successMessage }}
    </div>
    <div
      v-if="operationError"
      class="mt-5 rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800"
      role="alert"
    >
      {{ operationError }}
    </div>

    <div class="mt-6 grid gap-4 lg:grid-cols-2">
      <article class="rounded-2xl border border-slate-200 p-5">
        <h3 class="font-black text-slate-900">{{ $t('Izvoz podatkov') }}</h3>
        <p class="mt-2 text-sm leading-6 text-slate-500">
          {{ $t('Prejmete strojno berljivo datoteko JSON s podatki trenutnega računa.') }}
        </p>
        <button
          class="btn-secondary mt-4"
          type="button"
          :disabled="busyAction !== null"
          @click="exportData"
        >
          {{ $t(busyAction === 'export' ? 'Pripravljamo izvoz ...' : 'Prenesi moje podatke') }}
        </button>
      </article>

      <article
        class="rounded-2xl border p-5"
        :class="isRestricted ? 'border-amber-300 bg-amber-50/60' : 'border-slate-200'"
      >
        <h3 class="font-black text-slate-900">
          {{ $t(isRestricted ? 'Obdelava je omejena' : 'Omejitev obdelave') }}
        </h3>
        <p class="mt-2 text-sm leading-6 text-slate-600">
          <template v-if="isRestricted">
            {{
              $t('Omejitev velja od {date}. Branje in izvoz ostajata na voljo.', {
                date: formatDateValue(processingRestrictedAt!, 'dateTime'),
              })
            }}
          </template>
          <template v-else>
            {{
              $t(
                'Omejitev začasno ustavi spremembe profila, dokumentov, prijav, opozoril in shranjenih oglasov.',
              )
            }}
          </template>
        </p>
        <form class="mt-4" @submit.prevent="toggleRestriction">
          <label class="form-label" for="privacy-restriction-password">{{
            $t('Trenutno geslo')
          }}</label>
          <div class="flex flex-col gap-2 sm:flex-row">
            <input
              id="privacy-restriction-password"
              v-model="restrictionPassword"
              class="form-input"
              type="password"
              autocomplete="current-password"
              required
            />
            <button
              class="btn-secondary shrink-0"
              type="submit"
              :disabled="busyAction !== null || !restrictionPassword"
            >
              {{
                $t(
                  busyAction === 'restriction'
                    ? 'Shranjujemo ...'
                    : isRestricted
                      ? 'Nadaljuj obdelavo'
                      : 'Omeji obdelavo',
                )
              }}
            </button>
          </div>
        </form>
      </article>
    </div>

    <article class="mt-4 rounded-2xl border border-rose-200 bg-rose-50/40 p-5">
      <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div>
          <h3 class="font-black text-rose-950">{{ $t('Trajni izbris računa') }}</h3>
          <p class="mt-2 max-w-3xl text-sm leading-6 text-rose-900/80">
            {{
              $t(
                'Osebni profil, dokumenti in dostop se trajno odstranijo. Zgodovina prijav, varnostni in revizijski zapisi, ki jih je treba ohraniti, ostanejo psevdonimizirani.',
              )
            }}
          </p>
        </div>
        <button
          class="btn-secondary shrink-0 !border-rose-300 !text-rose-700"
          type="button"
          :aria-expanded="showErasure"
          @click="showErasure = !showErasure"
        >
          {{ $t(showErasure ? 'Zapri' : 'Prikaži nevarno dejanje') }}
        </button>
      </div>

      <form
        v-if="showErasure"
        class="mt-5 grid gap-4 sm:grid-cols-2"
        @submit.prevent="eraseAccount"
      >
        <label>
          <span class="form-label">{{ $t('Trenutno geslo') }}</span>
          <input
            v-model="erasurePassword"
            class="form-input"
            type="password"
            autocomplete="current-password"
            required
          />
        </label>
        <label>
          <span class="form-label">{{ $t('Za potrditev vpišite DELETE') }}</span>
          <input
            v-model="erasureConfirmation"
            class="form-input font-mono"
            type="text"
            autocomplete="off"
            required
          />
        </label>
        <label
          class="flex items-start gap-3 rounded-xl border border-rose-200 bg-white p-4 text-sm leading-6 text-slate-700 sm:col-span-2"
        >
          <input
            v-model="acknowledgesHistory"
            class="mt-1 size-4 accent-rose-600"
            type="checkbox"
          />
          <span>
            {{
              $t(
                'Razumem, da se zaradi pravnih, varnostnih in revizijskih obveznosti del psevdonimizirane zgodovine ohrani.',
              )
            }}
          </span>
        </label>
        <button
          class="btn-primary !bg-rose-700 hover:!bg-rose-800 sm:col-span-2 sm:w-fit"
          type="submit"
          :disabled="busyAction !== null"
        >
          {{ $t(busyAction === 'erasure' ? 'Brisanje računa ...' : 'Trajno izbriši račun') }}
        </button>
      </form>
    </article>

    <div class="mt-7 border-t border-slate-100 pt-6">
      <div class="flex items-center justify-between gap-4">
        <h3 class="font-black text-slate-900">{{ $t('Zgodovina zahtev') }}</h3>
        <button v-if="loadError" class="btn-ghost !min-h-9" type="button" @click="loadRequests">
          {{ $t('Poskusi znova') }}
        </button>
      </div>
      <p v-if="isLoading" class="mt-3 text-sm text-slate-500" role="status">
        {{ $t('Nalaganje zgodovine ...') }}
      </p>
      <p v-else-if="loadError" class="mt-3 text-sm text-rose-700" role="alert">
        {{ loadError }}
      </p>
      <p v-else-if="requests.length === 0" class="mt-3 text-sm text-slate-500">
        {{ $t('Še ni zahtev za zasebnost.') }}
      </p>
      <ul v-else class="mt-3 divide-y divide-slate-100 rounded-2xl border border-slate-200">
        <li
          v-for="request in requests"
          :key="request.reference"
          class="flex flex-col gap-2 p-4 sm:flex-row sm:items-center sm:justify-between"
        >
          <div>
            <p class="text-sm font-extrabold text-slate-900">
              {{ $t(requestTypeLabels[request.type]) }}
            </p>
            <p class="mt-1 text-xs text-slate-500">
              {{ formatDateValue(request.requested_at, 'dateTime') }} ·
              {{ $t(outcomeLabels[request.outcome_code ?? ''] ?? 'Zahteva je zabeležena') }}
            </p>
          </div>
          <span
            class="w-fit rounded-full bg-slate-100 px-2.5 py-1 text-xs font-extrabold text-slate-700"
          >
            {{ $t(requestStatusLabels[request.status]) }}
          </span>
        </li>
      </ul>
    </div>
  </section>
</template>
