<script setup lang="ts">
import BrandLogo from './BrandLogo.vue'

const currentYear = new Date().getFullYear()
</script>

<template>
  <footer class="app-footer text-slate-200">
    <div class="page-container grid gap-10 py-12 md:grid-cols-[1.4fr_1fr_1fr] md:py-16">
      <div class="max-w-sm">
        <BrandLogo inverse />
        <p class="mt-5 text-sm leading-6 text-slate-300">
          {{
            $t(
              'Ena platforma za študentsko delo, naslednji karierni korak in boljše zaposlovanje v Sloveniji.',
            )
          }}
        </p>
        <div
          class="mt-5 inline-flex items-center gap-2 rounded-full border border-brand-800 bg-white/5 px-3 py-2 text-xs font-semibold text-brand-100"
        >
          <span class="size-2 rounded-full bg-emerald-400" aria-hidden="true" />
          {{ $t('Zasebnost in varnost sta privzeti') }}
        </div>
      </div>

      <nav :aria-label="$t('Iskalci dela')">
        <h2 class="text-sm font-bold text-white">{{ $t('Za iskalce dela') }}</h2>
        <ul class="mt-4 space-y-3 text-sm">
          <li>
            <RouterLink class="footer-link focus-ring" to="/student-jobs">{{
              $t('Študentska dela')
            }}</RouterLink>
          </li>
          <li>
            <RouterLink class="footer-link focus-ring" to="/career-jobs">{{
              $t('Karierne zaposlitve')
            }}</RouterLink>
          </li>
          <li>
            <RouterLink class="footer-link focus-ring" to="/register">{{
              $t('Ustvari profil')
            }}</RouterLink>
          </li>
        </ul>
      </nav>

      <nav :aria-label="$t('Podjetja in platforma')">
        <h2 class="text-sm font-bold text-white">{{ $t('DeloHub SI') }}</h2>
        <ul class="mt-4 space-y-3 text-sm">
          <li>
            <RouterLink class="footer-link focus-ring" to="/employers">{{
              $t('Za delodajalce')
            }}</RouterLink>
          </li>
          <li>
            <RouterLink class="footer-link focus-ring" to="/privacy">{{
              $t('Zasebnost')
            }}</RouterLink>
          </li>
          <li>
            <RouterLink class="footer-link focus-ring" to="/terms">{{
              $t('Pogoji uporabe')
            }}</RouterLink>
          </li>
          <li>
            <a class="footer-link focus-ring" href="mailto:pozdrav@delohub.si">{{
              $t('Kontakt')
            }}</a>
          </li>
        </ul>
      </nav>
    </div>
    <div class="border-t border-brand-900">
      <div
        class="page-container flex flex-col gap-2 py-5 text-xs text-slate-400 sm:flex-row sm:items-center sm:justify-between"
      >
        <p>{{ $t('© {year} DeloHub SI. Portfeljski projekt.', { year: currentYear }) }}</p>
        <p>{{ $t('Platforma ne izdaja napotnic in ni zaposlitveni posrednik.') }}</p>
      </div>
    </div>
  </footer>
</template>
