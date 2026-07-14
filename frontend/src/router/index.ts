import { nextTick, watch } from 'vue'
import { createRouter, createWebHistory } from 'vue-router'
import { applyRouteMetadata, focusRouteContent } from './metadata'
import { i18n } from '@/i18n'

function prefersReducedMotion() {
  return (
    typeof window.matchMedia === 'function' &&
    window.matchMedia('(prefers-reduced-motion:' + 'reduce)').matches
  )
}

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes: [
    {
      path: '/',
      name: 'home',
      component: () => import('@/views/HomeView.vue'),
      meta: {
        title: 'Priložnosti za vsak korak',
        description:
          'Poiščite preverjena študentska dela in karierne zaposlitve pri slovenskih delodajalcih.',
      },
    },
    {
      path: '/student-jobs',
      name: 'student-jobs',
      component: () => import('@/views/StudentJobsView.vue'),
      meta: {
        title: 'Študentska dela',
        description: 'Poiščite študentsko delo z jasno urno postavko, urnikom in pogoji.',
      },
    },
    {
      path: '/career-jobs',
      name: 'career-jobs',
      component: () => import('@/views/CareerJobsView.vue'),
      meta: {
        title: 'Karierne zaposlitve',
        description: 'Primerjajte karierne priložnosti, način dela in pogoje zaposlitve.',
      },
    },
    {
      path: '/jobs/:slug',
      name: 'job-detail',
      component: () => import('@/views/JobDetailView.vue'),
      meta: {
        title: 'Prosto mesto',
        description: 'Podrobnosti preverjenega prostega mesta na DeloHub SI.',
      },
    },
    {
      path: '/employers',
      name: 'employers',
      component: () => import('@/views/EmployersView.vue'),
      meta: {
        title: 'Za delodajalce',
        description: 'Upravljajte podjetje, zaposlitvene oglase in prijave kandidatov.',
      },
    },
    {
      path: '/company-invitation',
      name: 'company-invitation',
      component: () => import('@/views/CompanyInvitationView.vue'),
      meta: {
        title: 'Povabilo v ekipo',
        description: 'Varno preverite in sprejmite povabilo v ekipo podjetja.',
      },
    },
    {
      path: '/verify-email',
      name: 'verify-email',
      component: () => import('@/views/VerifyEmailView.vue'),
      meta: {
        title: 'Potrditev e-pošte',
        description: 'Potrdite e-poštni naslov računa ali zahtevajte novo varno povezavo.',
      },
    },
    {
      path: '/candidate',
      name: 'candidate',
      component: () => import('@/views/CandidateView.vue'),
      meta: {
        title: 'Moj kandidatni prostor',
        description: 'Uredite kandidatni profil, življenjepise, opozorila in prijave.',
      },
    },
    {
      path: '/admin',
      name: 'admin',
      component: () => import('@/views/AdminView.vue'),
      meta: {
        title: 'Skrbniško središče',
        description: 'Skrbniško moderiranje podjetij, oglasov in revizijske sledi.',
      },
    },
    {
      path: '/login',
      name: 'login',
      component: () => import('@/views/LoginView.vue'),
      meta: {
        title: 'Prijava',
        description: 'Varno se prijavite v račun DeloHub SI.',
        guestOnly: true,
      },
    },
    {
      path: '/forgot-password',
      name: 'forgot-password',
      component: () => import('@/views/ForgotPasswordView.vue'),
      meta: {
        title: 'Obnovitev dostopa',
        description: 'Zahtevajte časovno omejeno povezavo za varno ponastavitev gesla.',
        guestOnly: true,
      },
    },
    {
      path: '/reset-password',
      name: 'reset-password',
      component: () => import('@/views/ResetPasswordView.vue'),
      meta: {
        title: 'Novo geslo',
        description: 'Nastavite novo močno geslo s časovno omejeno povezavo.',
        guestOnly: true,
      },
    },
    {
      path: '/register',
      name: 'register',
      component: () => import('@/views/RegisterView.vue'),
      meta: {
        title: 'Ustvari račun',
        description: 'Ustvarite kandidatni ali delodajalski račun DeloHub SI.',
        guestOnly: true,
      },
    },
    {
      path: '/privacy',
      name: 'privacy',
      component: () => import('@/views/PrivacyView.vue'),
      meta: {
        title: 'Informacije o zasebnosti',
        description: 'Pregled trenutne obdelave podatkov in omejitev portfeljskega okolja.',
      },
    },
    {
      path: '/terms',
      name: 'terms',
      component: () => import('@/views/TermsView.vue'),
      meta: {
        title: 'Pogoji uporabe',
        description: 'Pravila varne in odgovorne uporabe portfeljskega okolja DeloHub SI.',
      },
    },
    {
      path: '/:pathMatch(.*)*',
      name: 'not-found',
      component: () => import('@/views/NotFoundView.vue'),
      meta: {
        title: 'Stran ni najdena',
        description: 'Zahtevane strani na DeloHub SI ni bilo mogoče najti.',
      },
    },
  ],
  scrollBehavior: () => ({
    top: 0,
    behavior: prefersReducedMotion() ? 'auto' : 'smooth',
  }),
})

router.afterEach(async (to) => {
  applyRouteMetadata(to)
  await nextTick()
  focusRouteContent()
})

watch(i18n.global.locale, () => {
  if (router.currentRoute.value.name !== 'job-detail') {
    applyRouteMetadata(router.currentRoute.value)
  }
})

export default router
