import { shallowMount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import EmployerJobList from '../EmployerJobList.vue'
import type { EmployerJob } from '@/types/employer'

function job(overrides: Partial<EmployerJob>): EmployerJob {
  return {
    id: 1,
    slug: 'vue-razvijalec',
    company_id: 3,
    type: 'career',
    title: 'Vue razvijalec',
    description: 'Opis',
    category_id: 2,
    location_id: 4,
    workplace: 'hybrid',
    status: 'published',
    expires_at: '2026-08-31',
    expired_at: null,
    is_public: false,
    moderation_status: 'pending',
    ...overrides,
  }
}

describe('EmployerJobList moderation visibility', () => {
  it('distinguishes queued, public, and rejected jobs without fake public links', () => {
    const wrapper = shallowMount(EmployerJobList, {
      props: {
        jobs: [
          job({ id: 1, title: 'Čaka', moderation_status: 'pending' }),
          job({ id: 2, title: 'Javno', moderation_status: 'approved', is_public: true }),
          job({
            id: 3,
            title: 'Popravek',
            status: 'paused',
            moderation_status: 'rejected',
            moderation_note: 'Dopolnite opis plačila.',
          }),
        ],
        busyJobId: null,
        verifiedCompanyIds: [3],
      },
      global: {
        stubs: { RouterLink: { template: '<a><slot /></a>' } },
      },
    })

    expect(wrapper.text()).toContain('še ni javno viden')
    expect(wrapper.text()).toContain('Dopolnite opis plačila.')
    expect(wrapper.text()).toContain('Ponovno v pregled')
    expect(wrapper.findAll('a').filter((link) => link.text().includes('Javni oglas'))).toHaveLength(
      1,
    )
  })

  it('marks expired jobs and never exposes their public link', () => {
    const wrapper = shallowMount(EmployerJobList, {
      props: {
        jobs: [
          job({
            id: 4,
            title: 'Stari oglas',
            moderation_status: 'approved',
            expired_at: '2026-07-13T08:00:00Z',
            is_public: false,
          }),
        ],
        busyJobId: null,
        verifiedCompanyIds: [3],
      },
      global: {
        stubs: { RouterLink: { template: '<a><slot /></a>' } },
      },
    })

    expect(wrapper.text()).toContain('Potekel')
    expect(wrapper.text()).not.toContain('Javni oglas')
  })

  it('does not offer edit or re-publish actions for closed expired rejected jobs', () => {
    const wrapper = shallowMount(EmployerJobList, {
      props: {
        jobs: [
          job({
            id: 5,
            title: 'Zaključen oglas',
            status: 'closed',
            moderation_status: 'rejected',
            expired_at: '2026-07-13T08:00:00Z',
          }),
        ],
        busyJobId: null,
        verifiedCompanyIds: [3],
      },
      global: {
        stubs: { RouterLink: { template: '<a><slot /></a>' } },
      },
    })

    const actionLabels = wrapper.findAll('button').map((button) => button.text())
    expect(actionLabels).not.toContain('Uredi')
    expect(actionLabels).not.toContain('Ponovno v pregled')
    expect(actionLabels).not.toContain('Objavi in pošlji v pregled')
  })

  it('shows the server total and emits requested job pages', async () => {
    const wrapper = shallowMount(EmployerJobList, {
      props: {
        jobs: [job({ id: 1 })],
        busyJobId: null,
        verifiedCompanyIds: [3],
        pagination: { current_page: 1, last_page: 2, per_page: 20, total: 21 },
      },
      global: {
        stubs: { RouterLink: { template: '<a><slot /></a>' } },
      },
    })

    expect(wrapper.text()).toContain('21 oglasov')
    expect(wrapper.text()).toContain('Stran 1 od 2')

    const nextButton = wrapper.get('[aria-label="Naslednja stran oglasov"]')
    await nextButton.trigger('click')
    expect(wrapper.emitted('page')).toEqual([[2]])

    await wrapper.setProps({ loadingPage: true })
    expect(wrapper.get('[aria-label="Prejšnja stran oglasov"]').attributes()).toHaveProperty(
      'disabled',
    )
    expect(wrapper.get('[aria-label="Naslednja stran oglasov"]').attributes()).toHaveProperty(
      'disabled',
    )
    expect(wrapper.text()).toContain('Nalaganje strani oglasov ...')
  })
})
