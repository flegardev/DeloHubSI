<script setup lang="ts">
defineProps<{
  eyebrow: string
  title: string
  summary: string
  updated: string
  sections: Array<{
    title: string
    paragraphs: string[]
    bullets?: string[]
  }>
}>()
</script>

<template>
  <main id="main-content" class="bg-slate-50 pb-20">
    <header class="border-b border-brand-900 bg-brand-950 py-12 text-white sm:py-16">
      <div class="page-container max-w-4xl">
        <span class="eyebrow !text-coral-400">{{ $t(eyebrow) }}</span>
        <h1 class="mt-4 text-4xl font-black tracking-[-0.045em] sm:text-5xl">{{ $t(title) }}</h1>
        <p class="mt-5 max-w-3xl text-base leading-7 text-slate-300">{{ $t(summary) }}</p>
        <p class="mt-5 text-xs font-bold uppercase tracking-wider text-brand-200">
          {{ $t('Zadnja posodobitev: {date}', { date: $t(updated) }) }}
        </p>
      </div>
    </header>

    <article
      class="page-container mt-8 max-w-4xl rounded-[1.75rem] border border-slate-200 bg-white p-6 shadow-card sm:p-10"
    >
      <section
        v-for="(section, index) in sections"
        :key="section.title"
        :class="index ? 'mt-9 border-t border-slate-100 pt-9' : ''"
      >
        <h2 class="text-2xl font-black tracking-[-0.03em] text-slate-950">
          {{ $t(section.title) }}
        </h2>
        <p
          v-for="paragraph in section.paragraphs"
          :key="paragraph"
          class="mt-4 text-sm leading-7 text-slate-600 sm:text-base"
        >
          {{ $t(paragraph) }}
        </p>
        <ul
          v-if="section.bullets"
          class="mt-4 space-y-3 text-sm leading-6 text-slate-600 sm:text-base"
        >
          <li v-for="bullet in section.bullets" :key="bullet" class="flex gap-3">
            <span class="mt-2 size-1.5 shrink-0 rounded-full bg-brand-500" aria-hidden="true" />
            <span>{{ $t(bullet) }}</span>
          </li>
        </ul>
      </section>

      <div class="mt-10 flex flex-wrap gap-3 border-t border-slate-100 pt-8">
        <RouterLink class="btn-secondary" to="/">{{ $t('Na domačo stran') }}</RouterLink>
        <a class="btn-ghost" href="mailto:pozdrav@delohub.si">{{ $t('Kontakt') }}</a>
      </div>
    </article>
  </main>
</template>
