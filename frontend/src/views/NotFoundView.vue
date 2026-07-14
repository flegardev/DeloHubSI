<template>
  <main
    id="main-content"
    class="grid min-h-[65vh] place-items-center bg-slate-50 px-4 py-20 text-center"
  >
    <div>
      <span
        class="mx-auto grid size-14 place-items-center rounded-2xl bg-brand-100 text-xl font-black text-brand-700"
        >404</span
      >
      <h1 class="mt-6 text-3xl font-black tracking-[-0.04em] text-slate-900">
        {{ $t('Te strani ni med prostimi mesti.') }}
      </h1>
      <p class="mx-auto mt-3 max-w-md leading-7 text-slate-500">
        {{ $t('Povezava je morda zastarela ali pa se je stran preselila.') }}
      </p>
      <RouterLink class="btn-primary mt-7" to="/">{{ $t('Nazaj na naslovnico') }}</RouterLink>
    </div>
  </main>
</template>
