<script setup lang="ts">
import { ref } from 'vue'
import AdminReportsPanel from './AdminReportsPanel.vue'
import AdminPrivacyRequestsPanel from './AdminPrivacyRequestsPanel.vue'
import AdminSettingsPanel from './AdminSettingsPanel.vue'
import AdminSystemPanel from './AdminSystemPanel.vue'
import AdminTaxonomiesPanel from './AdminTaxonomiesPanel.vue'
import AdminUsersPanel from './AdminUsersPanel.vue'

type OperationsTab = 'reports' | 'privacy' | 'users' | 'taxonomies' | 'settings' | 'system'

const activeTab = ref<OperationsTab>('reports')
const tabs: Array<{ id: OperationsTab; label: string; shortLabel: string }> = [
  { id: 'reports', label: 'Prijave kršitev', shortLabel: 'Prijave' },
  { id: 'privacy', label: 'Zahteve za zasebnost', shortLabel: 'Zasebnost' },
  { id: 'users', label: 'Uporabniški računi', shortLabel: 'Uporabniki' },
  { id: 'taxonomies', label: 'Šifranti platforme', shortLabel: 'Šifranti' },
  { id: 'settings', label: 'Nastavitve platforme', shortLabel: 'Nastavitve' },
  { id: 'system', label: 'Stanje sistema', shortLabel: 'Sistem' },
]

function activateAdjacentTab(event: KeyboardEvent, currentTab: OperationsTab) {
  if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return

  event.preventDefault()
  const currentIndex = tabs.findIndex((tab) => tab.id === currentTab)
  const nextIndex =
    event.key === 'Home'
      ? 0
      : event.key === 'End'
        ? tabs.length - 1
        : (currentIndex + (event.key === 'ArrowRight' ? 1 : -1) + tabs.length) % tabs.length
  const nextTab = tabs[nextIndex]
  if (!nextTab) return

  activeTab.value = nextTab.id
  requestAnimationFrame(() => document.getElementById(`operations-tab-${nextTab.id}`)?.focus())
}
</script>

<template>
  <div>
    <nav
      class="grid grid-cols-2 gap-1 rounded-2xl border border-slate-200 bg-white p-1.5 shadow-card sm:grid-cols-3 xl:grid-cols-6"
      :aria-label="$t('Operativna področja')"
      role="tablist"
    >
      <button
        v-for="tab in tabs"
        :id="'operations-tab-' + tab.id"
        :key="tab.id"
        class="focus-ring min-h-11 rounded-xl px-2 text-sm font-extrabold transition sm:px-3"
        :class="
          activeTab === tab.id
            ? 'bg-brand-700 text-white shadow-sm'
            : 'text-slate-600 hover:bg-slate-50 hover:text-brand-700'
        "
        type="button"
        role="tab"
        :aria-selected="activeTab === tab.id"
        :aria-controls="'operations-panel-' + tab.id"
        :tabindex="activeTab === tab.id ? 0 : -1"
        @click="activeTab = tab.id"
        @keydown="activateAdjacentTab($event, tab.id)"
      >
        <span class="sm:hidden">{{ $t(tab.shortLabel) }}</span>
        <span class="hidden sm:inline">{{ $t(tab.label) }}</span>
      </button>
    </nav>

    <div class="mt-5">
      <div
        v-if="activeTab === 'reports'"
        id="operations-panel-reports"
        role="tabpanel"
        aria-labelledby="operations-tab-reports"
      >
        <AdminReportsPanel />
      </div>
      <div
        v-else-if="activeTab === 'privacy'"
        id="operations-panel-privacy"
        role="tabpanel"
        aria-labelledby="operations-tab-privacy"
      >
        <AdminPrivacyRequestsPanel />
      </div>
      <div
        v-else-if="activeTab === 'users'"
        id="operations-panel-users"
        role="tabpanel"
        aria-labelledby="operations-tab-users"
      >
        <AdminUsersPanel />
      </div>
      <div
        v-else-if="activeTab === 'taxonomies'"
        id="operations-panel-taxonomies"
        role="tabpanel"
        aria-labelledby="operations-tab-taxonomies"
      >
        <AdminTaxonomiesPanel />
      </div>
      <div
        v-else-if="activeTab === 'settings'"
        id="operations-panel-settings"
        role="tabpanel"
        aria-labelledby="operations-tab-settings"
      >
        <AdminSettingsPanel />
      </div>
      <div
        v-else-if="activeTab === 'system'"
        id="operations-panel-system"
        role="tabpanel"
        aria-labelledby="operations-tab-system"
      >
        <AdminSystemPanel />
      </div>
    </div>
  </div>
</template>
