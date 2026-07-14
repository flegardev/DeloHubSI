<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { ApiError } from '@/api/client'
import { employerTeamApi } from '@/api/employer'
import type {
  CompanyInvitation,
  CompanyInvitationStatus,
  CompanyTeam,
  EmployerCompany,
} from '@/types/employer'
import { formatDateValue, translate } from '@/i18n'

const props = defineProps<{ companies: EmployerCompany[] }>()

const selectedCompanyId = ref<number | null>(null)
const team = ref<CompanyTeam | null>(null)
const isLoading = ref(false)
const loadError = ref('')
const operationError = ref('')
const successMessage = ref('')
const inviteEmail = ref('')
const inviteEmailError = ref('')
const pendingInviteCompanyIds = ref<number[]>([])
const pendingRevocationKeys = ref<string[]>([])
let requestVersion = 0

const canManageTeam = computed(() => team.value?.can_manage_team === true)
const canInvite = computed(() => team.value?.can_invite === true)
const isInviting = computed(
  () =>
    selectedCompanyId.value !== null &&
    pendingInviteCompanyIds.value.includes(selectedCompanyId.value),
)
const isRevoking = computed(() => {
  const companyId = selectedCompanyId.value
  return (
    companyId !== null && pendingRevocationKeys.value.some((key) => key.startsWith(`${companyId}:`))
  )
})
const isTeamMutating = computed(() => isInviting.value || isRevoking.value)

const invitationStatusLabels: Record<CompanyInvitationStatus, string> = {
  pending: 'Čaka na sprejem',
  accepted: 'Sprejeto',
  revoked: 'Preklicano',
  expired: 'Poteklo',
}

const invitationStatusClasses: Record<CompanyInvitationStatus, string> = {
  pending: 'bg-amber-50 text-amber-800',
  accepted: 'bg-emerald-50 text-emerald-700',
  revoked: 'bg-slate-100 text-slate-600',
  expired: 'bg-rose-50 text-rose-700',
}

function messageFrom(error: unknown, fallback: string): string {
  return error instanceof ApiError ? error.message : fallback
}

function formatDate(value: string): string {
  return formatDateValue(value, 'dateTime')
}

function clearOperationFeedback() {
  operationError.value = ''
  successMessage.value = ''
  inviteEmailError.value = ''
}

function mutationIsCurrent(
  companyId: number,
  version: number,
  initiatingTeam: CompanyTeam,
): boolean {
  return (
    selectedCompanyId.value === companyId &&
    requestVersion === version &&
    team.value === initiatingTeam
  )
}

function revocationKey(companyId: number, invitationId: number): string {
  return `${companyId}:${invitationId}`
}

function isInvitationBusy(invitationId: number): boolean {
  const companyId = selectedCompanyId.value
  return (
    companyId !== null &&
    pendingRevocationKeys.value.includes(revocationKey(companyId, invitationId))
  )
}

async function loadTeam() {
  const companyId = selectedCompanyId.value
  const version = ++requestVersion
  team.value = null
  loadError.value = ''
  clearOperationFeedback()

  if (companyId === null) {
    isLoading.value = false
    return
  }

  isLoading.value = true
  try {
    const response = await employerTeamApi.getTeam(companyId)
    if (version === requestVersion) team.value = response
  } catch (error) {
    if (version === requestVersion) {
      loadError.value = messageFrom(error, translate('Ekipe podjetja trenutno ni mogoče naložiti.'))
    }
  } finally {
    if (version === requestVersion) isLoading.value = false
  }
}

