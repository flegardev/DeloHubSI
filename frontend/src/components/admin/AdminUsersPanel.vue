<script setup lang="ts">
import { onMounted, ref } from 'vue'
import StatusPanel from '@/components/StatusPanel.vue'
import { ApiError } from '@/api/client'
import { adminOperationsApi } from '@/api/operations'
import type { PaginationMeta } from '@/types/api'
import type { AdminManagedUser } from '@/types/operations'
import { formatDateValue, translate } from '@/i18n'

const users = ref<AdminManagedUser[]>([])
const pagination = ref<PaginationMeta | null>(null)
const search = ref('')
const role = ref('')
const suspensionFilter = ref<'' | 'active' | 'suspended'>('')
const isLoading = ref(true)
const loadError = ref('')
const operationError = ref('')
const successMessage = ref('')
const suspensionUserId = ref<number | null>(null)
const suspensionReason = ref('')
const busyUserId = ref<number | null>(null)

const roleLabels = {
  candidate: 'Kandidat',
  employer: 'Delodajalec',
  admin: 'Skrbnik',
} as const

async function loadUsers(page = 1) {
  isLoading.value = true
  loadError.value = ''
  try {
    const response = await adminOperationsApi.getUsers({
      search: search.value,
      ...(role.value ? { role: role.value } : {}),
      ...(suspensionFilter.value ? { suspended: suspensionFilter.value === 'suspended' } : {}),
      page,
    })
    users.value = response.data
    pagination.value = response.meta ?? null
  } catch (error) {
    loadError.value =
      error instanceof ApiError
        ? error.message
        : translate('Uporabnikov trenutno ni mogoče naložiti.')
  } finally {
    isLoading.value = false
  }
}

function openSuspension(user: AdminManagedUser) {
  suspensionUserId.value = user.id
  suspensionReason.value = ''
  operationError.value = ''
  successMessage.value = ''
}

async function suspendUser(user: AdminManagedUser) {
  if (suspensionReason.value.trim().length < 10) return
  if (
    !window.confirm(
      translate('Začasno onemogočim račun »{name}«? Vse aktivne seje bodo nemudoma preklicane.', {
        name: user.name,
      }),
    )
  ) {
    return
  }
  busyUserId.value = user.id
  operationError.value = ''
  successMessage.value = ''
  try {
    const updated = await adminOperationsApi.suspendUser(user.id, suspensionReason.value.trim())
    users.value = users.value.map((item) => (item.id === updated.id ? updated : item))
    suspensionUserId.value = null
    successMessage.value = translate('Račun uporabnika {name} je začasno onemogočen.', {
      name: updated.name,
    })
  } catch (error) {
    operationError.value =
      error instanceof ApiError
        ? error.message
        : translate('Računa trenutno ni mogoče začasno onemogočiti.')
  } finally {
    busyUserId.value = null
  }
}

async function restoreUser(user: AdminManagedUser) {
  if (!window.confirm(translate('Ponovno omogočim račun »{name}«?', { name: user.name }))) return
  busyUserId.value = user.id
  operationError.value = ''
  successMessage.value = ''
  try {
    const updated = await adminOperationsApi.restoreUser(user.id)
    users.value = users.value.map((item) => (item.id === updated.id ? updated : item))
    successMessage.value = translate('Račun uporabnika {name} je ponovno omogočen.', {
      name: updated.name,
    })
  } catch (error) {
    operationError.value =
      error instanceof ApiError
        ? error.message
        : translate('Računa trenutno ni mogoče ponovno omogočiti.')
  } finally {
    busyUserId.value = null
  }
}

onMounted(loadUsers)
</script>

