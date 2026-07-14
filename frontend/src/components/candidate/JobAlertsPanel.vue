<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import StatusPanel from '@/components/StatusPanel.vue'
import { ApiError } from '@/api/client'
import { candidateDiscoveryApi } from '@/api/discovery'
import { jobsApi } from '@/api/jobs'
import type { JobAlert, JobAlertPayload } from '@/types/discovery'
import type { TaxonomyItem } from '@/types/jobs'
import { formatDateValue, formatNumberValue, translate } from '@/i18n'

const props = defineProps<{ emailVerified: boolean }>()

const alerts = ref<JobAlert[]>([])
const categories = ref<TaxonomyItem[]>([])
const locations = ref<TaxonomyItem[]>([])
const isLoading = ref(true)
const loadError = ref('')
const taxonomyError = ref('')
const operationError = ref('')
const successMessage = ref('')
const editingId = ref<number | null>(null)
const isFormOpen = ref(false)
const busyId = ref<number | 'form' | null>(null)

const form = reactive<JobAlertPayload>({
  name: '',
  keywords: null,
  job_type: null,
  workplace: null,
  category_id: null,
  location_id: null,
  frequency: 'daily',
  is_active: true,
})

const workplaceLabels = {
  remote: 'Na daljavo',
  hybrid: 'Hibridno',
  on_site: 'Na lokaciji',
} as const

function resetForm() {
  Object.assign(form, {
    name: '',
    keywords: null,
    job_type: null,
    workplace: null,
    category_id: null,
    location_id: null,
    frequency: 'daily',
    is_active: true,
  } satisfies JobAlertPayload)
  editingId.value = null
  operationError.value = ''
}

function startCreate() {
  if (!props.emailVerified) return
  resetForm()
  isFormOpen.value = true
}

function startEdit(alert: JobAlert) {
  Object.assign(form, {
    name: alert.name,
    keywords: alert.keywords,
    job_type: alert.job_type,
    workplace: alert.workplace,
    category_id: alert.category_id,
    location_id: alert.location_id,
    frequency: alert.frequency,
    is_active: alert.is_active,
  } satisfies JobAlertPayload)
  editingId.value = alert.id
  isFormOpen.value = true
  operationError.value = ''
  successMessage.value = ''
}

function closeForm() {
  isFormOpen.value = false
  resetForm()
}

function formatDate(value: string | null): string {
  return value ? formatDateValue(value, 'short') : translate('še ni bilo poslano')
}

function alertCriteria(alert: JobAlert): string[] {
  const categoryName =
    alert.category?.name ?? categories.value.find((item) => item.id === alert.category_id)?.name
  const locationName =
    alert.location?.name ?? locations.value.find((item) => item.id === alert.location_id)?.name

  return [
    translate(
      alert.job_type === 'student'
        ? 'Študentsko delo'
        : alert.job_type === 'career'
          ? 'Karierna zaposlitev'
          : 'Vse vrste dela',
    ),
    alert.keywords ? `»${alert.keywords}«` : null,
    locationName ?? null,
    categoryName ?? null,
    alert.workplace ? translate(workplaceLabels[alert.workplace]) : null,
  ].filter((value): value is string => Boolean(value))
}

async function loadAlerts() {
  isLoading.value = true
  loadError.value = ''
  taxonomyError.value = ''
  const [alertResult, categoryResult, locationResult] = await Promise.allSettled([
    candidateDiscoveryApi.getJobAlerts(),
    jobsApi.getCategories(),
    jobsApi.getLocations(),
  ])

  if (alertResult.status === 'fulfilled') alerts.value = alertResult.value
  else {
    alerts.value = []
    loadError.value =
      alertResult.reason instanceof ApiError
        ? alertResult.reason.message
        : translate('Opozoril trenutno ni mogoče naložiti.')
  }

  categories.value = categoryResult.status === 'fulfilled' ? categoryResult.value : []
  locations.value = locationResult.status === 'fulfilled' ? locationResult.value : []
  if (categoryResult.status === 'rejected' || locationResult.status === 'rejected') {
    taxonomyError.value = translate('Nekaterih možnosti filtra ni bilo mogoče naložiti.')
  }
  isLoading.value = false
}