async function inviteMember() {
  const companyId = selectedCompanyId.value
  const email = inviteEmail.value.trim().toLowerCase()
  const version = requestVersion
  const initiatingTeam = team.value
  clearOperationFeedback()

  if (companyId === null || !canInvite.value || initiatingTeam === null || isTeamMutating.value) {
    return
  }
  if (!email) {
    inviteEmailError.value = translate('Vnesite e-poštni naslov sodelavca.')
    return
  }

  pendingInviteCompanyIds.value = [...pendingInviteCompanyIds.value, companyId]
  try {
    const invitation = await employerTeamApi.invite(companyId, email)
    if (!mutationIsCurrent(companyId, version, initiatingTeam)) return

    initiatingTeam.invitations = [
      invitation,
      ...initiatingTeam.invitations.filter((item) => item.id !== invitation.id),
    ]
    inviteEmail.value = ''
    successMessage.value = translate('Povabilo za {email} je poslano.', {
      email: invitation.email,
    })
  } catch (error) {
    if (!mutationIsCurrent(companyId, version, initiatingTeam)) return

    if (error instanceof ApiError && error.errors.email?.[0]) {
      inviteEmailError.value = error.errors.email[0]
    }
    operationError.value = messageFrom(error, translate('Povabila trenutno ni mogoče poslati.'))
  } finally {
    pendingInviteCompanyIds.value = pendingInviteCompanyIds.value.filter(
      (pendingCompanyId) => pendingCompanyId !== companyId,
    )
  }
}

async function revokeInvitation(invitation: CompanyInvitation) {
  const companyId = selectedCompanyId.value
  const version = requestVersion
  const initiatingTeam = team.value
  if (
    companyId === null ||
    !canManageTeam.value ||
    initiatingTeam === null ||
    isTeamMutating.value ||
    !window.confirm(translate('Prekličem povabilo za {email}?', { email: invitation.email }))
  ) {
    return
  }

  clearOperationFeedback()
  if (!initiatingTeam.invitations.some((item) => item.id === invitation.id)) return

  const pendingKey = revocationKey(companyId, invitation.id)
  pendingRevocationKeys.value = [...pendingRevocationKeys.value, pendingKey]
  let revocationCompleted = false
  try {
    await employerTeamApi.revokeInvitation(companyId, invitation.id)
    revocationCompleted = true
    const refreshedTeam = await employerTeamApi.getTeam(companyId)
    if (!mutationIsCurrent(companyId, version, initiatingTeam)) return

    team.value = refreshedTeam
    const refreshedInvitation = refreshedTeam.invitations.find((item) => item.id === invitation.id)
    if (refreshedInvitation?.status === 'revoked') {
      successMessage.value = translate('Povabilo za {email} je preklicano.', {
        email: invitation.email,
      })
    } else if (refreshedInvitation?.status === 'expired') {
      successMessage.value = translate(
        'Povabilo za {email} je medtem poteklo. Stanje je osveženo.',
        { email: invitation.email },
      )
    } else {
      successMessage.value = translate('Stanje povabila za {email} je osveženo.', {
        email: invitation.email,
      })
    }
  } catch (error) {
    if (!mutationIsCurrent(companyId, version, initiatingTeam)) return

    const revocationError = messageFrom(error, translate('Povabila trenutno ni mogoče preklicati.'))
    if (!revocationCompleted && error instanceof ApiError && error.status === 422) {
      try {
        const refreshedTeam = await employerTeamApi.getTeam(companyId)
        if (!mutationIsCurrent(companyId, version, initiatingTeam)) return

        team.value = refreshedTeam
        operationError.value = revocationError
      } catch (refreshError) {
        if (mutationIsCurrent(companyId, version, initiatingTeam)) {
          operationError.value = `${revocationError} ${messageFrom(
            refreshError,
            translate('Stanja ekipe ni mogoče osvežiti.'),
          )}`
        }
      }
    } else {
      operationError.value = revocationCompleted
        ? translate('Zahteva je bila obdelana, vendar stanja ekipe ni mogoče osvežiti. {detail}', {
            detail: messageFrom(error, translate('Poskusite znova naložiti ekipo.')),
          })
        : revocationError
    }
  } finally {
    pendingRevocationKeys.value = pendingRevocationKeys.value.filter((key) => key !== pendingKey)
  }
}

watch(
  () => props.companies.map((company) => company.id).join(','),
  () => {
    if (!props.companies.some((company) => company.id === selectedCompanyId.value)) {
      selectedCompanyId.value = props.companies[0]?.id ?? null
    }
  },
  { immediate: true },
)

watch(
  selectedCompanyId,
  () => {
    inviteEmail.value = ''
    void loadTeam()
  },
  { immediate: true },
)
</script>

