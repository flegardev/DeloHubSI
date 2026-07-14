import { RouterLinkStub, flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import CandidateDashboard from '../CandidateDashboard.vue'
import { ApiError } from '@/api/client'
import { candidateApi } from '@/api/applications'
import { jobsApi } from '@/api/jobs'

describe('CandidateDashboard discovery isolation', () => {
  afterEach(() => vi.restoreAllMocks())

  it('keeps discovery panels available when the legacy workspace fails', async () => {
    vi.spyOn(candidateApi, 'getProfile').mockRejectedValue(
      new ApiError('Profila trenutno ni mogoče naložiti.', 503),
    )
    vi.spyOn(candidateApi, 'getResumes').mockResolvedValue([])
    vi.spyOn(candidateApi, 'getApplications').mockResolvedValue({
      data: [],
      meta: { current_page: 1, last_page: 1, per_page: 20, total: 0 },
    })
    vi.spyOn(jobsApi, 'getLocations').mockResolvedValue([])

    const wrapper = mount(CandidateDashboard, {
      props: { userName: 'Nina', emailVerified: true },
      global: {
        stubs: {
          RouterLink: RouterLinkStub,
          SavedJobsPanel: { template: '<div data-testid="saved-jobs" />' },
          JobAlertsPanel: { template: '<div data-testid="job-alerts" />' },
          NotificationFeed: { template: '<div data-testid="notifications" />' },
        },
      },
    })
    await flushPromises()

    expect(wrapper.text()).toContain('Profila trenutno ni mogoče naložiti.')
    expect(wrapper.find('[data-testid="saved-jobs"]').exists()).toBe(true)
    expect(wrapper.find('[data-testid="job-alerts"]').exists()).toBe(true)
    expect(wrapper.find('[data-testid="notifications"]').exists()).toBe(true)
    expect(wrapper.find('a[href="#candidate-profile"]').exists()).toBe(false)
  })
})
