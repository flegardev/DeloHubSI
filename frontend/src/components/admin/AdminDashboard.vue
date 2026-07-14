<script setup lang="ts">
import { onMounted, ref } from 'vue'
import AdminAuditFeed from './AdminAuditFeed.vue'
import AdminCompanyQueue from './AdminCompanyQueue.vue'
import AdminJobQueue from './AdminJobQueue.vue'
import AdminOverviewCards from './AdminOverviewCards.vue'
import AdminOperationsPanel from './AdminOperationsPanel.vue'
import StatusPanel from '@/components/StatusPanel.vue'
import { ApiError } from '@/api/client'
import { adminApi } from '@/api/admin'
import type { AdminOverview } from '@/types/admin'
import { translate } from '@/i18n'

defineProps<{ userName: string }>()

type AdminTab = 'companies' | 'jobs' | 'audit' | 'operations'

const activeTab = ref<AdminTab>('companies')
const overview = ref<AdminOverview | null>(null)
const isLoadingOverview = ref(true)
const overviewError = ref('')
const auditFeed = ref<InstanceType<typeof AdminAuditFeed> | null>(null)

const tabs: Array<{ id: AdminTab; label: string; shortLabel: string }> = [
  { id: 'companies', label: 'Preverjanje podjetij', shortLabel: 'Podjetja' },
  { id: 'jobs', label: 'Moderiranje oglasov', shortLabel: 'Oglasi' },
  { id: 'audit', label: 'Revizijska sled', shortLabel: 'Sled' },
  { id: 'operations', label: 'Operativno upravljanje', shortLabel: 'Upravljanje' },
]

function activateAdjacentTab(event: KeyboardEvent, currentTab: AdminTab) {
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
  requestAnimationFrame(() => document.getElementById(`admin-tab-${nextTab.id}`)?.focus())
}

async function loadOverview() {
  isLoadingOverview.value = true
  overviewError.value = ''
  try {
    overview.value = await adminApi.getOverview()
  } catch (error) {
    overviewError.value =
      error instanceof ApiError
        ? error.message
        : translate('Pregleda moderiranja ni mogoče naložiti.')
  } finally {
    isLoadingOverview.value = false
  }
}

function handleModerated() {
  void loadOverview()
  void auditFeed.value?.reload()
}

onMounted(loadOverview)
</script>

<template>
  <main id="main-content" class="workspace-page min-h-[70vh] bg-slate-50 pb-20">
    <section
      class="workspace-hero border-b border-brand-900 bg-brand-950 py-10 text-white sm:py-14"
    >
      <div class="page-container flex flex-col gap-5 sm:flex-row sm:items-end sm:justify-between">
        <div>
          <span class="eyebrow !text-coral-400">{{ $t('Skrbniško središče') }}</span>
          <h1 class="mt-3 text-3xl font-black tracking-[-0.045em] sm:text-4xl">
            {{ $t('Moderiranje brez slepih peg.') }}
          </h1>
          <p class="mt-3 max-w-2xl text-sm leading-6 text-slate-300">
            {{
              $t(
                'Pozdravljeni, {name}. Preverite podjetja in oglase ter ohranite sled vsake odločitve.',
                {
                  name: userName,
                },
              )
            }}
          </p>
        </div>
        <span
          class="inline-flex w-fit rounded-full bg-white/10 px-4 py-2 text-xs font-bold text-brand-100"
        >
          {{ $t('Dostop samo za skrbnike') }}
        </span>
      </div>
    </section>

    <div class="page-container py-8">
      <StatusPanel v-if="isLoadingOverview" status="loading" />
      <StatusPanel
        v-else-if="overviewError"
        status="error"
        :title="$t('Pregleda ni mogoče naložiti')"
        :message="overviewError"
        @retry="loadOverview"
      />
      <AdminOverviewCards v-else-if="overview" :overview="overview" />

      <nav
        class="sticky top-24 z-20 mt-7 grid grid-cols-2 gap-1 rounded-2xl border border-slate-200 bg-white/95 p-1.5 shadow-card backdrop-blur-xl sm:grid-cols-4"
        :aria-label="$t('Skrbniška področja')"
        role="tablist"
      >
        <button
          v-for="tab in tabs"
          :id="`admin-tab-${tab.id}`"
          :key="tab.id"
          class="focus-ring min-h-11 rounded-xl px-2 text-sm font-extrabold transition sm:px-4"
          :class="
            activeTab === tab.id
              ? 'bg-brand-700 text-white shadow-sm'
              : 'text-slate-600 hover:bg-slate-50 hover:text-brand-700'
          "
          type="button"
          role="tab"
          :aria-selected="activeTab === tab.id"
          :aria-controls="`admin-panel-${tab.id}`"
          :tabindex="activeTab === tab.id ? 0 : -1"
          @click="activeTab = tab.id"
          @keydown="activateAdjacentTab($event, tab.id)"
        >
          <span class="sm:hidden">{{ $t(tab.shortLabel) }}</span>
          <span class="hidden sm:inline">{{ $t(tab.label) }}</span>
        </button>
      </nav>

      <div class="mt-6">
        <div
          v-show="activeTab === 'companies'"
          id="admin-panel-companies"
          role="tabpanel"
          aria-labelledby="admin-tab-companies"
        >
          <AdminCompanyQueue @moderated="handleModerated" />
        </div>
        <div
          v-show="activeTab === 'jobs'"
          id="admin-panel-jobs"
          role="tabpanel"
          aria-labelledby="admin-tab-jobs"
        >
          <AdminJobQueue @moderated="handleModerated" />
        </div>
        <div
          v-show="activeTab === 'audit'"
          id="admin-panel-audit"
          role="tabpanel"
          aria-labelledby="admin-tab-audit"
        >
          <AdminAuditFeed ref="auditFeed" />
        </div>
        <div
          v-if="activeTab === 'operations'"
          id="admin-panel-operations"
          role="tabpanel"
          aria-labelledby="admin-tab-operations"
        >
          <AdminOperationsPanel />
        </div>
      </div>
    </div>
  </main>
</template>
