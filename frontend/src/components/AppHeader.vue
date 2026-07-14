<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { storeToRefs } from 'pinia'
import { useRoute } from 'vue-router'
import BrandLogo from './BrandLogo.vue'
import LanguageSwitcher from './LanguageSwitcher.vue'
import { useAuthStore } from '@/stores/auth'

const route = useRoute()
const auth = useAuthStore()
const { isAuthenticated, user } = storeToRefs(auth)
const isMenuOpen = ref(false)
const isLoggingOut = ref(false)
const menuButton = ref<HTMLButtonElement | null>(null)
const menuPanel = ref<HTMLElement | null>(null)
const drawerCloseButton = ref<HTMLButtonElement | null>(null)

const navigation = [
  { label: 'Študentska dela', to: '/student-jobs' },
  { label: 'Karierne zaposlitve', to: '/career-jobs' },
  { label: 'Za delodajalce', to: '/employers' },
]

const visibleNavigation = computed(() =>
  navigation.filter((item) => !(item.to === '/employers' && user.value?.role === 'employer')),
)

const workspace = computed(() => {
  if (user.value?.role === 'candidate') return { label: 'Moj profil', to: '/candidate' }
  if (user.value?.role === 'employer') return { label: 'Nadzorna plošča', to: '/employers' }
  if (user.value?.role === 'admin') return { label: 'Moderiranje', to: '/admin' }
  return null
})

const mobileWorkspace = computed(() => {
  if (user.value?.role === 'candidate') return { label: 'Moj kandidatni prostor', to: '/candidate' }
  if (user.value?.role === 'employer') return { label: 'Nadzorna plošča', to: '/employers' }
  if (user.value?.role === 'admin') return { label: 'Skrbniško središče', to: '/admin' }
  return null
})

const userInitials = computed(() =>
  (user.value?.name ?? '')
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0])
    .join('')
    .toUpperCase(),
)

function focusableDrawerElements(): HTMLElement[] {
  if (!menuPanel.value) return []
  return Array.from(
    menuPanel.value.querySelectorAll<HTMLElement>(
      'a[href], button:not(:disabled), input:not(:disabled), select:not(:disabled), textarea:not(:disabled), [tabindex]:not([tabindex="-1"])',
    ),
  )
}

async function openMenu() {
  if (isMenuOpen.value) return
  isMenuOpen.value = true
  document.body.classList.add('has-mobile-drawer')
  await nextTick()
  drawerCloseButton.value?.focus()
}

function closeMenu(restoreFocus = true) {
  if (!isMenuOpen.value) return
  isMenuOpen.value = false
  document.body.classList.remove('has-mobile-drawer')
  if (restoreFocus) void nextTick(() => menuButton.value?.focus())
}

function toggleMenu() {
  if (isMenuOpen.value) closeMenu()
  else void openMenu()
}

function onEscape(event: KeyboardEvent) {
  if (event.key !== 'Escape' || !isMenuOpen.value) return
  event.preventDefault()
  closeMenu()
}

function onDrawerKeydown(event: KeyboardEvent) {
  if (event.key !== 'Tab') return

  const elements = focusableDrawerElements()
  if (!elements.length) {
    event.preventDefault()
    return
  }

  const first = elements[0]!
  const last = elements.at(-1)!
  const active = document.activeElement

  if (event.shiftKey && (active === first || !menuPanel.value?.contains(active))) {
    event.preventDefault()
    last.focus()
  } else if (!event.shiftKey && active === last) {
    event.preventDefault()
    first.focus()
  }
}

function onResize() {
  if (window.innerWidth >= 1024) closeMenu(false)
}

async function logout() {
  if (isLoggingOut.value) return
  isLoggingOut.value = true
  closeMenu()
  try {
    await auth.logout()
  } finally {
    isLoggingOut.value = false
  }
}

watch(
  () => route.fullPath,
  () => closeMenu(false),
)

onMounted(() => {
  window.addEventListener('keydown', onEscape)
  window.addEventListener('resize', onResize)
})

onBeforeUnmount(() => {
  window.removeEventListener('keydown', onEscape)
  window.removeEventListener('resize', onResize)
  document.body.classList.remove('has-mobile-drawer')
})
</script>

