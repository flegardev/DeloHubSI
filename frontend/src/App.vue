<script setup lang="ts">
import AppFooter from '@/components/AppFooter.vue'
import AppHeader from '@/components/AppHeader.vue'
</script>

<template>
  <a class="skip-link" href="#main-content">
    {{ $t('Preskoči na vsebino') }}
  </a>
  <div class="app-shell flex flex-col">
    <AppHeader />
    <RouterView v-slot="{ Component }">
      <Transition name="route" mode="out-in">
        <component :is="Component" />
      </Transition>
    </RouterView>
    <AppFooter class="mt-auto" />
  </div>
</template>
