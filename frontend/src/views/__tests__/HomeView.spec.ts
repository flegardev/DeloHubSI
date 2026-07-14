import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import { jobsApi } from '@/api/jobs'
import HomeView from '../HomeView.vue'

function createTestRouter() {
  return createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', name: 'home', component: HomeView },
      { path: '/student-jobs', name: 'student-jobs', component: { template: '<div />' } },
      { path: '/career-jobs', name: 'career-jobs', component: { template: '<div />' } },
      { path: '/employers', component: { template: '<div />' } },
      { path: '/register', component: { template: '<div />' } },
    ],
  })
}

async function mountHome() {
  const router = createTestRouter()
  await router.push('/')
  await router.isReady()
  const wrapper = mount(HomeView, { global: { plugins: [router] } })
  await flushPromises()
  return { router, wrapper }
}

describe('HomeView taxonomy routing', () => {
  beforeEach(() => {
    vi.spyOn(jobsApi, 'getCategories').mockResolvedValue([
      { id: 7, name: 'Informacijska tehnologija', slug: 'informacijska-tehnologija' },
      { id: 8, name: 'Administracija', slug: 'administracija' },
    ])
    vi.spyOn(jobsApi, 'getLocations').mockResolvedValue([
      { id: 4, name: 'Ljubljana', slug: 'ljubljana' },
    ])
  })

  it('opens a category with the backend taxonomy slug instead of a text search', async () => {
    const { router, wrapper } = await mountHome()
    const category = wrapper
      .findAll('button')
      .find((button) => button.text().includes('Informacijska tehnologija'))

    await category!.trigger('click')
    await flushPromises()

    expect(router.currentRoute.value.name).toBe('career-jobs')
    expect(router.currentRoute.value.query).toEqual({ category: 'informacijska-tehnologija' })
  })

  it('submits the selected location slug with the search text', async () => {
    const { router, wrapper } = await mountHome()
    await wrapper.get('input[type="search"]').setValue('Laravel')
    await wrapper.get('select').setValue('ljubljana')
    await wrapper.get('form[aria-label="Iskanje dela"]').trigger('submit')
    await flushPromises()

    expect(router.currentRoute.value.name).toBe('career-jobs')
    expect(router.currentRoute.value.query).toEqual({
      search: 'Laravel',
      location: 'ljubljana',
    })
  })
})
