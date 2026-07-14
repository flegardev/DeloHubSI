<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { storeToRefs } from 'pinia'
import { useRoute } from 'vue-router'
import BrandLogo from './BrandLogo.vue'
import LanguageSwitcher from './LanguageSwitcher.vue'
import { useAuthStore } from '@/stores/auth'

const route = useRoute()
const auth = useAuthStore()
const { isAuthenticated, user } = storeToRefs(auth)
const isMenuOpen = ref(false)

const navigation = [
  { label: 'Študentska dela', to: '/student-jobs' },
  { label: 'Karierne zaposlitve', to: '/career-jobs' },
  { label: 'Za delodajalce', to: '/employers' },
]

function closeMenu() {
  isMenuOpen.value = false
}

function onEscape(event: KeyboardEvent) {
  if (event.key === 'Escape') closeMenu()
}

watch(() => route.fullPath, closeMenu)
onMounted(() => window.addEventListener('keydown', onEscape))
onBeforeUnmount(() => window.removeEventListener('keydown', onEscape))
</script>

<template>
  <header class="sticky top-0 z-50 border-b border-slate-200/80 bg-white/95 backdrop-blur-xl">
    <div class="page-container flex h-[4.5rem] items-center justify-between gap-4">
      <BrandLogo />

      <nav class="hidden items-center gap-1 lg:flex" :aria-label="$t('Glavna navigacija')">
        <RouterLink
          v-for="item in navigation"
          :key="item.to"
          :to="item.to"
          class="focus-ring rounded-lg px-3 py-2 text-sm font-semibold text-slate-600 transition hover:bg-slate-50 hover:text-brand-700"
          active-class="!bg-brand-50 !text-brand-700"
        >
          {{ $t(item.label) }}
        </RouterLink>
      </nav>

      <div class="hidden items-center gap-1.5 lg:flex">
        <LanguageSwitcher />
        <template v-if="isAuthenticated">
          <RouterLink
            v-if="user && !user.email_verified"
            class="btn-ghost !text-amber-700"
            to="/verify-email"
            active-class="!bg-amber-50"
          >
            {{ $t('Potrdi e-pošto') }}
          </RouterLink>
          <RouterLink
            v-if="user?.role === 'candidate'"
            class="btn-ghost"
            to="/candidate"
            active-class="!bg-brand-50 !text-brand-700"
          >
            {{ $t('Moj profil') }}
          </RouterLink>
          <RouterLink
            v-else-if="user?.role === 'employer'"
            class="btn-ghost"
            to="/employers"
            active-class="!bg-brand-50 !text-brand-700"
          >
            {{ $t('Nadzorna plošča') }}
          </RouterLink>
          <RouterLink
            v-else-if="user?.role === 'admin'"
            class="btn-ghost"
            to="/admin"
            active-class="!bg-brand-50 !text-brand-700"
          >
            {{ $t('Moderiranje') }}
          </RouterLink>
          <span class="mr-1 max-w-36 truncate text-sm font-semibold text-slate-600">{{
            $t('Živjo, {name}', { name: user?.name })
          }}</span>
          <button class="btn-ghost" type="button" @click="auth.logout">
            {{ $t('Odjava') }}
          </button>
        </template>
        <template v-else>
          <RouterLink class="btn-ghost" to="/login">{{ $t('Prijava') }}</RouterLink>
          <RouterLink class="btn-primary !min-h-10 !px-4" to="/register">{{
            $t('Ustvari račun')
          }}</RouterLink>
        </template>
      </div>

      <button
        class="focus-ring grid size-11 place-items-center rounded-xl border border-slate-200 text-slate-700 lg:hidden"
        type="button"
        :aria-expanded="isMenuOpen"
        aria-controls="mobile-navigation"
        :aria-label="isMenuOpen ? $t('Zapri meni') : $t('Odpri meni')"
        @click="isMenuOpen = !isMenuOpen"
      >
        <svg v-if="!isMenuOpen" class="size-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
          <path
            d="M4 7h16M4 12h16M4 17h16"
            stroke="currentColor"
            stroke-width="2"
            stroke-linecap="round"
          />
        </svg>
        <svg v-else class="size-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
          <path
            d="m6 6 12 12M18 6 6 18"
            stroke="currentColor"
            stroke-width="2"
            stroke-linecap="round"
          />
        </svg>
      </button>
    </div>

    <div
      v-if="isMenuOpen"
      id="mobile-navigation"
      class="border-t border-slate-100 bg-white px-4 pb-5 pt-3 shadow-soft lg:hidden"
    >
      <nav class="mx-auto flex max-w-xl flex-col gap-1" :aria-label="$t('Mobilna navigacija')">
        <RouterLink
          v-for="item in navigation"
          :key="item.to"
          :to="item.to"
          class="focus-ring rounded-xl px-3 py-3 text-sm font-semibold text-slate-700 hover:bg-brand-50"
          active-class="bg-brand-50 text-brand-700"
        >
          {{ $t(item.label) }}
        </RouterLink>
        <div class="my-2 h-px bg-slate-100" />
        <LanguageSwitcher class="mb-2 self-start" />
        <template v-if="isAuthenticated">
          <span class="px-3 py-2 text-sm text-slate-500">{{
            $t('Prijavljeni kot {name}', { name: user?.name })
          }}</span>
          <RouterLink
            v-if="user && !user.email_verified"
            class="btn-secondary w-full !border-amber-200 !text-amber-800"
            to="/verify-email"
          >
            {{ $t('Potrdi e-poštni naslov') }}
          </RouterLink>
          <RouterLink
            v-if="user?.role === 'candidate'"
            class="btn-secondary w-full"
            to="/candidate"
          >
            {{ $t('Moj kandidatni prostor') }}
          </RouterLink>
          <RouterLink
            v-else-if="user?.role === 'employer'"
            class="btn-secondary w-full"
            to="/employers"
          >
            {{ $t('Nadzorna plošča') }}
          </RouterLink>
          <RouterLink v-else-if="user?.role === 'admin'" class="btn-secondary w-full" to="/admin">
            {{ $t('Skrbniško središče') }}
          </RouterLink>
          <button class="btn-secondary w-full" type="button" @click="auth.logout">
            {{ $t('Odjava') }}
          </button>
        </template>
        <template v-else>
          <RouterLink class="btn-secondary mt-1" to="/login">{{ $t('Prijava') }}</RouterLink>
          <RouterLink class="btn-primary" to="/register">{{ $t('Ustvari račun') }}</RouterLink>
        </template>
      </nav>
    </div>
  </header>
</template>
