<script setup lang="ts">
import AppFooter from '@/components/AppFooter.vue'
import AppHeader from '@/components/AppHeader.vue'
</script>

<template>
  <a
    class="focus-ring fixed left-3 top-3 z-[100] -translate-y-24 rounded-lg bg-white px-4 py-2 text-sm font-bold text-brand-700 shadow-soft transition focus:translate-y-0"
    href="#main-content"
  >
    {{ $t('Preskoči na vsebino') }}
  </a>
  <div class="flex min-h-screen flex-col">
    <AppHeader />
    <RouterView v-slot="{ Component }">
      <Transition name="route" mode="out-in">
        <component :is="Component" />
      </Transition>
    </RouterView>
    <AppFooter class="mt-auto" />
  </div>
</template>
