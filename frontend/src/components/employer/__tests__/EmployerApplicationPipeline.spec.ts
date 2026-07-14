import { flushPromises, shallowMount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import EmployerApplicationPipeline from '../EmployerApplicationPipeline.vue'
import { applicationsEmployerApi } from '@/api/applications'
import type { EmployerJob } from '@/types/employer'

const job: EmployerJob = {
  id: 9,
  slug: 'backend-php-razvijalec',
  company_id: 3,
  type: 'career',
  title: 'Backend PHP razvijalec',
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

describe('EmployerApplicationPipeline', () => {
  afterEach(() => vi.restoreAllMocks())

  it('loads the first application page when the selected job changes', async () => {
    const applicationsSpy = vi
      .spyOn(applicationsEmployerApi, 'getJobApplications')
      .mockResolvedValue({ data: [] })

    shallowMount(EmployerApplicationPipeline, { props: { job } })
    await flushPromises()

    expect(applicationsSpy).toHaveBeenCalledWith(9, 1)
  })
})
