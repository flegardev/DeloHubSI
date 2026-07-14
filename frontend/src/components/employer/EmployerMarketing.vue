<template>
  <main id="main-content">
    <section class="relative overflow-hidden bg-brand-950 pb-20 pt-16 text-white sm:pb-28 sm:pt-24">
      <div
        class="pointer-events-none absolute -right-56 -top-56 size-[620px] rounded-full bg-brand-500/25 blur-3xl"
        aria-hidden="true"
      />
      <div class="page-container relative grid items-center gap-14 lg:grid-cols-[0.9fr_1.1fr]">
        <div>
          <span class="eyebrow !text-coral-400">{{ $t('DeloHub za delodajalce') }}</span>
          <h1 class="mt-5 text-4xl font-black leading-[1.06] tracking-[-0.05em] sm:text-6xl">
            {{ $t('Od objave do prave osebe.') }}
            <span class="text-brand-300">{{ $t('Brez kaosa.') }}</span>
          </h1>
          <p class="mt-6 max-w-xl text-lg leading-8 text-slate-300">
            {{
              $t(
                'Objavite študentsko delo ali redno zaposlitev, vodite prijave in sodelujte z ekipo v enem preglednem prostoru.',
              )
            }}
          </p>
          <div class="mt-8 flex flex-col gap-3 sm:flex-row">
            <RouterLink
              class="btn-primary !bg-white !text-brand-800 hover:!bg-brand-50"
              to="/register?role=employer"
            >
              {{ $t('Ustvari profil podjetja') }}
            </RouterLink>
            <a
              class="btn-ghost !text-brand-100 hover:!bg-white/10 hover:!text-white"
              href="mailto:prodaja@delohub.si"
              >{{ $t('Pogovorimo se →') }}</a
            >
          </div>
          <p class="mt-5 text-xs font-semibold text-slate-400">
            {{ $t('Objava oglasov bo na voljo po preverjanju podjetja.') }}
          </p>
        </div>

        <div
          class="relative mx-auto w-full max-w-2xl rounded-[1.75rem] border border-white/15 bg-white/[0.07] p-3 shadow-2xl backdrop-blur sm:p-5"
          :aria-label="$t('Predogled nadzorne plošče')"
        >
          <div class="overflow-hidden rounded-2xl bg-slate-50 text-slate-900 shadow-2xl">
            <div
              class="flex items-center justify-between border-b border-slate-200 bg-white px-4 py-3 sm:px-5"
            >
              <div class="flex items-center gap-2">
                <span class="size-2.5 rounded-full bg-rose-400" /><span
                  class="size-2.5 rounded-full bg-amber-400"
                /><span class="size-2.5 rounded-full bg-emerald-400" />
              </div>
              <span
                class="rounded-md bg-slate-100 px-2.5 py-1 text-[0.65rem] font-bold text-slate-500"
                >{{ $t('Nadzorna plošča') }}</span
              >
            </div>
            <div class="grid grid-cols-[60px_1fr] sm:grid-cols-[150px_1fr]">
              <aside class="border-r border-slate-200 bg-slate-950 p-3 sm:p-4">
                <div class="mx-auto size-8 rounded-lg bg-brand-500 sm:mx-0" />
                <div class="mt-7 space-y-2">
                  <div class="h-7 rounded-lg bg-white/10" />
                  <div class="h-7 rounded-lg bg-white/5" />
                  <div class="h-7 rounded-lg bg-white/5" />
                </div>
              </aside>
              <div class="min-w-0 p-4 sm:p-6">
                <div class="flex items-end justify-between gap-4">
                  <div>
                    <p class="text-[0.65rem] font-bold uppercase tracking-wider text-brand-600">
                      {{ $t('Aktivni oglas') }}
                    </p>
                    <h2 class="mt-1 text-sm font-black sm:text-base">
                      {{ $t('Backend razvijalec') }}
                    </h2>
                  </div>
                  <span
                    class="rounded-full bg-emerald-50 px-2 py-1 text-[0.6rem] font-bold text-emerald-700"
                    >{{ $t('Objavljeno') }}</span
                  >
                </div>
                <div class="mt-5 grid grid-cols-3 gap-2 sm:gap-3">
                  <div class="rounded-xl border border-slate-200 bg-white p-2.5 sm:p-3">
                    <p class="text-[0.55rem] font-bold text-slate-400 sm:text-[0.65rem]">
                      {{ $t('Ogledi') }}
                    </p>
                    <p class="mt-1 text-base font-black sm:text-xl">—</p>
                  </div>
                  <div class="rounded-xl border border-slate-200 bg-white p-2.5 sm:p-3">
                    <p class="text-[0.55rem] font-bold text-slate-400 sm:text-[0.65rem]">
                      {{ $t('Prijave') }}
                    </p>
                    <p class="mt-1 text-base font-black sm:text-xl">—</p>
                  </div>
                  <div class="rounded-xl border border-slate-200 bg-white p-2.5 sm:p-3">
                    <p class="text-[0.55rem] font-bold text-slate-400 sm:text-[0.65rem]">
                      {{ $t('V izboru') }}
                    </p>
                    <p class="mt-1 text-base font-black sm:text-xl">—</p>
                  </div>
                </div>
                <div class="mt-5 rounded-xl border border-slate-200 bg-white p-3 sm:p-4">
                  <div class="flex items-center justify-between">
                    <p class="text-xs font-extrabold">{{ $t('Kandidati') }}</p>
                    <span class="text-[0.6rem] font-bold text-brand-600">{{
                      $t('Odpri proces')
                    }}</span>
                  </div>
                  <div class="mt-3 space-y-2">
                    <div
                      v-for="index in 3"
                      :key="index"
                      class="flex items-center gap-2 rounded-lg bg-slate-50 p-2"
                    >
                      <span
                        class="size-6 rounded-full"
                        :class="
                          index === 1
                            ? 'bg-brand-200'
                            : index === 2
                              ? 'bg-amber-200'
                              : 'bg-emerald-200'
                        "
                      />
                      <div class="min-w-0 flex-1">
                        <div class="h-1.5 w-2/5 rounded bg-slate-300" />
                        <div class="mt-1.5 h-1 w-1/4 rounded bg-slate-200" />
                      </div>
                      <span
                        class="rounded-md bg-white px-1.5 py-1 text-[0.5rem] font-bold text-slate-500"
                        >{{ $t('Nov') }}</span
                      >
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </section>

    <section class="bg-white py-20 sm:py-28">
      <div class="page-container">
        <div class="mx-auto max-w-2xl text-center">
          <span class="eyebrow">{{ $t('Celoten zaposlitveni tok') }}</span>
          <h2 class="mt-4 text-3xl font-black tracking-[-0.04em] text-slate-900 sm:text-4xl">
            {{ $t('Orodja za bolj mirno zaposlovanje.') }}
          </h2>
          <p class="mt-4 leading-7 text-slate-600">
            {{
              $t(
                'Od osnutka oglasa do izbire kandidata — vsaka odločitev ostane pregledna za celo ekipo.',
              )
            }}
          </p>
        </div>
        <div class="mt-12 grid gap-5 md:grid-cols-3">
          <article class="rounded-2xl border border-slate-200 p-7 shadow-card">
            <span class="grid size-11 place-items-center rounded-2xl bg-brand-50 text-brand-700"
              ><svg class="size-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <path
                  d="M6 4h12v16H6V4Zm3 4h6m-6 4h6m-6 4h4"
                  stroke="currentColor"
                  stroke-width="1.8"
                  stroke-linecap="round"
                /></svg
            ></span>
            <h3 class="mt-6 text-lg font-black text-slate-900">
              {{ $t('Oglasi brez slepih peg') }}
            </h3>
            <p class="mt-3 text-sm leading-6 text-slate-500">
              {{
                $t(
                  'Ločena polja za študentsko in redno delo poskrbijo, da kandidati dobijo bistvene informacije.',
                )
              }}
            </p>
          </article>
          <article class="rounded-2xl border border-slate-200 p-7 shadow-card">
            <span class="grid size-11 place-items-center rounded-2xl bg-emerald-50 text-emerald-700"
              ><svg class="size-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <path
                  d="M5 5h14v4H5V5Zm0 10h14v4H5v-4Zm3-6v6m8-6v6"
                  stroke="currentColor"
                  stroke-width="1.8"
                  stroke-linejoin="round"
                /></svg
            ></span>
            <h3 class="mt-6 text-lg font-black text-slate-900">
              {{ $t('Pregleden izbor kandidatov') }}
            </h3>
            <p class="mt-3 text-sm leading-6 text-slate-500">
              {{
                $t(
                  'Premikajte prijave po fazah, dodajte interne zapiske in ohranite zgodovino sprememb.',
                )
              }}
            </p>
          </article>
          <article class="rounded-2xl border border-slate-200 p-7 shadow-card">
            <span class="grid size-11 place-items-center rounded-2xl bg-amber-50 text-amber-700"
              ><svg class="size-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <path
                  d="M4 19V9m5 10V5m5 14v-7m5 7V3"
                  stroke="currentColor"
                  stroke-width="1.8"
                  stroke-linecap="round"
                /></svg
            ></span>
            <h3 class="mt-6 text-lg font-black text-slate-900">
              {{ $t('Podatki za boljše odločitve') }}
            </h3>
            <p class="mt-3 text-sm leading-6 text-slate-500">
              {{
                $t(
                  'Spremljajte zanimanje in učinkovitost oglasov brez poseganja v zasebnost kandidatov.',
                )
              }}
            </p>
          </article>
        </div>
      </div>
    </section>

    <section class="bg-slate-50 py-20 sm:py-24">
      <div class="page-container grid gap-12 lg:grid-cols-[0.8fr_1.2fr] lg:items-center">
        <div>
          <span class="eyebrow">{{ $t('Preverjeno okolje') }}</span>
          <h2 class="mt-4 text-3xl font-black tracking-[-0.04em] text-slate-900">
            {{ $t('Zaupanje se začne pred prvo prijavo.') }}
          </h2>
          <p class="mt-4 leading-7 text-slate-600">
            {{
              $t(
                'Profili podjetij so preverjeni pred objavo. Kandidati vidijo, kdo zaposluje, vi pa gradite ugled z jasnimi pogoji.',
              )
            }}
          </p>
        </div>
        <ol class="grid gap-4 sm:grid-cols-3">
          <li class="rounded-2xl bg-white p-6 shadow-card">
            <span class="text-xs font-black text-brand-600">01</span>
            <h3 class="mt-4 font-extrabold text-slate-900">{{ $t('Ustvarite podjetje') }}</h3>
            <p class="mt-2 text-sm leading-6 text-slate-500">
              {{ $t('Dodajte osnovne in verifikacijske podatke.') }}
            </p>
          </li>
          <li class="rounded-2xl bg-white p-6 shadow-card">
            <span class="text-xs font-black text-brand-600">02</span>
            <h3 class="mt-4 font-extrabold text-slate-900">{{ $t('Pripravite oglas') }}</h3>
            <p class="mt-2 text-sm leading-6 text-slate-500">
              {{ $t('Shranite osnutek in povabite sodelavce.') }}
            </p>
          </li>
          <li class="rounded-2xl bg-white p-6 shadow-card">
            <span class="text-xs font-black text-coral-600">03</span>
            <h3 class="mt-4 font-extrabold text-slate-900">{{ $t('Vodite prijave') }}</h3>
            <p class="mt-2 text-sm leading-6 text-slate-500">
              {{ $t('Od prvega stika do končne odločitve.') }}
            </p>
          </li>
        </ol>
      </div>
    </section>

    <section class="bg-white py-20">
      <div
        class="page-container rounded-[2rem] border border-brand-100 bg-brand-50 px-6 py-12 text-center sm:px-10"
      >
        <h2 class="text-3xl font-black tracking-[-0.04em] text-slate-900">
          {{ $t('Ste pripravljeni najti pravo okrepitev?') }}
        </h2>
        <p class="mx-auto mt-4 max-w-xl leading-7 text-slate-600">
          {{
            $t(
              'Ustvarite profil podjetja. Brez objave ali zaračunavanja, dokler niste pripravljeni.',
            )
          }}
        </p>
        <RouterLink class="btn-primary mt-7" to="/register?role=employer">{{
          $t('Začni kot delodajalec')
        }}</RouterLink>
      </div>
    </section>
  </main>
</template>
