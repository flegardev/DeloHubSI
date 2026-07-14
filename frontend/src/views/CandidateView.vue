<script setup lang="ts">
import { computed } from 'vue'
import { storeToRefs } from 'pinia'
import CandidateDashboard from '@/components/candidate/CandidateDashboard.vue'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const { isAuthenticated, status, token, user } = storeToRefs(auth)

const isResolvingSession = computed(
  () => status.value === 'loading' || (status.value === 'idle' && Boolean(token.value)),
)
const isCandidate = computed(() => isAuthenticated.value && user.value?.role === 'candidate')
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
        {{ $t('Pripravljamo vaš kandidatni prostor ...') }}
      </p>
    </div>
  </main>

  <CandidateDashboard
    v-else-if="isCandidate && user"
    :user-name="user.name"
    :email-verified="user.email_verified"
    :processing-restricted-at="user.processing_restricted_at"
  />

  <main
    v-else
    id="main-content"
    class="grid min-h-[70vh] place-items-center bg-slate-50 px-4 py-16"
  >
    <section
      class="w-full max-w-xl rounded-[2rem] border border-slate-200 bg-white p-7 text-center shadow-soft sm:p-10"
    >
      <span class="mx-auto grid size-14 place-items-center rounded-2xl bg-brand-50 text-2xl"
        >✦</span
      >
      <template v-if="!isAuthenticated">
        <span class="eyebrow mt-5">{{ $t('Kandidatni prostor') }}</span>
        <h1 class="mt-2 text-3xl font-black tracking-[-0.04em] text-slate-950">
          {{ $t('Prijavite se za varen dostop') }}
        </h1>
        <p class="mx-auto mt-3 max-w-md text-sm leading-6 text-slate-500">
          {{ $t('Vaš profil, življenjepisi in prijave so zasebni ter dostopni samo vam.') }}
        </p>
        <div class="mt-6 flex flex-col justify-center gap-3 sm:flex-row">
          <RouterLink
            class="btn-primary"
            :to="{ path: '/login', query: { redirect: '/candidate' } }"
          >
            {{ $t('Prijava') }}
          </RouterLink>
          <RouterLink class="btn-secondary" to="/register">{{
            $t('Ustvari kandidatni račun')
          }}</RouterLink>
        </div>
      </template>
      <template v-else>
        <span class="eyebrow mt-5">{{ $t('Napačen tip računa') }}</span>
        <h1 class="mt-2 text-3xl font-black tracking-[-0.04em] text-slate-950">
          {{ $t('Ta prostor je namenjen kandidatom') }}
        </h1>
        <p class="mx-auto mt-3 max-w-md text-sm leading-6 text-slate-500">
          {{
            $t('Trenutno ste prijavljeni z {role} računom.', {
              role: $t(user?.role === 'employer' ? 'delodajalskim' : 'skrbniškim'),
            })
          }}
        </p>
        <RouterLink v-if="user?.role === 'employer'" class="btn-primary mt-6" to="/employers">
          {{ $t('Odpri delodajalski prostor') }}
        </RouterLink>
        <RouterLink v-else class="btn-secondary mt-6" to="/">{{
          $t('Na domačo stran')
        }}</RouterLink>
      </template>
    </section>
  </main>
</template>
