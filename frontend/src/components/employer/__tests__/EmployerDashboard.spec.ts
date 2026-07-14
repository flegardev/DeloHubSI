import { flushPromises, shallowMount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { ApiError } from '@/api/client'
import EmployerDashboard from '../EmployerDashboard.vue'
import type { EmployerJob } from '@/types/employer'

const apiMocks = vi.hoisted(() => ({
  getCompanies: vi.fn(),
  getJobs: vi.fn(),
  getTaxonomies: vi.fn(),
}))

vi.mock('@/api/jobs', () => ({
  employerApi: {
    getCompanies: apiMocks.getCompanies,
    getJobs: apiMocks.getJobs,
  },
  jobsApi: { getTaxonomies: apiMocks.getTaxonomies },
}))

function job(overrides: Partial<EmployerJob>): EmployerJob {
  return {
    id: 1,
    company_id: 4,
    type: 'career',
    title: 'Oglas',
    description: 'Opis',
    category_id: 1,
    location_id: 2,
    workplace: 'hybrid',
    status: 'published',
    expires_at: '2026-08-01',
    expired_at: null,
    is_public: true,
    moderation_status: 'approved',
    ...overrides,
  }
}

function company() {
  return {
    id: 4,
    name: 'Studio Primer',
    registration_number: 'SI-1',
    website: null,
    description: null,
    membership_role: 'owner' as const,
  }
}

describe('EmployerDashboard job summary', () => {
  beforeEach(() => vi.resetAllMocks())

  it('counts only the backend is_public signal', async () => {
    apiMocks.getCompanies.mockResolvedValue([company()])
    apiMocks.getJobs.mockResolvedValue({
      data: [
        job({ id: 1, title: 'Javen', is_public: true }),
        job({
          id: 2,
          title: 'Potekel',
          is_public: false,
          expired_at: '2026-07-13T08:00:00Z',
        }),
      ],
    })
    apiMocks.getTaxonomies.mockResolvedValue({ categories: [], locations: [], skills: [] })

    const wrapper = shallowMount(EmployerDashboard, { props: { userName: 'Maja' } })
    await flushPromises()

    const summary = wrapper.get('[aria-label="Povzetek oglasov"]')
    const publicCard = summary.findAll('div').find((card) => card.text().includes('Javno vidni'))

    expect(publicCard?.text()).toContain('1')
    expect(wrapper.findComponent({ name: 'EmployerTeamPanel' }).exists()).toBe(true)
  })

  it('does not render workspace links before a company exists', async () => {
    apiMocks.getCompanies.mockResolvedValue([])
    apiMocks.getJobs.mockResolvedValue({ data: [] })
    apiMocks.getTaxonomies.mockResolvedValue({ categories: [], locations: [], skills: [] })

    const wrapper = shallowMount(EmployerDashboard, { props: { userName: 'Maja' } })
    await flushPromises()

    expect(wrapper.find('a[href="#employer-companies"]').exists()).toBe(false)
    expect(wrapper.findComponent({ name: 'CompanyCreateForm' }).exists()).toBe(true)
  })

  it('keeps company team access available when jobs and taxonomies fail', async () => {
    const employerCompany = company()
    apiMocks.getCompanies.mockResolvedValue([employerCompany])
    apiMocks.getJobs.mockRejectedValue(new ApiError('Oglasi niso dosegljivi.', 503))
    apiMocks.getTaxonomies.mockRejectedValue(new ApiError('Šifranti niso dosegljivi.', 503))

    const wrapper = shallowMount(EmployerDashboard, { props: { userName: 'Maja' } })
    await flushPromises()

    const teamPanel = wrapper.findComponent({ name: 'EmployerTeamPanel' })
    expect(teamPanel.exists()).toBe(true)
    expect(teamPanel.props('companies')).toEqual([employerCompany])
    expect(wrapper.text()).toContain('Oglasi niso dosegljivi.')
    expect(wrapper.text()).toContain('Šifranti niso dosegljivi.')
    expect(wrapper.text()).not.toContain('Nadzorne plošče ni mogoče naložiti')
    expect(wrapper.find('[aria-label="Povzetek oglasov"]').exists()).toBe(false)
  })

  it('loads a requested employer job page and keeps the server total', async () => {
    const firstPageJobs = [job({ id: 1, title: 'Prva stran' })]
    const secondPageJobs = [job({ id: 21, title: 'Druga stran' })]
    apiMocks.getCompanies.mockResolvedValue([company()])
    apiMocks.getJobs
      .mockResolvedValueOnce({
        data: firstPageJobs,
        meta: { current_page: 1, last_page: 2, per_page: 20, total: 21 },
      })
      .mockResolvedValueOnce({
        data: secondPageJobs,
        meta: { current_page: 2, last_page: 2, per_page: 20, total: 21 },
      })
    apiMocks.getTaxonomies.mockResolvedValue({ categories: [], locations: [], skills: [] })

    const wrapper = shallowMount(EmployerDashboard, { props: { userName: 'Maja' } })
    await flushPromises()

    const summary = wrapper.get('[aria-label="Povzetek oglasov"]')
    const allListingsCard = summary
      .findAll('div')
      .find((card) => card.text().includes('Vsi oglasi'))
    expect(allListingsCard?.text()).toContain('21')

    let jobList = wrapper.findComponent({ name: 'EmployerJobList' })
    expect(jobList.props('pagination')).toEqual({
      current_page: 1,
      last_page: 2,
      per_page: 20,
      total: 21,
    })

    jobList.vm.$emit('page', 2)
    await flushPromises()

    expect(apiMocks.getJobs).toHaveBeenLastCalledWith(2)
    jobList = wrapper.findComponent({ name: 'EmployerJobList' })
    expect(jobList.props('jobs')).toEqual(secondPageJobs)
    expect(jobList.props('pagination')).toMatchObject({ current_page: 2, total: 21 })
  })

  it('keeps the current job page visible when the next page fails', async () => {
    const firstPageJobs = [job({ id: 1, title: 'Prva stran' })]
    apiMocks.getCompanies.mockResolvedValue([company()])
    apiMocks.getJobs
      .mockResolvedValueOnce({
        data: firstPageJobs,
        meta: { current_page: 1, last_page: 2, per_page: 20, total: 21 },
      })
      .mockRejectedValueOnce(new ApiError('Druge strani ni mogoče naložiti.', 503))
    apiMocks.getTaxonomies.mockResolvedValue({ categories: [], locations: [], skills: [] })

    const wrapper = shallowMount(EmployerDashboard, { props: { userName: 'Maja' } })
    await flushPromises()

    wrapper.findComponent({ name: 'EmployerJobList' }).vm.$emit('page', 2)
    await flushPromises()

    const jobList = wrapper.findComponent({ name: 'EmployerJobList' })
    expect(apiMocks.getJobs).toHaveBeenLastCalledWith(2)
    expect(wrapper.text()).toContain('Druge strani ni mogoče naložiti.')
    expect(jobList.props('jobs')).toEqual(firstPageJobs)
    expect(jobList.props('pagination')).toMatchObject({ current_page: 1, total: 21 })
  })
})
