<script setup lang="ts">
import { ref } from 'vue'
import type { FieldErrors } from '@/types/api'
import type { CandidateResume } from '@/types/applications'
import { resumeScanClasses, resumeScanDescriptions, resumeScanLabels } from '@/utils/resumes'
import { formatNumberValue, translate } from '@/i18n'

withDefaults(
  defineProps<{
    resumes: CandidateResume[]
    busyId: number | 'upload' | null
    errors: FieldErrors
    profileReady: boolean
    readOnly?: boolean
  }>(),
  { readOnly: false },
)

const emit = defineEmits<{
  upload: [formData: FormData]
  remove: [resume: CandidateResume]
  download: [resume: CandidateResume]
}>()

const fileInput = ref<HTMLInputElement | null>(null)
const selectedFile = ref<File | null>(null)
const displayName = ref('')
const isDefault = ref(false)
const localError = ref('')

function onFileSelected(event: Event) {
  const input = event.target as HTMLInputElement
  selectedFile.value = input.files?.[0] ?? null
  localError.value = ''
  if (selectedFile.value && !displayName.value) {
    displayName.value = selectedFile.value.name.replace(/\.[^.]+$/, '')
  }
}

function submit() {
  if (!selectedFile.value) {
    localError.value = translate('Najprej izberite datoteko z življenjepisom.')
    fileInput.value?.focus()
    return
  }

  const formData = new FormData()
  formData.append('file', selectedFile.value)
  if (displayName.value.trim()) formData.append('display_name', displayName.value.trim())
  formData.append('is_default', isDefault.value ? '1' : '0')
  emit('upload', formData)
}

function confirmRemove(resume: CandidateResume) {
  if (
    window.confirm(translate('Izbrišem življenjepis »{resume}«?', { resume: resume.display_name }))
  ) {
    emit('remove', resume)
  }
}

function formatBytes(value: number | undefined): string {
  if (!value) return ''
  if (value < 1024 * 1024) return `${formatNumberValue(Math.max(1, Math.round(value / 1024)))} KB`
  return `${formatNumberValue(Math.round((value / (1024 * 1024)) * 10) / 10)} MB`
}
</script>