async function saveAlert() {
  if (!editingId.value && !props.emailVerified) {
    operationError.value = translate('Pred ustvarjanjem opozorila potrdite e-poštni naslov.')
    return
  }

  const name = form.name.trim()
  if (!name) {
    operationError.value = translate('Vnesite ime opozorila.')
    return
  }

  busyId.value = 'form'
  operationError.value = ''
  successMessage.value = ''
  const payload: JobAlertPayload = {
    ...form,
    name,
    keywords: form.keywords?.trim() || null,
  }

  try {
    if (editingId.value) {
      const updated = await candidateDiscoveryApi.updateJobAlert(editingId.value, payload)
      alerts.value = alerts.value.map((alert) => (alert.id === updated.id ? updated : alert))
      successMessage.value = translate('Opozorilo je posodobljeno.')
    } else {
      const created = await candidateDiscoveryApi.createJobAlert(payload)
      alerts.value.unshift(created)
      successMessage.value = translate('Opozorilo je ustvarjeno.')
    }
    closeForm()
  } catch (error) {
    if (error instanceof ApiError) {
      const firstFieldError = Object.values(error.errors).find((messages) => messages.length)?.[0]
      operationError.value = error.errors.alerts?.[0] ?? firstFieldError ?? error.message
    } else operationError.value = translate('Opozorila ni mogoče shraniti.')
  } finally {
    busyId.value = null
  }
}

async function toggleAlert(alert: JobAlert) {
  if (!props.emailVerified && !alert.is_active) {
    operationError.value = translate('Pred vklopom opozorila potrdite e-poštni naslov.')
    return
  }

  busyId.value = alert.id
  operationError.value = ''
  successMessage.value = ''
  try {
    const updated = await candidateDiscoveryApi.updateJobAlert(alert.id, {
      is_active: !alert.is_active,
    })
    alerts.value = alerts.value.map((item) => (item.id === updated.id ? updated : item))
    successMessage.value = translate(
      updated.is_active ? 'Opozorilo je vključeno.' : 'Opozorilo je začasno ustavljeno.',
    )
  } catch (error) {
    operationError.value =
      error instanceof ApiError
        ? error.message
        : translate('Stanja opozorila ni mogoče posodobiti.')
  } finally {
    busyId.value = null
  }
}

async function deleteAlert(alert: JobAlert) {
  if (!window.confirm(translate('Izbrišem opozorilo »{alert}«?', { alert: alert.name }))) return
  busyId.value = alert.id
  operationError.value = ''
  successMessage.value = ''
  try {
    await candidateDiscoveryApi.deleteJobAlert(alert.id)
    alerts.value = alerts.value.filter((item) => item.id !== alert.id)
    if (editingId.value === alert.id) closeForm()
    successMessage.value = translate('Opozorilo je izbrisano.')
  } catch (error) {
    operationError.value =
      error instanceof ApiError
        ? error.message
        : translate('Opozorila trenutno ni mogoče izbrisati.')
  } finally {
    busyId.value = null
  }
}

onMounted(() => void loadAlerts())
</script>