<template>
  <header class="app-header sticky top-0 z-50">
    <div
      class="page-container flex h-[var(--app-header-height)] items-center justify-between gap-4"
    >
      <BrandLogo />

      <nav class="hidden items-center gap-1 lg:flex" :aria-label="$t('Glavna navigacija')">
        <RouterLink
          v-for="item in visibleNavigation"
          :key="item.to"
          :to="item.to"
          class="app-nav-link focus-ring"
          active-class="app-nav-link-active"
        >
          {{ $t(item.label) }}
        </RouterLink>
      </nav>

      <div class="hidden items-center gap-1.5 lg:flex">
        <LanguageSwitcher />
        <template v-if="isAuthenticated">
          <RouterLink
            v-if="user && !user.email_verified"
            class="btn-ghost !text-amber-800"
            to="/verify-email"
            active-class="!bg-amber-50"
          >
            {{ $t('Potrdi e-pošto') }}
          </RouterLink>
          <RouterLink
            v-if="workspace"
            class="btn-ghost"
            :to="workspace.to"
            active-class="!bg-brand-50 !text-brand-700"
          >
            {{ $t(workspace.label) }}
          </RouterLink>
          <span
            class="ml-1 inline-flex min-w-0 items-center gap-2 rounded-full border border-slate-200 bg-slate-50 py-1 pl-1 pr-3"
            :aria-label="$t('Prijavljeni kot {name}', { name: user?.name })"
            :title="user?.name"
          >
            <span
              class="grid size-8 shrink-0 place-items-center rounded-full bg-brand-100 text-xs font-black text-brand-800"
              aria-hidden="true"
            >
              {{ userInitials }}
            </span>
            <span class="max-w-28 truncate text-sm font-semibold text-slate-700">{{
              user?.name
            }}</span>
          </span>
          <button
            class="btn-ghost"
            type="button"
            :disabled="isLoggingOut"
            :aria-busy="isLoggingOut"
            @click="logout"
          >
            {{ $t('Odjava') }}
          </button>
        </template>
        <template v-else>
          <RouterLink class="btn-ghost" to="/login">{{ $t('Prijava') }}</RouterLink>
          <RouterLink class="btn-primary !px-4" to="/register">{{
            $t('Ustvari račun')
          }}</RouterLink>
        </template>
      </div>

      <button
        ref="menuButton"
        class="focus-ring grid size-11 place-items-center rounded-xl border border-slate-300 bg-white text-slate-800 shadow-sm lg:hidden"
        type="button"
        :aria-expanded="isMenuOpen"
        aria-controls="mobile-navigation"
        :aria-label="isMenuOpen ? $t('Zapri meni') : $t('Odpri meni')"
        @click="toggleMenu"
      >
        <svg class="size-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
          <path
            d="M4 7h16M4 12h16M4 17h16"
            stroke="currentColor"
            stroke-width="2"
            stroke-linecap="round"
          />
        </svg>
      </button>
    </div>
  </header>

  <Teleport to="body">
    <Transition name="mobile-drawer">
      <div v-if="isMenuOpen" class="fixed inset-0 z-[70] lg:hidden">
        <div
          class="absolute inset-0 bg-slate-950/55 backdrop-blur-sm"
          aria-hidden="true"
          @click="closeMenu()"
        />
        <aside
          id="mobile-navigation"
          ref="menuPanel"
          class="mobile-drawer-panel relative ml-auto flex h-full w-[min(90vw,24rem)] flex-col overflow-y-auto border-l border-slate-200 bg-white shadow-float"
          role="dialog"
          aria-modal="true"
          :aria-label="$t('Mobilna navigacija')"
          @keydown="onDrawerKeydown"
        >
          <div
            class="flex min-h-[var(--app-header-height)] items-center justify-between border-b border-slate-200 px-5"
          >
            <BrandLogo />
            <button
              ref="drawerCloseButton"
              class="focus-ring grid size-11 place-items-center rounded-xl border border-slate-300 bg-white text-slate-800"
              type="button"
              :aria-label="$t('Zapri meni')"
              @click="closeMenu()"
            >
              <svg class="size-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <path
                  d="m6 6 12 12M18 6 6 18"
                  stroke="currentColor"
                  stroke-width="2"
                  stroke-linecap="round"
                />
              </svg>
            </button>
          </div>

          <nav class="flex flex-1 flex-col gap-1 px-5 py-5" :aria-label="$t('Mobilna navigacija')">
            <RouterLink
              v-for="item in visibleNavigation"
              :key="item.to"
              :to="item.to"
              class="focus-ring flex min-h-12 items-center rounded-xl px-4 text-sm font-bold text-slate-700 hover:bg-brand-50 hover:text-brand-800"
              active-class="bg-brand-50 text-brand-800 shadow-[inset_3px_0_0_#2948ce]"
              @click="closeMenu(false)"
            >
              {{ $t(item.label) }}
            </RouterLink>

            <div class="my-3 h-px bg-slate-200" aria-hidden="true" />
            <LanguageSwitcher class="mb-2 self-start" />

            <template v-if="isAuthenticated">
              <div class="mb-2 flex items-center gap-3 rounded-2xl bg-slate-50 p-3">
                <span
                  class="grid size-10 shrink-0 place-items-center rounded-full bg-brand-100 text-sm font-black text-brand-800"
                  aria-hidden="true"
                >
                  {{ userInitials }}
                </span>
                <span class="min-w-0">
                  <span class="block text-xs font-semibold text-slate-600">{{
                    $t('Prijavljeni kot {name}', { name: user?.name })
                  }}</span>
                  <span class="mt-0.5 block truncate text-sm font-black text-slate-900">{{
                    user?.name
                  }}</span>
                </span>
              </div>
              <RouterLink
                v-if="user && !user.email_verified"
                class="btn-secondary w-full !border-amber-300 !text-amber-900"
                to="/verify-email"
                @click="closeMenu(false)"
              >
                {{ $t('Potrdi e-poštni naslov') }}
              </RouterLink>
              <RouterLink
                v-if="mobileWorkspace"
                class="btn-secondary w-full"
                :to="mobileWorkspace.to"
                @click="closeMenu(false)"
              >
                {{ $t(mobileWorkspace.label) }}
              </RouterLink>
              <button
                class="btn-secondary w-full"
                type="button"
                :disabled="isLoggingOut"
                :aria-busy="isLoggingOut"
                @click="logout"
              >
                {{ $t('Odjava') }}
              </button>
            </template>
            <template v-else>
              <RouterLink class="btn-secondary" to="/login" @click="closeMenu(false)">{{
                $t('Prijava')
              }}</RouterLink>
              <RouterLink class="btn-primary" to="/register" @click="closeMenu(false)">{{
                $t('Ustvari račun')
              }}</RouterLink>
            </template>
          </nav>
        </aside>
      </div>
    </Transition>
  </Teleport>
</template>