<template>
  <section class="rounded-[1.75rem] border border-slate-200 bg-white p-6 shadow-card sm:p-8">
    <div>
      <span class="eyebrow">{{ $t('Zasebni dokumenti') }}</span>
      <h2 class="mt-2 text-2xl font-black tracking-[-0.035em] text-slate-900">
        {{ $t('Življenjepisi') }}
      </h2>
      <p class="mt-2 text-sm leading-6 text-slate-500">
        {{ $t('Dokument dobi samo podjetje, ki mu ga izrecno pošljete s prijavo.') }}
      </p>
    </div>

    <div v-if="resumes.length" class="mt-6 space-y-3">
      <article
        v-for="resume in resumes"
        :key="resume.id"
        class="flex flex-col gap-4 rounded-2xl border border-slate-200 p-4 sm:flex-row sm:items-center sm:justify-between"
      >
        <div class="flex min-w-0 items-center gap-3">
          <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-brand-50 text-lg"
            >▤</span
          >
          <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2">
              <h3 class="truncate font-black text-slate-900">{{ resume.display_name }}</h3>
              <span
                v-if="resume.is_default"
                class="rounded-full bg-emerald-50 px-2 py-0.5 text-[0.7rem] font-extrabold text-emerald-700"
                >{{ $t('Privzeti') }}</span
              >
              <span
                class="rounded-full px-2 py-0.5 text-[0.7rem] font-extrabold"
                :class="resumeScanClasses[resume.scan_status]"
              >
                {{ $t(resumeScanLabels[resume.scan_status]) }}
              </span>
            </div>
            <p class="mt-1 truncate text-xs text-slate-500">
              {{ resume.original_filename ?? $t('Naložen dokument') }}
              <span v-if="formatBytes(resume.size_bytes ?? resume.size)">
                · {{ formatBytes(resume.size_bytes ?? resume.size) }}</span
              >
            </p>
            <p
              class="mt-1 max-w-xl text-xs leading-5"
              :class="resume.scan_status === 'infected' ? 'text-rose-700' : 'text-slate-500'"
            >
              {{ $t(resumeScanDescriptions[resume.scan_status]) }}
            </p>
          </div>
        </div>
        <div class="flex shrink-0 gap-2">
          <button
            class="btn-ghost !min-h-10"
            type="button"
            :disabled="busyId === resume.id || resume.scan_status !== 'clean'"
            :title="
              resume.scan_status === 'clean'
                ? undefined
                : $t('Prenos bo omogočen po uspešnem varnostnem pregledu.')
            "
            @click="$emit('download', resume)"
          >
            {{ $t('Prenesi') }}
          </button>
          <button
            v-if="!readOnly"
            class="btn-ghost !min-h-10 !text-rose-700 hover:!bg-rose-50"
            type="button"
            :disabled="busyId === resume.id"
            @click="confirmRemove(resume)"
          >
            {{ $t('Izbriši') }}
          </button>
        </div>
      </article>
    </div>

    <div
      v-else
      class="mt-6 rounded-2xl border border-dashed border-slate-300 bg-slate-50 px-5 py-8 text-center"
      role="status"
    >
      <p class="font-black text-slate-900">{{ $t('Še nimate življenjepisa') }}</p>
      <p class="mt-1 text-sm text-slate-500">
        {{ $t('Naložite ga, da se lahko prijavite na oglas.') }}
      </p>
    </div>

    <div
      v-if="!profileReady && !readOnly"
      class="mt-6 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900"
      role="status"
    >
      {{
        $t(
          'Najprej shranite kandidatni profil zgoraj, nato boste lahko varno naložili življenjepis.',
        )
      }}
    </div>

    <form
      v-else-if="!readOnly"
      class="mt-6 rounded-2xl bg-slate-50 p-5"
      novalidate
      @submit.prevent="submit"
    >
      <h3 class="font-black text-slate-900">{{ $t('Naloži nov življenjepis') }}</h3>
      <div class="mt-4 grid gap-4 sm:grid-cols-2">
        <label class="block sm:col-span-2">
          <span class="form-label">{{ $t('Datoteka') }}</span>
          <input
            ref="fileInput"
            class="form-input file:mr-3 file:rounded-lg file:border-0 file:bg-brand-50 file:px-3 file:py-1.5 file:text-sm file:font-bold file:text-brand-700"
            type="file"
            name="file"
            accept=".pdf,.doc,.docx,application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document"
            :aria-invalid="Boolean(localError || errors.file?.[0])"
            @change="onFileSelected"
          />
          <span class="mt-1.5 block text-xs text-slate-500">{{
            $t('PDF, DOC ali DOCX, največ 5 MB.')
          }}</span>
          <span
            v-if="localError || errors.file?.[0]"
            class="mt-1 block text-xs font-semibold text-rose-700"
            >{{ localError || errors.file?.[0] }}</span
          >
        </label>
        <label class="block">
          <span class="form-label">{{ $t('Prikazno ime') }}</span>
          <input
            v-model="displayName"
            class="form-input"
            type="text"
            maxlength="120"
            :placeholder="$t('npr. CV – julij 2026')"
            :aria-invalid="Boolean(errors.display_name?.[0])"
          />
          <span v-if="errors.display_name?.[0]" class="mt-1.5 block text-xs text-rose-700">{{
            errors.display_name[0]
          }}</span>
        </label>
        <label
          class="flex min-h-12 items-center gap-3 rounded-xl border border-slate-200 bg-white px-4 text-sm font-bold text-slate-700"
        >
          <input v-model="isDefault" class="size-4 accent-brand-600" type="checkbox" />
          {{ $t('Uporabi kot privzeti življenjepis') }}
        </label>
      </div>
      <div class="mt-4 flex justify-end">
        <button class="btn-primary w-full sm:w-auto" type="submit" :disabled="busyId === 'upload'">
          {{ $t(busyId === 'upload' ? 'Nalagamo ...' : 'Naloži dokument') }}
        </button>
      </div>
    </form>
  </section>
</template>
