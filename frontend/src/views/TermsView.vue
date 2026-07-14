<script setup lang="ts">
import LegalDocument from '@/components/LegalDocument.vue'

const sections = [
  {
    title: 'Portfeljsko okolje',
    paragraphs: [
      'DeloHub SI je tehnična demonstracija zaposlitvene platforme. Ni javno zagnana komercialna storitev, ne izdaja študentskih napotnic, ni licencirani zaposlitveni posrednik in ne zagotavlja zaposlitve, kandidata ali sklenitve pogodbe.',
      'Za lokalno uporabo uporabljajte samo izmišljene račune, podjetja, oglase in dokumente. Objavljeni demo računi in gesla niso namenjeni uporabi zunaj lokalnega razvojnega okolja.',
    ],
  },
  {
    title: 'Računi in dovoljeno ravnanje',
    paragraphs: [
      'Uporabnik izbere kandidatno ali delodajalsko vlogo, varuje svoje prijavne podatke in potrdi e-poštni naslov. Dostop do delodajalskih in skrbniških funkcij je omejen z vlogami, članstvi in stanjem preverjanja.',
    ],
    bullets: [
      'Ne vnašajte resničnih osebnih, zaupnih ali posebnih vrst podatkov v demonstracijsko okolje.',
      'Ne poskušajte dostopati do tujih računov, življenjepisov, podjetij ali skrbniških funkcij.',
      'Ne nalagajte zlonamernih datotek in ne uporabljajte sistema za neželeno pošto, zavajanje ali diskriminatorne oglase.',
      'Ne predstavljajte demonstracijskih oglasov, podjetij ali statusov moderiranja kot resničnih poslovnih dejstev.',
    ],
  },
  {
    title: 'Vsebina in zaposlitveni postopki',
    paragraphs: [
      'Uporabnik je odgovoren za točnost in zakonitost vsebine, ki jo vnese. Delodajalski tok podpira osnutke, moderiranje in obravnavo prijav, vendar odločitev skrbnika v demonstraciji ni uradno preverjanje podjetja ali pravno jamstvo.',
      'Študentski oglasi so informativni. Uradne napotnice, preverjanje upravičenosti, obračun in plačilo ostanejo pri pristojnih zunanjih organizacijah in pogodbenih strankah.',
    ],
  },
  {
    title: 'Razpoložljivost in odgovornost',
    paragraphs: [
      'Razvojno okolje je lahko ponastavljeno, spremenjeno ali začasno nedosegljivo brez predhodnega obvestila. Podatki v njem niso produkcijska varnostna kopija. Funkcije z oznako načrtovano ali kmalu niso del trenutne storitve.',
      'Pred resničnim javnim zagonom mora upravljavec pripraviti produkcijske pogoje, določiti veljavno pravo, podporo, odgovornosti, postopek pritožb in druge obvezne informacije. To besedilo teh produkcijskih odločitev ne nadomešča.',
    ],
  },
  {
    title: 'Zasebnost in varnost',
    paragraphs: [
      'Način trenutne obdelave in omejitve demonstracije so opisani v informacijah o zasebnosti. Noben spletni sistem ni brez tveganja; najdbe varnostnih pomanjkljivosti sporočite odgovorno in brez dostopanja do podatkov drugih oseb.',
    ],
  },
  {
    title: 'Spremembe in kontakt',
    paragraphs: [
      'Pogoji se lahko spremenijo skupaj z razvojem projekta. Datum na vrhu označuje trenutno različico. Vprašanja o demonstraciji lahko pošljete na pozdrav@delohub.si; pred javnim zagonom mora biti objavljen preverjen kontakt dejanskega ponudnika.',
    ],
  },
]
</script>

<template>
  <LegalDocument
    eyebrow="Pravila uporabe"
    :title="'Pogoji uporabe'"
    summary="Jasna pravila za varno uporabo portfeljskega okolja DeloHub SI in meje tega, kar demonstracija predstavlja."
    updated="13. julij 2026"
    :sections="sections"
  />
</template>
