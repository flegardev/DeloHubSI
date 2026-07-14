<script setup lang="ts">
import { reactive, watch } from 'vue'
import type { FieldErrors } from '@/types/api'
import type {
  CandidateProfile,
  CandidateProfilePayload,
  CandidateProfileType,
} from '@/types/applications'
import type { TaxonomyItem } from '@/types/jobs'

const props = defineProps<{
  profile: CandidateProfile | null
  locations: TaxonomyItem[]
  submitting: boolean
  errors: FieldErrors
}>()

const emit = defineEmits<{ save: [payload: CandidateProfilePayload] }>()

interface ProfileFormState {
  profile_type: CandidateProfileType
  headline: string
  bio: string
  phone: string
  location_id: string
  school_name: string
  study_program: string
  student_status_valid_until: string
  current_title: string
  years_experience: string
  education_level: string
  desired_workplace: string
}

const form = reactive<ProfileFormState>({
  profile_type: 'career',
  headline: '',
  bio: '',
  phone: '',
  location_id: '',
  school_name: '',
  study_program: '',
  student_status_valid_until: '',
  current_title: '',
  years_experience: '',
  education_level: '',
  desired_workplace: '',
})

const includesStudent = () => form.profile_type === 'student' || form.profile_type === 'both'
const includesCareer = () => form.profile_type === 'career' || form.profile_type === 'both'
const fieldError = (field: string) => props.errors[field]?.[0]

watch(
  () => props.profile,
  (profile) => {
    if (!profile) return
    form.profile_type = profile.profile_type
    form.headline = profile.headline ?? ''
    form.bio = profile.bio ?? ''
    form.phone = profile.phone ?? ''
    form.location_id = profile.location_id
      ? String(profile.location_id)
      : profile.location?.id
        ? String(profile.location.id)
        : ''
    form.school_name = profile.student_profile?.school_name ?? ''
    form.study_program = profile.student_profile?.study_program ?? ''
    form.student_status_valid_until = profile.student_profile?.student_status_valid_until ?? ''
    form.current_title = profile.career_profile?.current_title ?? ''
    form.years_experience =
      profile.career_profile?.years_experience === null ||
      profile.career_profile?.years_experience === undefined
        ? ''
        : String(profile.career_profile.years_experience)
    form.education_level = profile.career_profile?.education_level ?? ''
    form.desired_workplace = profile.career_profile?.desired_workplace ?? ''
  },
  { immediate: true },
)

function nullable(value: string): string | null {
  return value.trim() || null
}

function submit() {
  const payload: CandidateProfilePayload = {
    profile_type: form.profile_type,
    headline: nullable(form.headline),
    bio: nullable(form.bio),
    phone: nullable(form.phone),
    location_id: form.location_id ? Number(form.location_id) : null,
    ...(includesStudent()
      ? {
          student_profile: {
            school_name: form.school_name.trim(),
            study_program: form.study_program.trim(),
            student_status_valid_until: nullable(form.student_status_valid_until),
          },
        }
      : {}),
    ...(includesCareer()
      ? {
          career_profile: {
            current_title: form.current_title.trim(),
            years_experience: form.years_experience ? Number(form.years_experience) : null,
            education_level: nullable(form.education_level),
            desired_workplace: nullable(form.desired_workplace),
          },
        }
      : {}),
  }
  emit('save', payload)
}
</script>

