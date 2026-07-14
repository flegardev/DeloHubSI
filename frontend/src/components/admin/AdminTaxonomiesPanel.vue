<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import StatusPanel from '@/components/StatusPanel.vue'
import { ApiError } from '@/api/client'
import { jobsApi } from '@/api/jobs'
import { adminOperationsApi } from '@/api/operations'
import type { FieldErrors } from '@/types/api'
import type { AdminTaxonomyItem, TaxonomyType } from '@/types/operations'
import { translate } from '@/i18n'

const taxonomies = ref<Record<TaxonomyType, AdminTaxonomyItem[]>>({
  categories: [],
  locations: [],
  skills: [],
})
const activeType = ref<TaxonomyType>('categories')
const isLoading = ref(true)
const loadError = ref('')
const operationError = ref('')
const successMessage = ref('')
const fieldErrors = ref<FieldErrors>({})
const isSaving = ref(false)
const createName = ref('')
const createSlug = ref('')
const createRegion = ref('')
const editingId = ref<number | null>(null)
const editName = ref('')
const editSlug = ref('')
const editRegion = ref('')

const typeLabels: Record<TaxonomyType, string> = {
  categories: 'Kategorije',
  locations: 'Lokacije',
  skills: 'Spretnosti',
}
const taxonomyTypes = Object.keys(typeLabels) as TaxonomyType[]

const activeItems = computed(() => taxonomies.value[activeType.value])

async function loadTaxonomies() {
  isLoading.value = true
  loadError.value = ''
  try {
    const response = await jobsApi.getTaxonomies()
    taxonomies.value = {
      categories: response.categories,
      locations: response.locations,
      skills: response.skills,
    }
  } catch (error) {
    loadError.value =
      error instanceof ApiError
        ? error.message
        : translate('Šifrantov trenutno ni mogoče naložiti.')
  } finally {
    isLoading.value = false
  }
}

function clearFeedback() {
  operationError.value = ''
  successMessage.value = ''
  fieldErrors.value = {}
}

function beginEdit(item: AdminTaxonomyItem) {
  clearFeedback()
  editingId.value = item.id
  editName.value = item.name
  editSlug.value = item.slug
  editRegion.value = item.region ?? ''
}

function cancelEdit() {
  editingId.value = null
  fieldErrors.value = {}
}

function activateType(type: TaxonomyType) {
  activeType.value = type
  cancelEdit()
}

function activateAdjacentType(event: KeyboardEvent, currentType: TaxonomyType) {
  if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return

  event.preventDefault()
  const currentIndex = taxonomyTypes.indexOf(currentType)
  const nextIndex =
    event.key === 'Home'
      ? 0
      : event.key === 'End'
        ? taxonomyTypes.length - 1
        : (currentIndex + (event.key === 'ArrowRight' ? 1 : -1) + taxonomyTypes.length) %
          taxonomyTypes.length
  const nextType = taxonomyTypes[nextIndex]
  if (!nextType) return

  activateType(nextType)
  requestAnimationFrame(() => document.getElementById(`taxonomy-tab-${nextType}`)?.focus())
}

async function createItem() {
  if (createName.value.trim().length < 2) return
  clearFeedback()
  isSaving.value = true
  try {
    const item = await adminOperationsApi.createTaxonomy(activeType.value, {
      name: createName.value.trim(),
      slug: createSlug.value.trim() || null,
      ...(activeType.value === 'locations' ? { region: createRegion.value.trim() || null } : {}),
    })
    taxonomies.value[activeType.value] = [...activeItems.value, item].sort((a, b) =>
      a.name.localeCompare(b.name, 'sl'),
    )
    createName.value = ''
    createSlug.value = ''
    createRegion.value = ''
    successMessage.value = translate('Vnos »{name}« je ustvarjen.', { name: item.name })
  } catch (error) {
    operationError.value =
      error instanceof ApiError ? error.message : translate('Vnosa trenutno ni mogoče ustvariti.')
    if (error instanceof ApiError) fieldErrors.value = error.errors
  } finally {
    isSaving.value = false
  }
}

async function updateItem(item: AdminTaxonomyItem) {
  if (editName.value.trim().length < 2) return
  clearFeedback()
  isSaving.value = true
  try {
    const updated = await adminOperationsApi.updateTaxonomy(activeType.value, item.id, {
      name: editName.value.trim(),
      slug: editSlug.value.trim(),
      ...(activeType.value === 'locations' ? { region: editRegion.value.trim() || null } : {}),
    })
    taxonomies.value[activeType.value] = activeItems.value.map((entry) =>
      entry.id === updated.id ? updated : entry,
    )
    editingId.value = null
    successMessage.value = translate('Vnos »{name}« je posodobljen.', { name: updated.name })
  } catch (error) {
    operationError.value =
      error instanceof ApiError ? error.message : translate('Vnosa trenutno ni mogoče posodobiti.')
    if (error instanceof ApiError) fieldErrors.value = error.errors
  } finally {
    isSaving.value = false
  }
}

onMounted(loadTaxonomies)
</script>

