import { beforeEach, describe, expect, it, vi } from 'vitest'
import { apiClient } from '../client'
import { employerApi, jobsApi } from '../jobs'

describe('jobs API helpers', () => {
  beforeEach(() => {
    vi.restoreAllMocks()
    vi.spyOn(apiClient, 'get').mockImplementation(async (path) => {
      const resources = {
        '/categories': [{ id: 1, name: 'IT', slug: 'it' }],
        '/locations': [{ id: 2, name: 'Ljubljana', slug: 'ljubljana' }],
        '/skills': [{ id: 3, name: 'Vue', slug: 'vue' }],
      } as const
      return { data: resources[path as keyof typeof resources] }
    })
  })

  it('loads and unwraps all public taxonomies', async () => {
    await expect(jobsApi.getTaxonomies()).resolves.toEqual({
      categories: [{ id: 1, name: 'IT', slug: 'it' }],
      locations: [{ id: 2, name: 'Ljubljana', slug: 'ljubljana' }],
      skills: [{ id: 3, name: 'Vue', slug: 'vue' }],
    })
  })

  it('requests employer job pages from the server', async () => {
    const response = {
      data: [],
      meta: { current_page: 1, last_page: 1, per_page: 20, total: 0 },
    }
    vi.mocked(apiClient.get).mockResolvedValue(response)

    await expect(employerApi.getJobs()).resolves.toEqual(response)
    await expect(employerApi.getJobs(3)).resolves.toEqual(response)

    expect(apiClient.get).toHaveBeenNthCalledWith(1, '/employer/jobs')
    expect(apiClient.get).toHaveBeenNthCalledWith(2, '/employer/jobs?page=3')
  })
})
