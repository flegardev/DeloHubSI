<script setup lang="ts">
import { computed } from 'vue'
import { storeToRefs } from 'pinia'
import EmployerDashboard from '@/components/employer/EmployerDashboard.vue'
import EmployerMarketing from '@/components/employer/EmployerMarketing.vue'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const { isAuthenticated, status, token, user } = storeToRefs(auth)

const isResolvingSession = computed(
  () => status.value === 'loading' || (status.value === 'idle' && Boolean(token.value)),
)
const showDashboard = computed(() => isAuthenticated.value && user.value?.role === 'employer')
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
        {{ $t('Pripravljamo vaš delodajalski prostor ...') }}
      </p>
    </div>
  </main>
  <EmployerDashboard v-else-if="showDashboard && user" :user-name="user.name" />
  <EmployerMarketing v-else />
</template>