<template>
  <section class="rounded-[1.75rem] border border-slate-200 bg-white p-5 shadow-card sm:p-7">
    <div>
      <span class="eyebrow">{{ $t('Šifranti platforme') }}</span>
      <h2 class="mt-2 text-2xl font-black tracking-[-0.035em] text-slate-900">
        {{ $t('Kategorije, lokacije in spretnosti') }}
      </h2>
      <p class="mt-2 text-sm text-slate-500">
        {{ $t('Spremembe so takoj na voljo v javnih filtrih in obrazcih oglasov.') }}
      </p>
    </div>

    <nav
      class="mt-5 grid grid-cols-3 gap-1 rounded-xl bg-slate-100 p-1"
      role="tablist"
      :aria-label="$t('Vrste šifrantov')"
    >
      <button
        v-for="(label, type) in typeLabels"
        :id="`taxonomy-tab-${type}`"
        :key="type"
        class="focus-ring rounded-lg px-2 py-2.5 text-sm font-black"
        :class="activeType === type ? 'bg-white text-brand-700 shadow-sm' : 'text-slate-600'"
        type="button"
        role="tab"
        :aria-selected="activeType === type"
        :aria-controls="`taxonomy-panel-${type}`"
        :tabindex="activeType === type ? 0 : -1"
        @click="activateType(type)"
        @keydown="activateAdjacentType($event, type)"
      >
        {{ $t(label) }}
      </button>
    </nav>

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
      :title="$t('Šifrantov ni mogoče naložiti')"
      :message="loadError"
      @retry="loadTaxonomies"
    />
    <div
      v-else
      :id="`taxonomy-panel-${activeType}`"
      role="tabpanel"
      :aria-labelledby="`taxonomy-tab-${activeType}`"
    >
      <form
        class="mt-5 rounded-2xl border border-brand-100 bg-brand-50/50 p-4"
        @submit.prevent="createItem"
      >
        <h3 class="font-black text-slate-900">{{ $t('Dodaj nov vnos') }}</h3>
        <div
          class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-[minmax(180px,1fr)_minmax(180px,1fr)_minmax(160px,0.8fr)_auto]"
        >
          <label>
            <span class="form-label">{{ $t('Ime') }}</span>
            <input
              v-model="createName"
              class="form-input"
              type="text"
              minlength="2"
              maxlength="120"
              required
              :aria-invalid="Boolean(fieldErrors.name?.[0])"
            />
            <span v-if="fieldErrors.name?.[0]" class="mt-1 text-xs text-rose-700">{{
              fieldErrors.name[0]
            }}</span>
          </label>
          <label>
            <span class="form-label"
              >{{ $t('URL oznaka') }}
              <span class="font-normal text-slate-400">{{ $t('(neobvezno)') }}</span></span
            >
            <input
              v-model="createSlug"
              class="form-input"
              type="text"
              minlength="2"
              maxlength="140"
              :placeholder="$t('samodejno-iz-imena')"
              :aria-invalid="Boolean(fieldErrors.slug?.[0])"
            />
            <span v-if="fieldErrors.slug?.[0]" class="mt-1 text-xs text-rose-700">{{
              fieldErrors.slug[0]
            }}</span>
          </label>
          <label v-if="activeType === 'locations'">
            <span class="form-label"
              >{{ $t('Regija') }}
              <span class="font-normal text-slate-400">{{ $t('(neobvezno)') }}</span></span
            >
            <input v-model="createRegion" class="form-input" type="text" maxlength="120" />
          </label>
          <button
            class="btn-primary self-end"
            type="submit"
            :disabled="isSaving || createName.trim().length < 2"
          >
            {{ $t(isSaving ? 'Dodajamo ...' : 'Dodaj') }}
          </button>
        </div>
      </form>

      <div
        v-if="activeItems.length === 0"
        class="mt-5 rounded-2xl border border-dashed border-slate-300 p-8 text-center"
        role="status"
      >
        <h3 class="font-black text-slate-900">{{ $t('Šifrant je prazen') }}</h3>
        <p class="mt-2 text-sm text-slate-500">
          {{ $t('Dodajte prvi varen vnos z obrazcem zgoraj.') }}
        </p>
      </div>
      <div v-else class="mt-5 divide-y divide-slate-100 rounded-2xl border border-slate-200">
        <article v-for="item in activeItems" :key="item.id" class="p-4">
          <div
            v-if="editingId !== item.id"
            class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
          >
            <div class="min-w-0">
              <p class="font-black text-slate-900">{{ item.name }}</p>
              <p class="mt-1 break-all text-xs text-slate-500">
                /{{ item.slug }}<template v-if="item.region"> · {{ item.region }}</template>
              </p>
            </div>
            <button class="btn-ghost shrink-0" type="button" @click="beginEdit(item)">
              {{ $t('Uredi') }}
            </button>
          </div>
          <form
            v-else
            class="grid gap-3 sm:grid-cols-2 lg:grid-cols-[minmax(180px,1fr)_minmax(180px,1fr)_minmax(160px,0.8fr)_auto]"
            @submit.prevent="updateItem(item)"
          >
            <label>
              <span class="form-label">{{ $t('Ime') }}</span>
              <input
                v-model="editName"
                class="form-input"
                type="text"
                minlength="2"
                maxlength="120"
                required
              />
            </label>
            <label>
              <span class="form-label">{{ $t('URL oznaka') }}</span>
              <input
                v-model="editSlug"
                class="form-input"
                type="text"
                minlength="2"
                maxlength="140"
                required
              />
            </label>
            <label v-if="activeType === 'locations'">
              <span class="form-label">{{ $t('Regija') }}</span>
              <input v-model="editRegion" class="form-input" type="text" maxlength="120" />
            </label>
            <div class="flex items-end gap-2">
              <button
                class="btn-primary"
                type="submit"
                :disabled="isSaving || editName.trim().length < 2"
              >
                {{ $t(isSaving ? 'Shranjujemo ...' : 'Shrani') }}
              </button>
              <button class="btn-ghost" type="button" :disabled="isSaving" @click="cancelEdit">
                {{ $t('Prekliči') }}
              </button>
            </div>
          </form>
        </article>
      </div>
    </div>
  </section>
</template>