<template>
  <section class="rounded-[1.75rem] border border-slate-200 bg-white p-5 shadow-card sm:p-7">
    <div>
      <span class="eyebrow">{{ $t('Uporabniški računi') }}</span>
      <h2 class="mt-2 text-2xl font-black tracking-[-0.035em] text-slate-900">
        {{ $t('Dostop in začasne omejitve') }}
      </h2>
    </div>

    <form
      class="mt-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-[minmax(220px,1fr)_180px_190px_auto]"
      @submit.prevent="loadUsers(1)"
    >
      <label>
        <span class="form-label">{{ $t('Ime ali e-pošta') }}</span>
        <input
          v-model="search"
          class="form-input"
          type="search"
          maxlength="120"
          :placeholder="$t('Poiščite uporabnika ...')"
        />
      </label>
      <label>
        <span class="form-label">{{ $t('Vloga') }}</span>
        <select v-model="role" class="form-input">
          <option value="">{{ $t('Vse vloge') }}</option>
          <option v-for="(label, value) in roleLabels" :key="value" :value="value">
            {{ $t(label) }}
          </option>
        </select>
      </label>
      <label>
        <span class="form-label">{{ $t('Dostop') }}</span>
        <select v-model="suspensionFilter" class="form-input">
          <option value="">{{ $t('Vsi računi') }}</option>
          <option value="active">{{ $t('Aktivni') }}</option>
          <option value="suspended">{{ $t('Začasno onemogočeni') }}</option>
        </select>
      </label>
      <button class="btn-primary self-end" type="submit" :disabled="isLoading">
        {{ $t('Išči') }}
      </button>
    </form>

    <div
      v-if="successMessage"
      class="mt-5 rounded-xl bg-emerald-50 p-3 text-sm text-emerald-800"
      role="status"
    >
      {{ successMessage }}
    </div>
    <div
      v-if="operationError"
      class="mt-5 rounded-xl bg-rose-50 p-3 text-sm text-rose-800"
      role="alert"
    >
      {{ operationError }}
    </div>

    <StatusPanel v-if="isLoading" class="mt-5" status="loading" />
    <StatusPanel
      v-else-if="loadError"
      class="mt-5"
      status="error"
      :title="$t('Uporabnikov ni mogoče naložiti')"
      :message="loadError"
      @retry="loadUsers()"
    />
    <div
      v-else-if="users.length === 0"
      class="mt-5 rounded-2xl border border-dashed border-slate-300 bg-slate-50 p-8 text-center"
      role="status"
    >
      <h3 class="font-black text-slate-900">{{ $t('Ni najdenih uporabnikov') }}</h3>
      <p class="mt-2 text-sm text-slate-500">{{ $t('Spremenite iskalne ali statusne filtre.') }}</p>
    </div>
    <div v-else class="mt-5 divide-y divide-slate-100 rounded-2xl border border-slate-200">
      <article v-for="account in users" :key="account.id" class="p-4 sm:p-5">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
          <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2">
              <h3 class="font-black text-slate-900">{{ account.name }}</h3>
              <span class="rounded-full bg-brand-50 px-2 py-1 text-xs font-bold text-brand-700">{{
                $t(roleLabels[account.role])
              }}</span>
              <span
                v-if="account.suspended_at"
                class="rounded-full bg-rose-50 px-2 py-1 text-xs font-bold text-rose-700"
                >{{ $t('Začasno onemogočen') }}</span
              >
              <span
                v-else
                class="rounded-full bg-emerald-50 px-2 py-1 text-xs font-bold text-emerald-700"
                >{{ $t('Aktiven') }}</span
              >
              <span
                v-if="account.anonymized_at"
                class="rounded-full bg-slate-100 px-2 py-1 text-xs font-bold text-slate-600"
                >{{ $t('Anonimiziran') }}</span
              >
            </div>
            <p class="mt-1 break-all text-sm text-slate-600">{{ account.email }}</p>
            <p class="mt-2 text-xs text-slate-400">
              {{ account.email_verified ? $t('E-pošta potrjena') : $t('E-pošta ni potrjena') }}
              <template v-if="account.created_at">
                ·
                {{
                  $t('Ustvarjen {date}', { date: formatDateValue(account.created_at, 'short') })
                }}</template
              >
            </p>
            <p
              v-if="account.suspension_reason"
              class="mt-3 rounded-xl bg-rose-50 p-3 text-xs leading-5 text-rose-800"
            >
              <strong>{{ $t('Razlog omejitve:') }}</strong> {{ account.suspension_reason }}
            </p>
          </div>
          <button
            v-if="account.role !== 'admin' && !account.anonymized_at && !account.suspended_at"
            class="btn-secondary shrink-0 !border-rose-200 !text-rose-700"
            type="button"
            :disabled="busyUserId === account.id"
            :aria-expanded="suspensionUserId === account.id"
            @click="openSuspension(account)"
          >
            {{ $t('Onemogoči račun') }}
          </button>
          <button
            v-else-if="account.suspended_at"
            class="btn-secondary shrink-0"
            type="button"
            :disabled="busyUserId === account.id"
            @click="restoreUser(account)"
          >
            {{ $t(busyUserId === account.id ? 'Omogočamo ...' : 'Ponovno omogoči') }}
          </button>
        </div>
        <form
          v-if="suspensionUserId === account.id"
          class="mt-4 rounded-xl bg-slate-50 p-4"
          @submit.prevent="suspendUser(account)"
        >
          <label>
            <span class="form-label">{{ $t('Razlog začasne onemogočitve') }}</span>
            <textarea
              v-model="suspensionReason"
              class="form-input min-h-24 resize-y"
              required
              minlength="10"
              maxlength="1000"
              :placeholder="$t('Navedite preverljiv razlog in povezavo z revizijsko sledjo ...')"
            />
          </label>
          <div class="mt-3 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            <button
              class="btn-ghost"
              type="button"
              :disabled="busyUserId === account.id"
              @click="suspensionUserId = null"
            >
              {{ $t('Prekliči') }}
            </button>
            <button
              class="btn-primary !bg-rose-700 hover:!bg-rose-800"
              type="submit"
              :disabled="busyUserId === account.id || suspensionReason.trim().length < 10"
            >
              {{ $t(busyUserId === account.id ? 'Onemogočamo ...' : 'Potrdi onemogočitev') }}
            </button>
          </div>
        </form>
      </article>
    </div>

    <nav
      v-if="pagination && pagination.last_page > 1"
      class="mt-5 flex items-center justify-between gap-3"
      :aria-label="$t('Strani uporabnikov')"
    >
      <button
        class="btn-secondary"
        type="button"
        :disabled="isLoading || pagination.current_page <= 1"
        @click="loadUsers(pagination.current_page - 1)"
      >
        {{ $t('← Prejšnja') }}
      </button>
      <span class="text-xs font-bold text-slate-500">{{
        $t('Stran {current} od {last}', {
          current: pagination.current_page,
          last: pagination.last_page,
        })
      }}</span>
      <button
        class="btn-secondary"
        type="button"
        :disabled="isLoading || pagination.current_page >= pagination.last_page"
        @click="loadUsers(pagination.current_page + 1)"
      >
        {{ $t('Naslednja →') }}
      </button>
    </nav>
  </section>
</template>
