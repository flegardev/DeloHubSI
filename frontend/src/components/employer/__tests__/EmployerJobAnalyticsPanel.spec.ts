import { flushPromises, mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import EmployerJobAnalyticsPanel from '../EmployerJobAnalyticsPanel.vue'
import { employerOperationsApi } from '@/api/operations'
import type { EmployerJob } from '@/types/employer'
import type { JobAnalytics } from '@/types/operations'

const job: EmployerJob = {
  id: 9,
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
  is_public: true,
  moderation_status: 'approved',
}

function analytics(rangeDays: number): JobAnalytics {
  return {
    job_id: 9,
    range_days: rangeDays,
    views: 120,
    applications: 12,
    conversion_rate: 10,
    status_breakdown: { reviewing: 4, interview: 2 },
    daily: [
      { date: '2026-07-12', views: 20, applications: 2 },
      { date: '2026-07-13', views: 30, applications: 4 },
    ],
  }
}

describe('EmployerJobAnalyticsPanel', () => {
  it('loads the default window and accepts a bounded custom analytics range', async () => {
    const analyticsSpy = vi
      .spyOn(employerOperationsApi, 'getJobAnalytics')
      .mockResolvedValueOnce(analytics(30))
      .mockResolvedValueOnce(analytics(90))

    const wrapper = mount(EmployerJobAnalyticsPanel, { props: { job } })
    await flushPromises()

    expect(analyticsSpy).toHaveBeenNthCalledWith(1, 9, 30)
    expect(wrapper.text()).toContain('120')
    expect(wrapper.text()).toContain('10 %')
    expect(wrapper.get('[role="img"]').attributes('aria-label')).toBe(
      'Graf dnevnih ogledov in prijav',
    )
    expect(wrapper.get('header').classes()).toContain('sm:flex-row')

    await wrapper.get('input[type="number"]').setValue('90')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(analyticsSpy).toHaveBeenNthCalledWith(2, 9, 90)
  })
})
