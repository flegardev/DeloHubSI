<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { jobsApi } from '@/api/jobs'
import type { TaxonomyItem } from '@/types/jobs'

const router = useRouter()
const search = reactive({
  kind: 'career' as 'student' | 'career',
  query: '',
  location: '',
})

type CategoryIcon = 'code' | 'chart' | 'cup' | 'briefcase' | 'box' | 'spark'
type FeaturedCategory = TaxonomyItem & { icon: CategoryIcon }

const fallbackCategories: FeaturedCategory[] = [
  { id: -1, name: 'Informacijska tehnologija', slug: 'informacijska-tehnologija', icon: 'code' },
  { id: -2, name: 'Prodaja in trženje', slug: 'prodaja-in-trzenje', icon: 'chart' },
  { id: -3, name: 'Gostinstvo in turizem', slug: 'gostinstvo-in-turizem', icon: 'cup' },
  { id: -4, name: 'Administracija', slug: 'administracija', icon: 'briefcase' },
  { id: -5, name: 'Logistika in transport', slug: 'logistika-in-transport', icon: 'box' },
  { id: -6, name: 'Kreativa in mediji', slug: 'kreativa-in-mediji', icon: 'spark' },
]
const fallbackLocations: TaxonomyItem[] = [
  { id: -1, name: 'Celje', slug: 'celje' },
  { id: -2, name: 'Koper', slug: 'koper' },
  { id: -3, name: 'Kranj', slug: 'kranj' },
  { id: -4, name: 'Ljubljana', slug: 'ljubljana' },
  { id: -5, name: 'Maribor', slug: 'maribor' },
  { id: -6, name: 'Murska Sobota', slug: 'murska-sobota' },
  { id: -7, name: 'Nova Gorica', slug: 'nova-gorica' },
  { id: -8, name: 'Novo mesto', slug: 'novo-mesto' },
]
const categories = ref<FeaturedCategory[]>(fallbackCategories)
const locations = ref<TaxonomyItem[]>(fallbackLocations)

function submitSearch() {
  void router.push({
    name: search.kind === 'student' ? 'student-jobs' : 'career-jobs',
    query: {
      ...(search.query.trim() && { search: search.query.trim() }),
      ...(search.location.trim() && { location: search.location.trim() }),
    },
  })
}

function openCategory(slug: string) {
  void router.push({ name: 'career-jobs', query: { category: slug } })
}

async function loadTaxonomies() {
  const [categoryResult, locationResult] = await Promise.allSettled([
    jobsApi.getCategories(),
    jobsApi.getLocations(),
  ])

  if (categoryResult.status === 'fulfilled' && categoryResult.value.length) {
    const icons = new Map(fallbackCategories.map((category) => [category.slug, category.icon]))
    const preferredSlugs = new Set(fallbackCategories.map((category) => category.slug))
    const ordered = [
      ...fallbackCategories.flatMap((fallback) => {
        const category = categoryResult.value.find((item) => item.slug === fallback.slug)
        return category ? [category] : []
      }),
      ...categoryResult.value.filter((category) => !preferredSlugs.has(category.slug)),
    ]

    categories.value = ordered.slice(0, 6).map((category, index) => ({
      ...category,
      icon: icons.get(category.slug) ?? fallbackCategories[index]?.icon ?? 'spark',
    }))
  }

  if (locationResult.status === 'fulfilled' && locationResult.value.length) {
    locations.value = locationResult.value
  }
}

onMounted(loadTaxonomies)
</script>