<template>
  <section class="rounded-[1.75rem] border border-slate-200 bg-white p-6 shadow-card sm:p-8">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
      <div>
        <span class="eyebrow">{{ $t('Opozorila za delo') }}</span>
        <h2 class="mt-2 text-2xl font-black tracking-[-0.035em] text-slate-900">
          {{ $t('Novi oglasi v vaš nabiralnik') }}
        </h2>
      </div>
      <button
        v-if="emailVerified"
        class="btn-primary w-full sm:w-auto"
        type="button"
        :disabled="busyId !== null"
        @click="startCreate"
      >
        {{ $t('+ Novo opozorilo') }}
      </button>
    </div>

    <div
      v-if="!emailVerified"
      class="mt-6 rounded-2xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-900"
      role="status"
    >
      <h3 class="font-black">{{ $t('Najprej potrdite e-poštni naslov') }}</h3>
      <p class="mt-2 leading-6">
        {{
          $t(
            'Opozorila bomo pošiljali šele po potrditvi e-pošte. Nato jih lahko ustvarite tukaj ali na seznamu oglasov.',
          )
        }}
      </p>
    </div>

    <p v-if="successMessage" class="mt-4 text-sm font-bold text-emerald-700" role="status">
      {{ successMessage }}
    </p>
    <p
      v-if="operationError"
      class="mt-4 rounded-xl border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800"
      role="alert"
    >
      {{ operationError }}
    </p>
    <p v-if="taxonomyError" class="mt-4 text-xs font-semibold text-amber-700" role="status">
      {{ taxonomyError }}
    </p>

    <form
      v-if="isFormOpen"
      class="mt-6 rounded-2xl border border-brand-200 bg-brand-50/60 p-5"
      novalidate
      @submit.prevent="saveAlert"
    >
      <div class="flex items-start justify-between gap-4">
        <div>
          <p class="text-sm font-black text-slate-900">
            {{ $t(editingId ? 'Uredi opozorilo' : 'Novo opozorilo') }}
          </p>
          <p class="mt-1 text-xs leading-5 text-slate-500">
            {{ $t('Izberite pogoje in pogostost preverjanja novih oglasov.') }}
          </p>
        </div>
        <button
          type="button"
          class="text-xl text-slate-500"
          :aria-label="$t('Zapri obrazec')"
          @click="closeForm"
        >
          ×
        </button>
      </div>

      <div class="mt-5 grid gap-4 sm:grid-cols-2">
        <label class="sm:col-span-2">
          <span class="form-label">{{ $t('Ime opozorila') }}</span>
          <input v-model="form.name" class="form-input" maxlength="120" required />
        </label>
        <label class="sm:col-span-2">
          <span class="form-label"
            >{{ $t('Ključne besede') }}
            <span class="font-normal">{{ $t('(neobvezno)') }}</span></span
          >
          <input
            v-model="form.keywords"
            class="form-input"
            maxlength="255"
            :placeholder="$t('npr. Vue, prodaja, administracija')"
          />
        </label>
        <label>
          <span class="form-label">{{ $t('Vrsta dela') }}</span>
          <select v-model="form.job_type" class="form-input">
            <option :value="null">{{ $t('Vse vrste') }}</option>
            <option value="student">{{ $t('Študentsko delo') }}</option>
            <option value="career">{{ $t('Karierna zaposlitev') }}</option>
          </select>
        </label>
        <label>
          <span class="form-label">{{ $t('Način dela') }}</span>
          <select v-model="form.workplace" class="form-input">
            <option :value="null">{{ $t('Vsi načini') }}</option>
            <option value="on_site">{{ $t('Na lokaciji') }}</option>
            <option value="hybrid">{{ $t('Hibridno') }}</option>
            <option value="remote">{{ $t('Na daljavo') }}</option>
          </select>
        </label>
        <label>
          <span class="form-label">{{ $t('Kategorija') }}</span>
          <select v-model="form.category_id" class="form-input">
            <option :value="null">{{ $t('Vse kategorije') }}</option>
            <option v-for="category in categories" :key="category.id" :value="category.id">
              {{ $t(category.name) }}
            </option>
          </select>
        </label>
        <label>
          <span class="form-label">{{ $t('Lokacija') }}</span>
          <select v-model="form.location_id" class="form-input">
            <option :value="null">{{ $t('Vse lokacije') }}</option>
            <option v-for="location in locations" :key="location.id" :value="location.id">
              {{ $t(location.name) }}
            </option>
          </select>
        </label>
        <label>
          <span class="form-label">{{ $t('Pogostost') }}</span>
          <select v-model="form.frequency" class="form-input">
            <option value="daily">{{ $t('Dnevno') }}</option>
            <option value="weekly">{{ $t('Tedensko') }}</option>
          </select>
        </label>
        <label
          class="flex min-h-12 items-center gap-3 self-end rounded-xl border border-slate-200 bg-white px-4"
        >
          <input
            v-model="form.is_active"
            class="size-4 accent-brand-600"
            type="checkbox"
            :disabled="!emailVerified"
          />
          <span class="text-sm font-bold text-slate-700">{{ $t('Opozorilo je aktivno') }}</span>
        </label>
      </div>

      <div class="mt-5 flex flex-col gap-2 sm:flex-row">
        <button class="btn-primary" type="submit" :disabled="busyId === 'form'">
          {{ $t(busyId === 'form' ? 'Shranjujemo ...' : 'Shrani opozorilo') }}
        </button>
        <button
          class="btn-secondary"
          type="button"
          :disabled="busyId === 'form'"
          @click="closeForm"
        >
          {{ $t('Prekliči') }}
        </button>
      </div>
    </form>

    <div class="mt-6">
      <StatusPanel v-if="isLoading" status="loading" />
      <StatusPanel
        v-else-if="loadError"
        status="error"
        :title="$t('Opozoril ni mogoče naložiti')"
        :message="loadError"
        @retry="loadAlerts"
      />
      <div
        v-else-if="alerts.length === 0 && !isFormOpen"
        class="rounded-2xl border border-dashed border-slate-300 bg-slate-50 px-5 py-10 text-center"
        role="status"
      >
        <span class="mx-auto grid size-12 place-items-center rounded-xl bg-white text-xl shadow-sm"
          >♢</span
        >
        <h3 class="mt-4 font-black text-slate-900">{{ $t('Bodite prvi obveščeni') }}</h3>
        <p class="mx-auto mt-2 max-w-md text-sm leading-6 text-slate-500">
          {{ $t('Ustvarite opozorilo tukaj ali neposredno iz trenutnega izbora oglasov.') }}
        </p>
        <button v-if="emailVerified" class="btn-primary mt-5" type="button" @click="startCreate">
          {{ $t('Ustvari opozorilo') }}
        </button>
      </div>
      <div v-else-if="alerts.length" class="space-y-3">
        <article
          v-for="alert in alerts"
          :key="alert.id"
          class="rounded-2xl border border-slate-200 p-4 sm:p-5"
        >
          <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
            <div class="min-w-0">
              <div class="flex flex-wrap items-center gap-2">
                <h3 class="font-black text-slate-900">{{ alert.name }}</h3>
                <span
                  class="rounded-full px-2.5 py-1 text-xs font-extrabold"
                  :class="
                    alert.is_active
                      ? 'bg-emerald-50 text-emerald-700'
                      : 'bg-slate-100 text-slate-500'
                  "
                >
                  {{ $t(alert.is_active ? 'Aktivno' : 'Ustavljeno') }}
                </span>
              </div>
              <div class="mt-3 flex flex-wrap gap-1.5">
                <span
                  v-for="criterion in alertCriteria(alert)"
                  :key="criterion"
                  class="rounded-md bg-slate-100 px-2 py-1 text-xs font-semibold text-slate-600"
                >
                  {{ criterion }}
                </span>
              </div>
              <p class="mt-3 text-xs text-slate-500">
                {{
                  $t('{frequency} · Zadnje poslano: {date} · Zadnjih zadetkov: {count}', {
                    frequency: $t(alert.frequency === 'daily' ? 'Dnevno' : 'Tedensko'),
                    date: formatDate(alert.last_sent_at),
                    count: formatNumberValue(alert.last_match_count),
                  })
                }}
              </p>
            </div>
            <div class="grid shrink-0 grid-cols-2 gap-2 sm:flex sm:flex-wrap sm:justify-end">
              <button
                class="btn-secondary !min-h-11 !px-3"
                type="button"
                :disabled="busyId !== null"
                @click="startEdit(alert)"
              >
                {{ $t('Uredi') }}
              </button>
              <button
                class="btn-secondary !min-h-11 !px-3"
                type="button"
                :disabled="busyId !== null || (!emailVerified && !alert.is_active)"
                :title="
                  !emailVerified && !alert.is_active
                    ? $t('Pred vklopom potrdite e-poštni naslov')
                    : undefined
                "
                @click="toggleAlert(alert)"
              >
                {{
                  $t(
                    busyId === alert.id
                      ? 'Shranjujemo ...'
                      : !emailVerified && !alert.is_active
                        ? 'Potrdi e-pošto'
                        : alert.is_active
                          ? 'Ustavi'
                          : 'Vključi',
                  )
                }}
              </button>
              <button
                class="btn-secondary col-span-2 !min-h-11 !border-rose-200 !px-3 !text-rose-700 sm:col-span-1"
                type="button"
                :disabled="busyId !== null"
                @click="deleteAlert(alert)"
              >
                {{ $t('Izbriši') }}
              </button>
            </div>
          </div>
        </article>
      </div>
    </div>
  </section>
</template>