<template>
  <section class="rounded-[1.75rem] border border-slate-200 bg-white p-6 shadow-card sm:p-8">
    <div>
      <span class="eyebrow">{{ $t('Moj profil') }}</span>
      <h2 class="mt-2 text-2xl font-black tracking-[-0.035em] text-slate-900">
        {{ $t('Predstavite se delodajalcem') }}
      </h2>
      <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-500">
        {{
          $t(
            'Podatki pomagajo pri ustreznosti prijave. Vidni so samo delodajalcu, ki prejme vašo prijavo.',
          )
        }}
      </p>
    </div>

    <form class="mt-7 space-y-6" novalidate @submit.prevent="submit">
      <fieldset>
        <legend class="form-label">{{ $t('Iščem') }}</legend>
        <div class="grid gap-2 sm:grid-cols-3">
          <label
            v-for="option in [
              { value: 'student', label: 'Študentsko delo' },
              { value: 'career', label: 'Karierno zaposlitev' },
              { value: 'both', label: 'Oboje' },
            ]"
            :key="option.value"
            class="focus-within:ring-brand-300 flex cursor-pointer items-center gap-3 rounded-xl border border-slate-200 p-3.5 text-sm font-bold text-slate-700 focus-within:ring-3"
          >
            <input
              v-model="form.profile_type"
              type="radio"
              name="profile_type"
              :value="option.value"
              class="size-4 accent-brand-600"
            />
            {{ $t(option.label) }}
          </label>
        </div>
        <p v-if="fieldError('profile_type')" class="mt-1.5 text-xs font-semibold text-rose-700">
          {{ fieldError('profile_type') }}
        </p>
      </fieldset>

      <div class="grid gap-5 sm:grid-cols-2">
        <label class="block sm:col-span-2">
          <span class="form-label">{{ $t('Naslov profila') }}</span>
          <input
            v-model="form.headline"
            class="form-input"
            type="text"
            maxlength="160"
            :placeholder="$t('npr. Frontend razvijalka z občutkom za dostopnost')"
            :aria-invalid="Boolean(fieldError('headline'))"
          />
          <span v-if="fieldError('headline')" class="mt-1.5 block text-xs text-rose-700">{{
            fieldError('headline')
          }}</span>
        </label>

        <label class="block">
          <span class="form-label">{{ $t('Telefon') }}</span>
          <input
            v-model="form.phone"
            class="form-input"
            type="tel"
            autocomplete="tel"
            placeholder="+386 40 123 456"
            :aria-invalid="Boolean(fieldError('phone'))"
          />
          <span v-if="fieldError('phone')" class="mt-1.5 block text-xs text-rose-700">{{
            fieldError('phone')
          }}</span>
        </label>

        <label class="block">
          <span class="form-label">{{ $t('Lokacija') }}</span>
          <select v-model="form.location_id" class="form-input">
            <option value="">{{ $t('Izberite lokacijo') }}</option>
            <option v-for="location in locations" :key="location.id" :value="location.id">
              {{ $t(location.name) }}
            </option>
          </select>
          <span v-if="fieldError('location_id')" class="mt-1.5 block text-xs text-rose-700">{{
            fieldError('location_id')
          }}</span>
        </label>

        <label class="block sm:col-span-2">
          <span class="form-label">{{ $t('Kratek opis') }}</span>
          <textarea
            v-model="form.bio"
            class="form-input min-h-32 resize-y"
            maxlength="5000"
            :placeholder="$t('Opišite svoje izkušnje, cilje in način dela.')"
            :aria-invalid="Boolean(fieldError('bio'))"
          />
          <span v-if="fieldError('bio')" class="mt-1.5 block text-xs text-rose-700">{{
            fieldError('bio')
          }}</span>
        </label>
      </div>

      <fieldset v-if="includesStudent()" class="rounded-2xl bg-brand-50/70 p-5 sm:p-6">
        <legend class="px-1 text-base font-black text-brand-950">
          {{ $t('Študentski podatki') }}
        </legend>
        <div class="mt-3 grid gap-5 sm:grid-cols-2">
          <label class="block">
            <span class="form-label">{{ $t('Šola ali fakulteta') }}</span>
            <input
              v-model="form.school_name"
              class="form-input"
              type="text"
              required
              :aria-invalid="Boolean(fieldError('student_profile.school_name'))"
            />
            <span
              v-if="fieldError('student_profile.school_name')"
              class="mt-1.5 block text-xs text-rose-700"
              >{{ fieldError('student_profile.school_name') }}</span
            >
          </label>
          <label class="block">
            <span class="form-label">{{ $t('Program') }}</span>
            <input
              v-model="form.study_program"
              class="form-input"
              type="text"
              required
              :aria-invalid="Boolean(fieldError('student_profile.study_program'))"
            />
            <span
              v-if="fieldError('student_profile.study_program')"
              class="mt-1.5 block text-xs text-rose-700"
              >{{ fieldError('student_profile.study_program') }}</span
            >
          </label>
          <label class="block sm:max-w-xs">
            <span class="form-label">{{ $t('Status velja do') }}</span>
            <input
              v-model="form.student_status_valid_until"
              class="form-input"
              type="date"
              :aria-invalid="Boolean(fieldError('student_profile.student_status_valid_until'))"
            />
          </label>
        </div>
      </fieldset>

      <fieldset v-if="includesCareer()" class="rounded-2xl bg-slate-50 p-5 sm:p-6">
        <legend class="px-1 text-base font-black text-slate-900">
          {{ $t('Karierni podatki') }}
        </legend>
        <div class="mt-3 grid gap-5 sm:grid-cols-2">
          <label class="block">
            <span class="form-label">{{ $t('Trenutni naziv ali področje') }}</span>
            <input
              v-model="form.current_title"
              class="form-input"
              type="text"
              required
              :placeholder="$t('npr. Full-stack razvijalec')"
              :aria-invalid="Boolean(fieldError('career_profile.current_title'))"
            />
            <span
              v-if="fieldError('career_profile.current_title')"
              class="mt-1.5 block text-xs text-rose-700"
              >{{ fieldError('career_profile.current_title') }}</span
            >
          </label>
          <label class="block">
            <span class="form-label">{{ $t('Leta izkušenj') }}</span>
            <input
              v-model="form.years_experience"
              class="form-input"
              type="number"
              min="0"
              max="50"
              step="1"
              inputmode="numeric"
              :aria-invalid="Boolean(fieldError('career_profile.years_experience'))"
            />
          </label>
          <label class="block">
            <span class="form-label">{{ $t('Stopnja izobrazbe') }}</span>
            <input
              v-model="form.education_level"
              class="form-input"
              type="text"
              :placeholder="$t('npr. visokošolska')"
              :aria-invalid="Boolean(fieldError('career_profile.education_level'))"
            />
          </label>
          <label class="block">
            <span class="form-label">{{ $t('Želeni način dela') }}</span>
            <select
              v-model="form.desired_workplace"
              class="form-input"
              :aria-invalid="Boolean(fieldError('career_profile.desired_workplace'))"
            >
              <option value="">{{ $t('Brez preference') }}</option>
              <option value="on_site">{{ $t('Na lokaciji') }}</option>
              <option value="hybrid">{{ $t('Hibridno') }}</option>
              <option value="remote">{{ $t('Na daljavo') }}</option>
            </select>
          </label>
        </div>
      </fieldset>

      <div class="flex justify-end">
        <button class="btn-primary w-full sm:w-auto" type="submit" :disabled="submitting">
          {{ $t(submitting ? 'Shranjujemo ...' : 'Shrani profil') }}
        </button>
      </div>
    </form>
  </section>
</template>