<template>
  <main id="main-content">
    <section
      class="relative overflow-hidden bg-brand-950 pb-16 pt-14 text-white sm:pb-24 sm:pt-20 lg:pb-28 lg:pt-24"
    >
      <div
        class="pointer-events-none absolute -right-48 -top-56 size-[620px] rounded-full bg-brand-500/20 blur-3xl"
        aria-hidden="true"
      />
      <div
        class="pointer-events-none absolute -bottom-64 left-1/4 size-[520px] rounded-full bg-coral-500/10 blur-3xl"
        aria-hidden="true"
      />
      <div
        class="absolute inset-0 opacity-[0.16]"
        aria-hidden="true"
        style="
          background-image: radial-gradient(circle at 1px 1px, #93b3ff 1px, transparent 0);
          background-size: 28px 28px;
        "
      />

      <div class="page-container relative grid items-center gap-12 lg:grid-cols-[1.1fr_0.9fr]">
        <div>
          <div
            class="inline-flex items-center gap-2 rounded-full border border-brand-400/25 bg-white/5 px-3 py-1.5 text-xs font-bold text-brand-100 backdrop-blur"
          >
            <span class="size-2 rounded-full bg-coral-400" aria-hidden="true" />
            {{ $t('Slovenske priložnosti na enem mestu') }}
          </div>
          <h1
            class="mt-6 max-w-3xl text-[2.65rem] font-black leading-[1.04] tracking-[-0.052em] sm:text-6xl lg:text-[4.15rem]"
          >
            {{ $t('Delo, ki ti ustreza.') }}
            <span class="text-brand-300">{{ $t('Pot, ki je tvoja.') }}</span>
          </h1>
          <p class="mt-6 max-w-xl text-base leading-7 text-slate-300 sm:text-lg">
            {{
              $t(
                'Od prvega študentskega dela do naslednjega velikega kariernega koraka — z jasnimi pogoji in preverjenimi podjetji.',
              )
            }}
          </p>

          <form
            class="mt-8 max-w-3xl rounded-2xl bg-white p-2.5 text-slate-900 shadow-[0_24px_70px_-24px_rgba(0,0,0,.75)]"
            :aria-label="$t('Iskanje dela')"
            @submit.prevent="submitSearch"
          >
            <fieldset class="mb-2 flex gap-1 border-b border-slate-100 px-1 pb-2">
              <legend class="sr-only">{{ $t('Vrsta dela') }}</legend>
              <label class="cursor-pointer">
                <input v-model="search.kind" class="peer sr-only" type="radio" value="career" />
                <span
                  class="block rounded-lg px-3 py-2 text-xs font-bold text-slate-500 transition peer-checked:bg-brand-50 peer-checked:text-brand-700"
                  >{{ $t('Karierna zaposlitev') }}</span
                >
              </label>
              <label class="cursor-pointer">
                <input v-model="search.kind" class="peer sr-only" type="radio" value="student" />
                <span
                  class="block rounded-lg px-3 py-2 text-xs font-bold text-slate-500 transition peer-checked:bg-brand-50 peer-checked:text-brand-700"
                  >{{ $t('Študentsko delo') }}</span
                >
              </label>
            </fieldset>
            <div class="grid gap-2 sm:grid-cols-[1.25fr_0.85fr_auto]">
              <label class="relative">
                <span class="sr-only">{{ $t('Naziv dela ali spretnost') }}</span>
                <svg
                  class="pointer-events-none absolute left-3.5 top-1/2 size-5 -translate-y-1/2 text-slate-400"
                  viewBox="0 0 24 24"
                  fill="none"
                  aria-hidden="true"
                >
                  <circle cx="11" cy="11" r="7" stroke="currentColor" stroke-width="1.8" />
                  <path
                    d="m16 16 4 4"
                    stroke="currentColor"
                    stroke-width="1.8"
                    stroke-linecap="round"
                  />
                </svg>
                <input
                  v-model="search.query"
                  class="form-input !border-transparent !bg-slate-50 !pl-11"
                  type="search"
                  :placeholder="$t('Naziv dela ali spretnost')"
                />
              </label>
              <label class="relative">
                <span class="sr-only">{{ $t('Lokacija') }}</span>
                <svg
                  class="pointer-events-none absolute left-3.5 top-1/2 size-5 -translate-y-1/2 text-slate-400"
                  viewBox="0 0 24 24"
                  fill="none"
                  aria-hidden="true"
                >
                  <path
                    d="M12 21s7-5.8 7-12a7 7 0 1 0-14 0c0 6.2 7 12 7 12Z"
                    stroke="currentColor"
                    stroke-width="1.8"
                  />
                  <circle cx="12" cy="9" r="2.3" stroke="currentColor" stroke-width="1.8" />
                </svg>
                <select
                  v-model="search.location"
                  class="form-input !border-transparent !bg-slate-50 !pl-11"
                >
                  <option value="">{{ $t('Vsa Slovenija') }}</option>
                  <option v-for="location in locations" :key="location.id" :value="location.slug">
                    {{ $t(location.name) }}
                  </option>
                </select>
              </label>
              <button class="btn-primary !min-h-12 sm:min-w-28" type="submit">
                {{ $t('Poišči delo') }}
                <svg class="size-4" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                  <path
                    d="m7 4 6 6-6 6"
                    stroke="currentColor"
                    stroke-width="2"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                  />
                </svg>
              </button>
            </div>
          </form>

          <div class="mt-6 flex flex-wrap gap-x-5 gap-y-2 text-xs font-semibold text-slate-400">
            <span class="inline-flex items-center gap-1.5">
              <svg
                class="size-4 text-emerald-400"
                viewBox="0 0 16 16"
                fill="none"
                aria-hidden="true"
              >
                <path
                  d="m3 8 3 3 7-7"
                  stroke="currentColor"
                  stroke-width="2"
                  stroke-linecap="round"
                  stroke-linejoin="round"
                />
              </svg>
              {{ $t('Brezplačno za iskalce') }}
            </span>
            <span class="inline-flex items-center gap-1.5">
              <svg
                class="size-4 text-emerald-400"
                viewBox="0 0 16 16"
                fill="none"
                aria-hidden="true"
              >
                <path
                  d="m3 8 3 3 7-7"
                  stroke="currentColor"
                  stroke-width="2"
                  stroke-linecap="round"
                  stroke-linejoin="round"
                />
              </svg>
              {{ $t('Zasebni profili') }}
            </span>
            <span class="inline-flex items-center gap-1.5">
              <svg
                class="size-4 text-emerald-400"
                viewBox="0 0 16 16"
                fill="none"
                aria-hidden="true"
              >
                <path
                  d="m3 8 3 3 7-7"
                  stroke="currentColor"
                  stroke-width="2"
                  stroke-linecap="round"
                  stroke-linejoin="round"
                />
              </svg>
              {{ $t('Jasni pogoji') }}
            </span>
          </div>
        </div>

        <div
          class="relative mx-auto hidden min-h-[450px] w-full max-w-md lg:block"
          aria-hidden="true"
        >
          <div
            class="absolute inset-x-7 top-8 rounded-[2rem] border border-white/15 bg-white/[0.08] p-6 shadow-2xl backdrop-blur-xl"
          >
            <div class="flex items-center justify-between">
              <div>
                <p class="text-xs font-bold uppercase tracking-[0.18em] text-brand-200">
                  {{ $t('Tvoja pot') }}
                </p>
                <p class="mt-1 text-xl font-extrabold">{{ $t('En profil. Dve izkušnji.') }}</p>
              </div>
              <div class="grid size-11 place-items-center rounded-2xl bg-coral-500 text-white">
                <svg class="size-5" viewBox="0 0 24 24" fill="none">
                  <path
                    d="M12 3v18m0-18L5 9m7-6 7 6"
                    stroke="currentColor"
                    stroke-width="2"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                  />
                </svg>
              </div>
            </div>
            <div class="mt-6 space-y-3">
              <div class="rounded-2xl bg-white p-4 text-slate-900 shadow-soft">
                <div class="flex items-center gap-3">
                  <span class="grid size-10 place-items-center rounded-xl bg-amber-50 text-xl"
                    >🎓</span
                  >
                  <div>
                    <p class="text-xs font-semibold text-slate-400">
                      {{ $t('Prilagodljiv začetek') }}
                    </p>
                    <p class="font-extrabold">{{ $t('Študentska dela') }}</p>
                  </div>
                  <span class="ml-auto text-brand-600">→</span>
                </div>
              </div>
              <div class="rounded-2xl bg-white p-4 text-slate-900 shadow-soft">
                <div class="flex items-center gap-3">
                  <span class="grid size-10 place-items-center rounded-xl bg-brand-50 text-xl"
                    >🚀</span
                  >
                  <div>
                    <p class="text-xs font-semibold text-slate-400">{{ $t('Prostor za rast') }}</p>
                    <p class="font-extrabold">{{ $t('Karierne zaposlitve') }}</p>
                  </div>
                  <span class="ml-auto text-brand-600">→</span>
                </div>
              </div>
            </div>
            <div
              class="mt-5 flex items-center gap-3 rounded-xl border border-white/10 bg-brand-950/50 px-4 py-3"
            >
              <div class="flex -space-x-2">
                <span class="size-7 rounded-full border-2 border-brand-950 bg-brand-300" />
                <span class="size-7 rounded-full border-2 border-brand-950 bg-coral-400" />
                <span class="size-7 rounded-full border-2 border-brand-950 bg-emerald-300" />
              </div>
              <p class="text-xs font-semibold text-brand-100">
                {{ $t('Povezujemo ljudi in priložnosti') }}
              </p>
            </div>
          </div>
          <div
            class="absolute -left-1 bottom-7 rounded-2xl border border-white/15 bg-brand-800/90 px-4 py-3 shadow-xl backdrop-blur"
          >
            <p class="text-xs font-bold text-brand-200">{{ $t('Pametni filtri') }}</p>
            <p class="mt-1 text-sm font-extrabold">{{ $t('Manj iskanja, boljši zadetki') }}</p>
          </div>
          <div
            class="absolute -right-3 bottom-20 grid size-24 place-items-center rounded-full border border-white/15 bg-coral-500 text-center text-xs font-black leading-4 shadow-2xl"
          >
            {{ $t('Zgrajeno') }}<br />{{ $t('za Slovenijo') }}
          </div>
        </div>
      </div>
    </section>

    <section class="border-b border-slate-100 bg-white py-8">
      <div class="page-container grid gap-5 text-center sm:grid-cols-3 sm:text-left">
        <div class="flex items-center justify-center gap-3 sm:justify-start">
          <span class="grid size-10 place-items-center rounded-xl bg-brand-50 text-brand-700"
            ><svg class="size-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
              <path
                d="m12 3 7 3v5c0 4.6-3 8.2-7 10-4-1.8-7-5.4-7-10V6l7-3Z"
                stroke="currentColor"
                stroke-width="1.8"
              />
              <path
                d="m9 12 2 2 4-5"
                stroke="currentColor"
                stroke-width="1.8"
                stroke-linecap="round"
                stroke-linejoin="round"
              /></svg
          ></span>
          <div>
            <p class="text-sm font-extrabold text-slate-900">{{ $t('Preverjena podjetja') }}</p>
            <p class="text-xs text-slate-500">{{ $t('Več zaupanja pri prijavi') }}</p>
          </div>
        </div>
        <div class="flex items-center justify-center gap-3 sm:justify-start">
          <span class="grid size-10 place-items-center rounded-xl bg-emerald-50 text-emerald-700"
            ><svg class="size-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
              <path
                d="M5 20V10m7 10V4m7 16v-7"
                stroke="currentColor"
                stroke-width="2"
                stroke-linecap="round"
              /></svg
          ></span>
          <div>
            <p class="text-sm font-extrabold text-slate-900">{{ $t('Pregledni pogoji') }}</p>
            <p class="text-xs text-slate-500">{{ $t('Plačilo, urnik in način dela') }}</p>
          </div>
        </div>
        <div class="flex items-center justify-center gap-3 sm:justify-start">
          <span class="grid size-10 place-items-center rounded-xl bg-amber-50 text-amber-700"
            ><svg class="size-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
              <path
                d="M7 11V8a5 5 0 0 1 10 0v3m-11 0h12v10H6V11Z"
                stroke="currentColor"
                stroke-width="1.8"
              /></svg
          ></span>
          <div>
            <p class="text-sm font-extrabold text-slate-900">{{ $t('Tvoji podatki so tvoji') }}</p>
            <p class="text-xs text-slate-500">{{ $t('Zasebnost po evropskih merilih') }}</p>
          </div>
        </div>
      </div>
    </section>

    <section class="bg-slate-50 py-20 sm:py-28">
      <div class="page-container">
        <div class="max-w-2xl">
          <span class="eyebrow">{{ $t('Izberi svojo pot') }}</span>
          <h2 class="mt-4 text-3xl font-black tracking-[-0.04em] text-slate-900 sm:text-4xl">
            {{ $t('Prava izkušnja za tvoj trenutek.') }}
          </h2>
          <p class="mt-4 leading-7 text-slate-600">
            {{
              $t(
                'Dve vrsti dela, ena kakovostna platforma. Vsaka pot ima svoje filtre, pogoje in način prijave.',
              )
            }}
          </p>
        </div>

        <div class="mt-10 grid gap-5 lg:grid-cols-2">
          <RouterLink
            to="/student-jobs"
            class="group relative overflow-hidden rounded-[1.75rem] border border-amber-200 bg-amber-50 p-7 text-slate-900 shadow-card transition hover:-translate-y-1 hover:shadow-soft sm:p-9"
          >
            <div
              class="absolute -right-12 -top-12 size-44 rounded-full bg-amber-200/60"
              aria-hidden="true"
            />
            <span
              class="relative grid size-12 place-items-center rounded-2xl bg-white text-2xl shadow-sm"
              >🎓</span
            >
            <p class="relative mt-8 text-xs font-black uppercase tracking-[0.16em] text-amber-700">
              {{ $t('Za dijake in študente') }}
            </p>
            <h3 class="relative mt-2 text-2xl font-black tracking-[-0.035em]">
              {{ $t('Delo, ki gre skupaj s študijem.') }}
            </h3>
            <p class="relative mt-3 max-w-md text-sm leading-6 text-slate-600">
              {{ $t('Urna postavka, urnik, trajanje in pogoji na prvi pogled. Brez ugibanja.') }}
            </p>
            <span
              class="relative mt-7 inline-flex items-center gap-2 text-sm font-extrabold text-amber-800"
              >{{ $t('Razišči študentska dela') }}
              <span class="transition group-hover:translate-x-1">→</span></span
            >
          </RouterLink>

          <RouterLink
            to="/career-jobs"
            class="group relative overflow-hidden rounded-[1.75rem] border border-brand-200 bg-brand-50 p-7 text-slate-900 shadow-card transition hover:-translate-y-1 hover:shadow-soft sm:p-9"
          >
            <div
              class="absolute -right-12 -top-12 size-44 rounded-full bg-brand-200/60"
              aria-hidden="true"
            />
            <span
              class="relative grid size-12 place-items-center rounded-2xl bg-white text-2xl shadow-sm"
              >🚀</span
            >
            <p class="relative mt-8 text-xs font-black uppercase tracking-[0.16em] text-brand-700">
              {{ $t('Za karierni razvoj') }}
            </p>
            <h3 class="relative mt-2 text-2xl font-black tracking-[-0.035em]">
              {{ $t('Delo, kjer lahko narediš več.') }}
            </h3>
            <p class="relative mt-3 max-w-md text-sm leading-6 text-slate-600">
              {{
                $t(
                  'Pogodba, plačni razpon, senioriteta in način dela — informacije za dobro odločitev.',
                )
              }}
            </p>
            <span
              class="relative mt-7 inline-flex items-center gap-2 text-sm font-extrabold text-brand-700"
              >{{ $t('Razišči karierne zaposlitve') }}
              <span class="transition group-hover:translate-x-1">→</span></span
            >
          </RouterLink>
        </div>
      </div>
    </section>

    <section class="bg-white py-20 sm:py-28">
      <div class="page-container">
        <div class="flex flex-col gap-5 sm:flex-row sm:items-end sm:justify-between">
          <div>
            <span class="eyebrow">{{ $t('Priljubljena področja') }}</span>
            <h2 class="mt-4 text-3xl font-black tracking-[-0.04em] text-slate-900 sm:text-4xl">
              {{ $t('Začni tam, kjer te zanima.') }}
            </h2>
          </div>
          <RouterLink class="btn-ghost self-start sm:self-auto" to="/career-jobs"
            >{{ $t('Vsa prosta mesta') }} <span aria-hidden="true">→</span></RouterLink
          >
        </div>

        <div class="mt-9 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
          <button
            v-for="category in categories"
            :key="category.slug"
            class="focus-ring group rounded-2xl border border-slate-200 bg-white p-4 text-left shadow-card transition hover:-translate-y-0.5 hover:border-brand-200 hover:bg-brand-50 sm:p-5"
            type="button"
            @click="openCategory(category.slug)"
          >
            <span
              class="grid size-10 place-items-center rounded-xl bg-slate-100 text-brand-700 transition group-hover:bg-white"
            >
              <svg
                v-if="category.icon === 'code'"
                class="size-5"
                viewBox="0 0 24 24"
                fill="none"
                aria-hidden="true"
              >
                <path
                  d="m8 8-4 4 4 4m8-8 4 4-4 4m-2-11-4 14"
                  stroke="currentColor"
                  stroke-width="1.8"
                  stroke-linecap="round"
                  stroke-linejoin="round"
                />
              </svg>
              <svg
                v-else-if="category.icon === 'chart'"
                class="size-5"
                viewBox="0 0 24 24"
                fill="none"
                aria-hidden="true"
              >
                <path
                  d="M5 20V10m7 10V4m7 16v-7"
                  stroke="currentColor"
                  stroke-width="2"
                  stroke-linecap="round"
                />
              </svg>
              <svg
                v-else-if="category.icon === 'cup'"
                class="size-5"
                viewBox="0 0 24 24"
                fill="none"
                aria-hidden="true"
              >
                <path
                  d="M5 5h12v6a6 6 0 0 1-12 0V5Zm12 2h2a2 2 0 0 1 0 4h-2M4 21h15"
                  stroke="currentColor"
                  stroke-width="1.8"
                  stroke-linecap="round"
                  stroke-linejoin="round"
                />
              </svg>
              <svg
                v-else-if="category.icon === 'briefcase'"
                class="size-5"
                viewBox="0 0 24 24"
                fill="none"
                aria-hidden="true"
              >
                <path
                  d="M4 8h16v11H4V8Zm5 0V5h6v3m-11 4h16"
                  stroke="currentColor"
                  stroke-width="1.8"
                  stroke-linejoin="round"
                />
              </svg>
              <svg
                v-else-if="category.icon === 'box'"
                class="size-5"
                viewBox="0 0 24 24"
                fill="none"
                aria-hidden="true"
              >
                <path
                  d="m4 7 8-4 8 4v10l-8 4-8-4V7Zm0 0 8 4 8-4m-8 4v10"
                  stroke="currentColor"
                  stroke-width="1.8"
                  stroke-linejoin="round"
                />
              </svg>
              <svg v-else class="size-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <path
                  d="m12 3 1.6 5.4L19 10l-5.4 1.6L12 17l-1.6-5.4L5 10l5.4-1.6L12 3Zm6 13 .8 2.2L21 19l-2.2.8L18 22l-.8-2.2L15 19l2.2-.8L18 16Z"
                  stroke="currentColor"
                  stroke-width="1.5"
                  stroke-linejoin="round"
                />
              </svg>
            </span>
            <span class="mt-5 block text-sm font-extrabold text-slate-800">{{
              $t(category.name)
            }}</span>
          </button>
        </div>
      </div>
    </section>

    <section class="bg-slate-50 py-20 sm:py-28">
      <div class="page-container grid gap-12 lg:grid-cols-[0.75fr_1.25fr] lg:items-center">
        <div>
          <span class="eyebrow">{{ $t('Preprosto od začetka') }}</span>
          <h2 class="mt-4 text-3xl font-black tracking-[-0.04em] text-slate-900 sm:text-4xl">
            {{ $t('Do dobre prijave v treh korakih.') }}
          </h2>
          <p class="mt-4 leading-7 text-slate-600">
            {{
              $t(
                'En urejen profil ti pomaga hitreje najti prave oglase in spremljati vse prijave na enem mestu.',
              )
            }}
          </p>
          <RouterLink class="btn-primary mt-7" to="/register">{{
            $t('Ustvari brezplačen račun')
          }}</RouterLink>
        </div>
        <ol class="grid gap-4 sm:grid-cols-3">
          <li class="rounded-2xl border border-slate-200 bg-white p-6 shadow-card">
            <span
              class="grid size-9 place-items-center rounded-xl bg-brand-600 text-sm font-black text-white"
              >1</span
            >
            <h3 class="mt-6 font-extrabold text-slate-900">{{ $t('Izberi svojo pot') }}</h3>
            <p class="mt-2 text-sm leading-6 text-slate-500">
              {{ $t('Študentski ali karierni profil, prilagojen tvojim ciljem.') }}
            </p>
          </li>
          <li class="rounded-2xl border border-slate-200 bg-white p-6 shadow-card">
            <span
              class="grid size-9 place-items-center rounded-xl bg-brand-600 text-sm font-black text-white"
              >2</span
            >
            <h3 class="mt-6 font-extrabold text-slate-900">{{ $t('Poišči pravi oglas') }}</h3>
            <p class="mt-2 text-sm leading-6 text-slate-500">
              {{ $t('Filtriraj po lokaciji, pogojih, urniku ali načinu dela.') }}
            </p>
          </li>
          <li class="rounded-2xl border border-slate-200 bg-white p-6 shadow-card">
            <span
              class="grid size-9 place-items-center rounded-xl bg-coral-500 text-sm font-black text-white"
              >3</span
            >
            <h3 class="mt-6 font-extrabold text-slate-900">{{ $t('Prijavi se zanesljivo') }}</h3>
            <p class="mt-2 text-sm leading-6 text-slate-500">
              {{ $t('Pošlji prijavo in spremljaj njen status brez izgubljenih e-pošt.') }}
            </p>
          </li>
        </ol>
      </div>
    </section>

    <section class="bg-white py-20 sm:py-24">
      <div
        class="page-container overflow-hidden rounded-[2rem] bg-brand-950 px-6 py-12 text-white shadow-soft sm:px-12 sm:py-14"
      >
        <div class="relative flex flex-col gap-8 lg:flex-row lg:items-center lg:justify-between">
          <div
            class="absolute -right-16 -top-28 size-64 rounded-full bg-brand-500/20 blur-3xl"
            aria-hidden="true"
          />
          <div class="relative max-w-2xl">
            <span class="eyebrow !text-coral-400">{{ $t('Za podjetja, ki gledajo naprej') }}</span>
            <h2 class="mt-4 text-3xl font-black tracking-[-0.04em] sm:text-4xl">
              {{ $t('Naj vaša naslednja odlična zaposlitev začne tukaj.') }}
            </h2>
            <p class="mt-4 leading-7 text-slate-300">
              {{
                $t(
                  'Objavite študentsko delo ali redno zaposlitev, uredite prijave in zgradite verodostojen profil podjetja.',
                )
              }}
            </p>
          </div>
          <div class="relative flex shrink-0 flex-col gap-3 sm:flex-row lg:flex-col">
            <RouterLink
              class="btn-primary !bg-white !text-brand-800 hover:!bg-brand-50"
              to="/register?role=employer"
              >{{ $t('Objavi prosto mesto') }}</RouterLink
            >
            <RouterLink
              class="btn-ghost !text-brand-100 hover:!bg-white/10 hover:!text-white"
              to="/employers"
              >{{ $t('Kako deluje za podjetja →') }}</RouterLink
            >
          </div>
        </div>
      </div>
    </section>
  </main>
</template>
