<script setup lang="ts">
import { computed } from 'vue'
import { storeToRefs } from 'pinia'
import AdminDashboard from '@/components/admin/AdminDashboard.vue'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const { isAuthenticated, status, token, user } = storeToRefs(auth)

const isResolvingSession = computed(
  () => status.value === 'loading' || (status.value === 'idle' && Boolean(token.value)),
)
const isAdmin = computed(() => isAuthenticated.value && user.value?.role === 'admin')
</script>

<template>
  <main
    v-if="isResolvingSession"
    id="main-content"
    class="grid min-h-[65vh] place-items-center bg-slate-50 px-4 py-16"
    aria-live="polite"
    aria-busy="true"
  >
    <div class="text-center">
      <span
        class="mx-auto block size-9 animate-spin rounded-full border-3 border-brand-100 border-t-brand-600"
      />
      <p class="mt-4 text-sm font-bold text-slate-600">
        {{ $t('Preverjamo skrbniški dostop ...') }}
      </p>
    </div>
  </main>

  <AdminDashboard v-else-if="isAdmin && user" :user-name="user.name" />

  <main
    v-else
    id="main-content"
    class="grid min-h-[70vh] place-items-center bg-slate-50 px-4 py-16"
  >
    <section
      class="w-full max-w-xl rounded-[2rem] border border-slate-200 bg-white p-7 text-center shadow-soft sm:p-10"
    >
      <span class="mx-auto grid size-14 place-items-center rounded-2xl bg-brand-50 text-2xl"
        >⌁</span
      >
      <template v-if="!isAuthenticated">
        <span class="eyebrow mt-5">{{ $t('Skrbniški dostop') }}</span>
        <h1 class="mt-2 text-3xl font-black tracking-[-0.04em] text-slate-950">
          {{ $t('Prijava je obvezna') }}
        </h1>
        <p class="mx-auto mt-3 max-w-md text-sm leading-6 text-slate-500">
          {{ $t('Skrbniško središče vsebuje zaupne podatke moderiranja in revizijsko sled.') }}
        </p>
        <RouterLink
          class="btn-primary mt-6"
          :to="{ path: '/login', query: { redirect: '/admin' } }"
          >{{ $t('Skrbniška prijava') }}</RouterLink
        >
      </template>
      <template v-else>
        <span class="eyebrow mt-5">{{ $t('Dostop zavrnjen') }}</span>
        <h1 class="mt-2 text-3xl font-black tracking-[-0.04em] text-slate-950">
          {{ $t('Ta prostor je samo za skrbnike') }}
        </h1>
        <p class="mx-auto mt-3 max-w-md text-sm leading-6 text-slate-500">
          {{
            $t('Vaš {role} račun nima dostopa do moderacijskih podatkov.', {
              role: $t(user?.role === 'employer' ? 'delodajalski' : 'kandidatni'),
            })
          }}
        </p>
        <RouterLink
          class="btn-secondary mt-6"
          :to="user?.role === 'employer' ? '/employers' : '/candidate'"
          >{{ $t('Nazaj v moj prostor') }}</RouterLink
        >
      </template>
    </section>
  </main>
</template>
