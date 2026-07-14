<script setup lang="ts">
import LegalDocument from '@/components/LegalDocument.vue'

const sections = [
  {
    title: 'Status tega okolja',
    paragraphs: [
      'DeloHub SI je portfeljski in demonstracijski projekt, ne javno zagnana zaposlitvena storitev. Lokalna namestitev je namenjena razvoju z izmišljenimi podatki. Pred obdelavo podatkov resničnih uporabnikov mora dejanski upravljavec objaviti svojo identiteto, kontakt, pravne podlage, roke hrambe in pogodbe z obdelovalci.',
      'Ta stran pregledno opisuje trenutno tehnično vedenje projekta. Ni trditev, da je nedokončana demonstracija sama po sebi pripravljena za produkcijsko skladnost z GDPR ali ZVOP-2.',
    ],
  },
  {
    title: 'Katere podatke podpira aplikacija',
    paragraphs: [
      'Obseg podatkov je odvisen od izbrane vloge in dejanj v aplikaciji. V lokalno demonstracijo ne vnašajte resničnih življenjepisov, identifikacijskih dokumentov ali občutljivih osebnih podatkov.',
    ],
    bullets: [
      'Račun: ime, e-poštni naslov, varno zgoščeno geslo, vloga in čas potrditve e-pošte.',
      'Kandidat: strukturiran profil, kontaktni podatki, zasebni življenjepisi, shranjeni oglasi, opozorila in prijave.',
      'Delodajalec: podatki podjetja, člani ekipe, povabila, oglasi, prijavni proces in interne opombe.',
      'Varnost in delovanje: žetoni dostopa, revizijski zapisi, omejeni tehnični podatki zahtev ter zapisi čakalnih vrst.',
    ],
  },
  {
    title: 'Namen, dostop in razkritja',
    paragraphs: [
      'Podatki se uporabljajo za delovanje prikazanih tokov: prijavo v račun, iskanje dela, oddajo in obravnavo prijav, moderiranje, obvestila ter varnostno revizijsko sled. Kandidatni profili niso javni. Delodajalec dobi podatke kandidata in izbrani življenjepis šele v okviru prijave na njegov oglas; skrbniki vidijo podatke, potrebne za moderiranje.',
      'Razvojni sklad uporablja PostgreSQL, zasebno objektno shrambo, Redis, e-poštno testno okolje in druge lokalne storitve iz Docker Compose. To ne določa bodočih produkcijskih ponudnikov ali lokacij obdelave.',
    ],
  },
  {
    title: 'Hramba in pravice posameznika',
    paragraphs: [
      'Preverjeni kandidati lahko v kandidatnem prostoru prenesejo strukturiran izvoz svojih podatkov, začasno omejijo ali znova dovolijo izbrane obdelave ter zahtevajo anonimizacijo računa. Anonimizacija odstrani zasebne življenjepise, preference in neposredne identifikatorje, prekliče aktivne dostope ter ohrani anonimizirano relacijsko zgodovino prijav, kot je razloženo pred potrditvijo. Projekt še nima odobrenega produkcijskega razporeda hrambe, postopkov za pravne zadržke ali celovitega operativnega postopka za vse veljavne pravice, zato brez pregleda upravljavca in pravne podlage ni primeren za resnične osebne podatke.',
      'Pred javnim zagonom mora upravljavec zagotoviti preverljiv postopek za dostop, popravek, izbris, omejitev in druge veljavne pravice. Vprašanja o tej demonstraciji lahko pošljete na pozdrav@delohub.si; produkcijska različica mora objaviti potrjen kontakt upravljavca in pooblaščene osebe, kjer je to potrebno.',
    ],
  },
  {
    title: 'Varnost, datoteke in brskalnik',
    paragraphs: [
      'Aplikacija uporablja avtorizacijo po vlogah, zasebno shrambo življenjepisov, časovno omejene podpisane povezave, validacijo datotek, omejevanje zahtev in revizijske zapise. Novi življenjepisi se shranijo pod naključnimi zasebnimi ključi v karanteno, preverijo z dejanskim pregledom ClamAV INSTREAM in so za prijave ali časovno omejen prenos na voljo šele po čistem rezultatu; nedosegljiv pregledovalnik datoteke ne sprosti. Ti ukrepi zmanjšujejo tveganje, vendar ga ne odpravijo.',
      'Trenutni spletni odjemalec hrani Sanctumov dostopni žeton v localStorage. To je dokumentiran kompromis portfeljske SPA in zahteva ponovno varnostno presojo pred produkcijo; oglaševalski ali vedenjski sledilniki trenutno niso del odjemalca.',
    ],
  },
  {
    title: 'Spremembe informacij',
    paragraphs: [
      'Besedilo bomo posodobili, ko se spremeni dejansko vedenje aplikacije. Pomembne produkcijske spremembe bi morale imeti datum začetka veljavnosti, arhiv prejšnjih različic in ustrezno obvestilo uporabnikom.',
    ],
  },
]
</script>

<template>
  <LegalDocument
    eyebrow="Zasebnost"
    :title="'Informacije o zasebnosti'"
    summary="Kaj trenutna portfeljska aplikacija tehnično obdeluje, kdo lahko vidi podatke in kateri produkcijski postopki še niso dokončani."
    updated="13. julij 2026"
    :sections="sections"
  />
</template>
