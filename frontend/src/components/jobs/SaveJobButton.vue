<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { storeToRefs } from 'pinia'
import { useRoute } from 'vue-router'
import { ApiError } from '@/api/client'
import { candidateDiscoveryApi } from '@/api/discovery'
import { useAuthStore } from '@/stores/auth'
import { translate } from '@/i18n'

const props = withDefaults(
  defineProps<{
    jobId: number
    jobSlug: string
    jobTitle: string
    saved?: boolean
    statusLoading?: boolean
    checkStatus?: boolean
    variant?: 'icon' | 'full'
  }>(),
  {
    saved: false,
    statusLoading: false,
    checkStatus: false,
    variant: 'icon',
  },
)

const emit = defineEmits<{
  'update:saved': [saved: boolean]
  error: [message: string]
}>()

const route = useRoute()
const auth = useAuthStore()
const { isAuthenticated, status, token, user } = storeToRefs(auth)
const localSaved = ref(props.saved)
const isChecking = ref(false)
const isSaving = ref(false)
const errorMessage = ref('')

const isResolvingSession = computed(
  () => status.value === 'loading' || (status.value === 'idle' && Boolean(token.value)),
)
const isCandidate = computed(() => isAuthenticated.value && user.value?.role === 'candidate')
const isBusy = computed(() => props.statusLoading || isChecking.value || isSaving.value)
const loginTarget = computed(() => ({ path: '/login', query: { redirect: route.fullPath } }))
const buttonLabel = computed(() =>
  translate(localSaved.value ? 'Odstrani {job} iz shranjenih' : 'Shrani {job}', {
    job: props.jobTitle,
  }),
)

watch(
  () => props.saved,
  (saved) => {
    if (!isSaving.value) localSaved.value = saved
  },
)

watch(
  [() => props.jobId, isCandidate, () => props.checkStatus],
  async () => {
    if (!props.checkStatus || !isCandidate.value) return
    isChecking.value = true
    errorMessage.value = ''
    try {
      const ids = await candidateDiscoveryApi.getSavedJobIds([props.jobId])
      localSaved.value = ids.includes(props.jobId)
      emit('update:saved', localSaved.value)
    } catch (error) {
      const message =
        error instanceof ApiError
          ? error.message
          : translate('Stanja shranjenega oglasa trenutno ni mogoče preveriti.')
      errorMessage.value = message
      emit('error', message)
    } finally {
      isChecking.value = false
    }
  },
  { immediate: true },
)

async function toggleSaved() {
  if (!isCandidate.value || isBusy.value) return

  const previous = localSaved.value
  const next = !previous
  localSaved.value = next
  errorMessage.value = ''
  isSaving.value = true
  emit('update:saved', next)

  try {
    if (next) await candidateDiscoveryApi.saveJob(props.jobSlug)
    else await candidateDiscoveryApi.unsaveJob(props.jobSlug)
  } catch (error) {
    localSaved.value = previous
    emit('update:saved', previous)
    const message =
      error instanceof ApiError ? error.message : translate('Oglasa trenutno ni mogoče posodobiti.')
    errorMessage.value = message
    emit('error', message)
  } finally {
    isSaving.value = false
  }
}
</script>

<template>
  <div :class="variant === 'full' ? 'w-full' : 'relative shrink-0'">
    <button
      v-if="isResolvingSession"
      class="btn-secondary"
      :class="variant === 'full' ? 'w-full' : '!size-11 !min-h-11 !p-0'"
      type="button"
      disabled
      :aria-label="$t('Preverjamo možnost shranjevanja')"
    >
      <span class="size-4 animate-spin rounded-full border-2 border-slate-200 border-t-brand-600" />
      <span v-if="variant === 'full'">{{ $t('Preverjamo ...') }}</span>
    </button>

    <RouterLink
      v-else-if="!isAuthenticated"
      class="btn-secondary"
      :class="variant === 'full' ? 'w-full' : '!size-11 !min-h-11 !p-0'"
      :to="loginTarget"
      :aria-label="$t('Prijavite se, da shranite {job}', { job: jobTitle })"
      :title="$t('Prijavite se za shranjevanje')"
    >
      <svg class="size-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
        <path
          d="M6.5 4.5h11v16L12 17l-5.5 3.5v-16Z"
          stroke="currentColor"
          stroke-width="1.8"
          stroke-linejoin="round"
        />
      </svg>
      <span v-if="variant === 'full'">{{ $t('Prijava za shranjevanje') }}</span>
    </RouterLink>

    <button
      v-else-if="user?.role !== 'candidate'"
      class="btn-secondary opacity-60"
      :class="variant === 'full' ? 'w-full' : '!size-11 !min-h-11 !p-0'"
      type="button"
      disabled
      :aria-label="$t('Shranjevanje oglasov je na voljo kandidatnim računom')"
      :title="$t('Na voljo kandidatnim računom')"
    >
      <svg class="size-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
        <path
          d="M6.5 4.5h11v16L12 17l-5.5 3.5v-16Z"
          stroke="currentColor"
          stroke-width="1.8"
          stroke-linejoin="round"
        />
      </svg>
      <span v-if="variant === 'full'">{{ $t('Samo za kandidate') }}</span>
    </button>

    <button
      v-else
      class="btn-secondary"
      :class="[
        variant === 'full' ? 'w-full' : '!size-11 !min-h-11 !p-0',
        localSaved ? '!border-brand-200 !bg-brand-50 !text-brand-700' : '',
      ]"
      type="button"
      :disabled="isBusy"
      :aria-label="buttonLabel"
      :aria-pressed="localSaved"
      :aria-busy="isBusy"
      :title="$t(localSaved ? 'Odstrani iz shranjenih' : 'Shrani oglas')"
      @click="toggleSaved"
    >
      <span
        v-if="isBusy"
        class="size-4 animate-spin rounded-full border-2 border-slate-200 border-t-brand-600"
      />
      <svg
        v-else
        class="size-5"
        viewBox="0 0 24 24"
        :fill="localSaved ? 'currentColor' : 'none'"
        aria-hidden="true"
      >
        <path
          d="M6.5 4.5h11v16L12 17l-5.5 3.5v-16Z"
          stroke="currentColor"
          stroke-width="1.8"
          stroke-linejoin="round"
        />
      </svg>
      <span v-if="variant === 'full'">
        {{ $t(isBusy ? 'Shranjujemo ...' : localSaved ? 'Shranjeno' : 'Shrani oglas') }}
      </span>
    </button>

    <p
      v-if="errorMessage"
      class="mt-2 text-xs text-rose-700"
      :class="variant === 'icon' ? 'sr-only' : ''"
      role="alert"
    >
      {{ errorMessage }}
    </p>
  </div>
</template>