<template>
  <section class="mt-6 rounded-[1.75rem] border border-slate-200 bg-white p-6 shadow-card sm:p-8">
    <div class="flex flex-col gap-5 sm:flex-row sm:items-end sm:justify-between">
      <div>
        <span class="eyebrow">{{ $t('Ekipa podjetja') }}</span>
        <h2 class="mt-2 text-2xl font-black tracking-[-0.035em] text-slate-900">
          {{ $t('Dostopi in povabila') }}
        </h2>
        <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-500">
          {{
            $t(
              'Lastnik upravlja povabila. Upravljavci lahko ekipo pregledajo, ne morejo pa spreminjati dostopov.',
            )
          }}
        </p>
      </div>

      <label v-if="companies.length" class="w-full sm:max-w-xs">
        <span class="form-label">{{ $t('Podjetje') }}</span>
        <select v-model.number="selectedCompanyId" class="form-input">
          <option v-for="company in companies" :key="company.id" :value="company.id">
            {{ company.name }}
          </option>
        </select>
      </label>
    </div>

    <div
      v-if="companies.length === 0"
      class="mt-6 rounded-2xl border border-dashed border-slate-300 bg-slate-50 p-6 text-sm text-slate-600"
      role="status"
    >
      {{ $t('Najprej ustvarite podjetje, nato boste lahko uredili njegovo ekipo.') }}
    </div>

    <div v-else-if="isLoading" class="mt-6 grid gap-3 sm:grid-cols-2" aria-busy="true">
      <span class="sr-only">{{ $t('Nalaganje ekipe') }}</span>
      <div v-for="index in 2" :key="index" class="h-24 animate-pulse rounded-2xl bg-slate-100" />
    </div>

    <div
      v-else-if="loadError"
      class="mt-6 rounded-2xl border border-rose-200 bg-rose-50 p-5 text-sm text-rose-800"
      role="alert"
    >
      <strong class="font-extrabold">{{ $t('Ekipe ni mogoče naložiti.') }}</strong>
      <span class="mt-1 block">{{ loadError }}</span>
      <button class="btn-secondary mt-4" type="button" @click="loadTeam">
        {{ $t('Poskusi znova') }}
      </button>
    </div>

    <template v-else-if="team">
      <div
        v-if="successMessage"
        class="mt-6 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-semibold text-emerald-800"
        role="status"
      >
        {{ successMessage }}
      </div>
      <div
        v-if="operationError"
        class="mt-6 rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800"
        role="alert"
      >
        {{ operationError }}
      </div>

      <div class="mt-6 grid gap-6 xl:grid-cols-[minmax(0,1fr)_minmax(20rem,0.8fr)]">
        <div>
          <h3 class="text-sm font-black text-slate-900">{{ $t('Člani') }}</h3>
          <div
            v-if="team.members.length === 0"
            class="mt-3 rounded-2xl border border-dashed border-slate-300 bg-slate-50 p-5 text-sm text-slate-500"
            role="status"
          >
            {{ $t('Podjetje še nima prikazanih članov.') }}
          </div>
          <ul v-else class="mt-3 divide-y divide-slate-100 rounded-2xl border border-slate-200">
            <li
              v-for="member in team.members"
              :key="member.id"
              class="flex flex-col gap-2 p-4 sm:flex-row sm:items-center sm:justify-between"
            >
              <div class="min-w-0">
                <p class="truncate text-sm font-extrabold text-slate-900">{{ member.name }}</p>
                <p class="truncate text-xs text-slate-500">{{ member.email }}</p>
              </div>
              <div class="sm:text-right">
                <span
                  class="rounded-full bg-brand-50 px-2.5 py-1 text-xs font-extrabold text-brand-700"
                >
                  {{ $t(member.role === 'owner' ? 'Lastnik' : 'Upravljavec') }}
                </span>
                <p class="mt-1 text-[0.7rem] text-slate-400">
                  {{ $t('Član od {date}', { date: formatDate(member.joined_at) }) }}
                </p>
              </div>
            </li>
          </ul>
        </div>

        <div>
          <h3 class="text-sm font-black text-slate-900">{{ $t('Povabila') }}</h3>
          <form
            v-if="canInvite"
            class="mt-3 rounded-2xl border border-brand-100 bg-brand-50/40 p-4"
            @submit.prevent="inviteMember"
          >
            <label class="form-label" for="team-invite-email">{{ $t('Povabite sodelavca') }}</label>
            <div class="flex flex-col gap-2 sm:flex-row">
              <input
                id="team-invite-email"
                v-model="inviteEmail"
                class="form-input"
                type="email"
                autocomplete="email"
                :placeholder="$t('sodelavec@podjetje.si')"
                :disabled="isTeamMutating"
                :aria-invalid="Boolean(inviteEmailError)"
                :aria-describedby="
                  inviteEmailError ? 'team-invite-email-error' : 'team-invite-email-help'
                "
                required
              />
              <button class="btn-primary shrink-0" type="submit" :disabled="isTeamMutating">
                {{
                  $t(
                    isInviting
                      ? 'Pošiljanje ...'
                      : isRevoking
                        ? 'Počakajte ...'
                        : 'Pošlji povabilo',
                  )
                }}
              </button>
            </div>
            <p
              v-if="inviteEmailError"
              id="team-invite-email-error"
              class="mt-2 text-xs font-semibold text-rose-600"
            >
              {{ inviteEmailError }}
            </p>
            <p v-else id="team-invite-email-help" class="mt-2 text-xs leading-5 text-slate-500">
              {{
                $t(
                  'Povabljeni član dobi vlogo upravljavca: ureja lahko oglase podjetja ter vidi prijave, življenjepise kandidatov in interne zapiske. Lastništva ni mogoče prenesti tukaj.',
                )
              }}
            </p>
          </form>
          <div
            v-else-if="canManageTeam"
            class="mt-3 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm leading-6 text-amber-900"
            role="note"
          >
            {{
              $t(
                'Za nova povabila morata biti potrjena podjetje in e-poštni naslov lastnika. Obstoječa čakajoča povabila lahko še vedno prekličete.',
              )
            }}
          </div>
          <div
            v-else
            class="mt-3 rounded-2xl border border-slate-200 bg-slate-50 p-4 text-sm leading-6 text-slate-600"
            role="note"
          >
            {{
              $t(
                'Ta pogled ekipe je samo za branje. Kot upravljavec lahko urejate oglase podjetja ter vidite prijave, življenjepise kandidatov in interne zapiske. Nova povabila in preklice lahko ureja le lastnik podjetja.',
              )
            }}
          </div>

          <div
            v-if="team.invitations.length === 0"
            class="mt-3 rounded-2xl border border-dashed border-slate-300 p-5 text-sm text-slate-500"
            role="status"
          >
            {{ $t('Ni odprtih ali preteklih povabil.') }}
          </div>
          <ul v-else class="mt-3 space-y-2">
            <li
              v-for="invitation in team.invitations"
              :key="invitation.id"
              class="rounded-2xl border border-slate-200 p-4"
            >
              <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                  <p class="truncate text-sm font-extrabold text-slate-900">
                    {{ invitation.email }}
                  </p>
                  <p class="mt-1 text-xs text-slate-500">
                    {{ $t('Velja do {date}', { date: formatDate(invitation.expires_at) }) }}
                  </p>
                </div>
                <span
                  class="rounded-full px-2.5 py-1 text-xs font-extrabold"
                  :class="invitationStatusClasses[invitation.status]"
                >
                  {{ $t(invitationStatusLabels[invitation.status]) }}
                </span>
              </div>
              <button
                v-if="canManageTeam && invitation.status === 'pending'"
                class="mt-3 text-xs font-extrabold text-rose-700 hover:text-rose-800 disabled:opacity-60"
                type="button"
                :disabled="isTeamMutating"
                @click="revokeInvitation(invitation)"
              >
                {{
                  $t(isInvitationBusy(invitation.id) ? 'Preklicevanje ...' : 'Prekliči povabilo')
                }}
              </button>
            </li>
          </ul>
        </div>
      </div>
    </template>
  </section>
</template>
