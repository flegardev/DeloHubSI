<script setup lang="ts">
import type { AdminOverview } from '@/types/admin'

defineProps<{ overview: AdminOverview }>()
</script>

<template>
  <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3" :aria-label="$t('Pregled moderiranja')">
    <article class="rounded-2xl border border-amber-200 bg-white p-5 shadow-card">
      <p class="text-xs font-extrabold uppercase tracking-wider text-amber-700">
        {{ $t('Podjetja v pregledu') }}
      </p>
      <p class="mt-2 text-3xl font-black text-slate-950">{{ overview.pending_companies }}</p>
      <p class="mt-1 text-xs text-slate-500">{{ $t('Čakajo na odločitev') }}</p>
    </article>
    <article class="rounded-2xl border border-violet-200 bg-white p-5 shadow-card">
      <p class="text-xs font-extrabold uppercase tracking-wider text-violet-700">
        {{ $t('Oglasi v pregledu') }}
      </p>
      <p class="mt-2 text-3xl font-black text-slate-950">{{ overview.pending_jobs }}</p>
      <p class="mt-1 text-xs text-slate-500">{{ $t('Še niso javno vidni') }}</p>
    </article>
    <article class="rounded-2xl border border-emerald-200 bg-white p-5 shadow-card">
      <p class="text-xs font-extrabold uppercase tracking-wider text-emerald-700">
        {{ $t('Potrjena podjetja') }}
      </p>
      <p class="mt-2 text-3xl font-black text-slate-950">{{ overview.verified_companies }}</p>
      <p class="mt-1 text-xs text-slate-500">{{ $t('Preverjeni delodajalci') }}</p>
    </article>
    <article class="rounded-2xl border border-brand-200 bg-white p-5 shadow-card">
      <p class="text-xs font-extrabold uppercase tracking-wider text-brand-700">
        {{ $t('Odobreni oglasi') }}
      </p>
      <p class="mt-2 text-3xl font-black text-slate-950">{{ overview.approved_jobs }}</p>
      <p class="mt-1 text-xs text-slate-500">{{ $t('Zaključeni pregledi') }}</p>
    </article>
    <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-card">
      <p class="text-xs font-extrabold uppercase tracking-wider text-slate-500">
        {{ $t('Vsi uporabniki') }}
      </p>
      <p class="mt-2 text-3xl font-black text-slate-950">{{ overview.total_users ?? 0 }}</p>
      <p class="mt-1 text-xs text-slate-500">{{ $t('Registrirani računi') }}</p>
    </article>
    <article class="rounded-2xl border border-cyan-200 bg-white p-5 shadow-card">
      <p class="text-xs font-extrabold uppercase tracking-wider text-cyan-700">
        {{ $t('Današnji zapisi') }}
      </p>
      <p class="mt-2 text-3xl font-black text-slate-950">{{ overview.audit_logs_today ?? 0 }}</p>
      <p class="mt-1 text-xs text-slate-500">{{ $t('Dogodki v revizijski sledi') }}</p>
    </article>
  </section>
</template>
