<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue'
import { storeToRefs } from 'pinia'
import { ApiError } from '@/api/client'
import { applicationMessagesApi } from '@/api/operations'
import { useAuthStore } from '@/stores/auth'
import type { ApplicationStatus } from '@/types/applications'
import type { PaginationMeta } from '@/types/api'
import type { ApplicationMessage } from '@/types/operations'
import { activeApplicationStatuses, formatApplicationDate } from '@/utils/applications'
import { translate } from '@/i18n'

const props = withDefaults(
  defineProps<{
    applicationId: number
    status: ApplicationStatus
    readOnly?: boolean
  }>(),
  { readOnly: false },
)

const auth = useAuthStore()
const { user } = storeToRefs(auth)
const messages = ref<ApplicationMessage[]>([])
const pagination = ref<PaginationMeta | null>(null)
const isLoading = ref(true)
const isSending = ref(false)
const loadError = ref('')
const sendError = ref('')
const fieldError = ref('')
const body = ref('')
const announcement = ref('')
const thread = ref<HTMLElement | null>(null)

const canSend = computed(() => !props.readOnly && activeApplicationStatuses.includes(props.status))

function isMine(message: ApplicationMessage): boolean {
  return message.sender.id === user.value?.id
}

function senderLabel(message: ApplicationMessage): string {
  if (isMine(message)) return translate('Vi')
  if (message.sender.role === 'candidate') return translate('Kandidat')
  if (message.sender.role === 'employer') return translate('Delodajalec')
  if (message.sender.role === 'admin') return translate('Skrbnik')
  return message.sender.name
}

async function scrollToLatest() {
  await nextTick()
  if (thread.value) thread.value.scrollTop = thread.value.scrollHeight
}

async function loadMessages(page = 1) {
  isLoading.value = true
  loadError.value = ''
  try {
    const response = await applicationMessagesApi.get(props.applicationId, page)
    messages.value = response.data
    pagination.value = response.meta ?? null
    await scrollToLatest()
  } catch (error) {
    loadError.value =
      error instanceof ApiError ? error.message : translate('Pogovora trenutno ni mogoče naložiti.')
  } finally {
    isLoading.value = false
  }
}

async function sendMessage() {
  const messageBody = body.value.trim()
  if (!messageBody || !canSend.value || isSending.value) return
  isSending.value = true
  sendError.value = ''
  fieldError.value = ''
  announcement.value = ''
  try {
    const message = await applicationMessagesApi.send(props.applicationId, messageBody)
    messages.value.push(message)
    body.value = ''
    announcement.value = translate('Sporočilo je poslano.')
    await scrollToLatest()
  } catch (error) {
    sendError.value =
      error instanceof ApiError ? error.message : translate('Sporočila trenutno ni mogoče poslati.')
    if (error instanceof ApiError) fieldError.value = error.errors.body?.[0] ?? ''
  } finally {
    isSending.value = false
  }
}

watch(
  () => props.applicationId,
  () => void loadMessages(),
  { immediate: true },
)
</script>

