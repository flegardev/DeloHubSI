<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { storeToRefs } from 'pinia'
import { useRoute } from 'vue-router'
import { ApiError } from '@/api/client'
import { candidateDiscoveryApi } from '@/api/discovery'
import { useAuthStore } from '@/stores/auth'
import type { JobAlertPayload } from '@/types/discovery'
import { translate } from '@/i18n'

const props = defineProps<{
  payload: Omit<JobAlertPayload, 'frequency' | 'is_active'>
  criteriaLoading?: boolean
  criteriaError?: string
}>()

const route = useRoute()
const auth = useAuthStore()
const { isAuthenticated, status, token, user } = storeToRefs(auth)
const isCreating = ref(false)
const errorMessage = ref('')
const successMessage = ref('')
const createdSignature = ref('')

const isResolvingSession = computed(
  () => status.value === 'loading' || (status.value === 'idle' && Boolean(token.value)),
)
const loginTarget = computed(() => ({ path: '/login', query: { redirect: route.fullPath } }))
const payloadSignature = computed(() => JSON.stringify(props.payload))
const sessionSignature = computed(() => `${status.value}:${user.value?.id ?? 'guest'}`)
const isCreatedForCurrentFilters = computed(() => createdSignature.value === payloadSignature.value)

watch([payloadSignature, sessionSignature], () => {
  createdSignature.value = ''
  errorMessage.value = ''
  successMessage.value = ''
})

async function createAlert() {
  if (
    user.value?.role !== 'candidate' ||
    !user.value.email_verified ||
    isCreating.value ||
    props.criteriaLoading ||
    props.criteriaError ||
    isCreatedForCurrentFilters.value
  )
    return
  const requestPayload = { ...props.payload }
  const requestSignature = payloadSignature.value
  isCreating.value = true
  errorMessage.value = ''
  successMessage.value = ''
  try {
    await candidateDiscoveryApi.createJobAlert({
      ...requestPayload,
      frequency: 'daily',
      is_active: true,
    })
    createdSignature.value = requestSignature
    if (payloadSignature.value === requestSignature) {
      successMessage.value = translate('Dnevno opozorilo je ustvarjeno.')
    }
  } catch (error) {
    errorMessage.value =
      error instanceof ApiError
        ? error.message
        : translate('Opozorila trenutno ni mogoče ustvariti.')
  } finally {
    isCreating.value = false
  }
}
</script>

<template>
  <div class="w-full sm:w-auto sm:max-w-sm sm:text-right">
    <button v-if="isResolvingSession" class="btn-secondary w-full sm:w-auto" type="button" disabled>
      {{ $t('Preverjamo račun ...') }}
    </button>
    <RouterLink
      v-else-if="!isAuthenticated"
      class="btn-secondary w-full sm:w-auto"
      :to="loginTarget"
    >
      {{ $t('Prijava za dnevna opozorila') }}
    </RouterLink>
    <button
      v-else-if="criteriaLoading && user?.role === 'candidate'"
      class="btn-secondary w-full sm:w-auto"
      type="button"
      disabled
    >
      {{ $t('Pripravljamo filtre ...') }}
    </button>
    <button
      v-else-if="criteriaError && user?.role === 'candidate'"
      class="btn-secondary w-full opacity-70 sm:w-auto"
      type="button"
      disabled
    >
      {{ $t('Opozorilo trenutno ni na voljo') }}
    </button>
    <button
      v-else-if="user?.role !== 'candidate'"
      class="btn-secondary w-full opacity-60 sm:w-auto"
      type="button"
      disabled
      :title="$t('Opozorila so na voljo kandidatnim računom')"
    >
      {{ $t('Opozorila samo za kandidate') }}
    </button>
    <button
      v-else-if="!user.email_verified"
      class="btn-secondary w-full opacity-70 sm:w-auto"
      type="button"
      disabled
    >
      {{ $t('Najprej potrdite e-pošto') }}
    </button>
    <button
      v-else
      class="btn-secondary w-full sm:w-auto"
      type="button"
      :disabled="isCreating || isCreatedForCurrentFilters"
      @click="createAlert"
    >
      <svg class="size-4" viewBox="0 0 20 20" fill="none" aria-hidden="true">
        <path
          d="M5 8a5 5 0 0 1 10 0c0 5 2 5 2 6H3c0-1 2-1 2-6Zm3 8h4"
          stroke="currentColor"
          stroke-width="1.5"
          stroke-linecap="round"
          stroke-linejoin="round"
        />
      </svg>
      {{
        $t(
          isCreating
            ? 'Ustvarjamo ...'
            : isCreatedForCurrentFilters
              ? 'Dnevno opozorilo ustvarjeno'
              : 'Dnevno opozorilo za ta izbor',
        )
      }}
    </button>

    <p v-if="successMessage" class="mt-2 text-xs font-bold text-emerald-700" role="status">
      {{ successMessage }}
    </p>
    <p v-if="errorMessage" class="mt-2 text-xs font-semibold text-rose-700" role="alert">
      {{ errorMessage }}
    </p>
    <p
      v-if="criteriaError && user?.role === 'candidate'"
      class="mt-2 text-xs font-semibold text-rose-700"
      role="alert"
    >
      {{ criteriaError }}
    </p>
  </div>
</template>