<template>
  <section class="rounded-2xl border border-slate-200 bg-white p-5 sm:p-6">
    <div class="flex flex-wrap items-start justify-between gap-3">
      <div>
        <h3 class="font-black text-slate-900">{{ $t('Pogovor o prijavi') }}</h3>
        <p class="mt-1 text-xs leading-5 text-slate-500">
          {{ $t('Sporočila so vidna kandidatu in pooblaščeni ekipi podjetja.') }}
        </p>
      </div>
      <span
        v-if="!canSend"
        class="rounded-full bg-slate-100 px-3 py-1 text-xs font-bold text-slate-600"
      >
        {{ $t(readOnly ? 'Samo za branje' : 'Pogovor je zaključen') }}
      </span>
    </div>

    <p class="sr-only" aria-live="polite">{{ announcement }}</p>

    <div
      v-if="isLoading"
      class="mt-5 rounded-xl bg-slate-50 p-5 text-center text-sm font-semibold text-slate-500"
      role="status"
      aria-busy="true"
    >
      {{ $t('Nalagamo pogovor ...') }}
    </div>
    <div
      v-else-if="loadError"
      class="mt-5 rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800"
      role="alert"
    >
      <p>{{ loadError }}</p>
      <button class="mt-2 font-black underline" type="button" @click="loadMessages()">
        {{ $t('Poskusi znova') }}
      </button>
    </div>
    <div
      v-else
      ref="thread"
      class="mt-5 max-h-96 space-y-3 overflow-y-auto rounded-xl bg-slate-50 p-3 sm:p-4"
      :aria-label="$t('Sporočila v prijavi')"
      role="log"
      aria-live="polite"
    >
      <p v-if="messages.length === 0" class="py-8 text-center text-sm text-slate-500" role="status">
        {{ $t('Pogovor je še prazen. Pošljite prvo sporočilo.') }}
      </p>
      <article
        v-for="message in messages"
        :key="message.id"
        class="flex"
        :class="isMine(message) ? 'justify-end' : 'justify-start'"
      >
        <div
          class="max-w-[88%] rounded-2xl px-4 py-3 text-sm shadow-sm sm:max-w-[75%]"
          :class="
            isMine(message)
              ? 'rounded-br-md bg-brand-700 text-white'
              : 'rounded-bl-md border border-slate-200 bg-white text-slate-700'
          "
        >
          <p
            class="text-xs font-extrabold"
            :class="isMine(message) ? 'text-brand-100' : 'text-slate-500'"
          >
            {{ senderLabel(message) }} · {{ message.sender.name }}
          </p>
          <p class="mt-1 whitespace-pre-line break-words leading-6">{{ message.body }}</p>
          <p
            v-if="message.created_at"
            class="mt-1 text-[0.68rem]"
            :class="isMine(message) ? 'text-brand-100' : 'text-slate-400'"
          >
            {{ formatApplicationDate(message.created_at) }}
          </p>
        </div>
      </article>
    </div>

    <nav
      v-if="pagination && pagination.last_page > 1"
      class="mt-3 flex items-center justify-between gap-3"
      :aria-label="$t('Strani pogovora')"
    >
      <button
        class="btn-ghost !min-h-9"
        type="button"
        :disabled="isLoading || pagination.current_page <= 1"
        @click="loadMessages(pagination.current_page - 1)"
      >
        {{ $t('← Prejšnja') }}
      </button>
      <span class="text-xs font-bold text-slate-400">
        {{
          $t('Stran {current} od {last}', {
            current: pagination.current_page,
            last: pagination.last_page,
          })
        }}
      </span>
      <button
        class="btn-ghost !min-h-9"
        type="button"
        :disabled="isLoading || pagination.current_page >= pagination.last_page"
        @click="loadMessages(pagination.current_page + 1)"
      >
        {{ $t('Naslednja →') }}
      </button>
    </nav>

    <form v-if="canSend" class="mt-4" @submit.prevent="sendMessage">
      <label class="form-label" :for="'application-message-' + applicationId">
        {{ $t('Novo sporočilo') }}
      </label>
      <textarea
        :id="'application-message-' + applicationId"
        v-model="body"
        class="form-input min-h-24 resize-y"
        required
        minlength="1"
        maxlength="2000"
        :aria-invalid="Boolean(fieldError)"
        :placeholder="$t('Napišite jasno sporočilo o naslednjem koraku ...')"
      />
      <p v-if="fieldError" class="mt-1 text-xs text-rose-700">{{ fieldError }}</p>
      <p v-if="sendError" class="mt-2 text-sm text-rose-700" role="alert">{{ sendError }}</p>
      <div class="mt-3 flex items-center justify-between gap-3">
        <span class="text-xs text-slate-400">
          {{ $t('Največ {count} znakov', { count: 2000 }) }}
        </span>
        <button class="btn-primary" type="submit" :disabled="isSending || !body.trim()">
          {{ $t(isSending ? 'Pošiljamo ...' : 'Pošlji sporočilo') }}
        </button>
      </div>
    </form>
    <p v-else class="mt-4 text-xs leading-5 text-slate-500">
      {{
        $t(
          readOnly
            ? 'Zaradi omejitve obdelave novih sporočil ni mogoče poslati.'
            : 'Nova sporočila so omogočena samo pri aktivnih prijavah.',
        )
      }}
    </p>
  </section>
</template>
