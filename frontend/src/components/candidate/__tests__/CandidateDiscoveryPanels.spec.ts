import { RouterLinkStub, flushPromises, mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import JobAlertsPanel from '../JobAlertsPanel.vue'
import NotificationFeed from '../NotificationFeed.vue'
import SavedJobsPanel from '../SavedJobsPanel.vue'
import { ApiError } from '@/api/client'
import { candidateDiscoveryApi } from '@/api/discovery'
import { jobsApi } from '@/api/jobs'
import type { CandidateNotification, JobAlert } from '@/types/discovery'

const alert: JobAlert = {
  id: 5,
  name: 'Vue v Ljubljani',
  keywords: 'Vue',
  job_type: 'career',
  workplace: 'hybrid',
  category_id: 3,
  location_id: 7,
  category: { id: 3, name: 'IT', slug: 'it' },
  location: { id: 7, name: 'Ljubljana', slug: 'ljubljana' },
  frequency: 'daily',
  is_active: true,
  last_checked_at: null,
  next_run_at: '2026-07-14T08:00:00Z',
  last_sent_at: null,
  last_match_count: 0,
  created_at: '2026-07-13T08:00:00Z',
  updated_at: '2026-07-13T08:00:00Z',
}

describe('candidate discovery dashboard panels', () => {
  it('keeps saved-job load errors local and supports a real retry', async () => {
    const loadSpy = vi
      .spyOn(candidateDiscoveryApi, 'getSavedJobs')
      .mockRejectedValueOnce(new ApiError('Shranjeni oglasi niso dosegljivi.', 503))
      .mockResolvedValueOnce({ data: [], meta: null })

    const wrapper = mount(SavedJobsPanel, {
      global: { stubs: { RouterLink: RouterLinkStub } },
    })
    await flushPromises()

    expect(wrapper.text()).toContain('Shranjeni oglasi niso dosegljivi.')
    await wrapper.get('button').trigger('click')
    await flushPromises()
    expect(loadSpy).toHaveBeenCalledTimes(2)
    expect(wrapper.text()).toContain('Shranite prvo priložnost')
  })

  it('loads existing alerts but blocks new delivery before email verification', async () => {
    const loadSpy = vi.spyOn(candidateDiscoveryApi, 'getJobAlerts').mockResolvedValue([])
    vi.spyOn(jobsApi, 'getCategories').mockResolvedValue([])
    vi.spyOn(jobsApi, 'getLocations').mockResolvedValue([])

    const wrapper = mount(JobAlertsPanel, { props: { emailVerified: false } })
    await flushPromises()

    expect(wrapper.text()).toContain('Najprej potrdite e-poštni naslov')
    expect(loadSpy).toHaveBeenCalledTimes(1)
    expect(wrapper.text()).not.toContain('+ Novo opozorilo')
  })

  it('renders an alert-list error without affecting the rest of the workspace', async () => {
    vi.spyOn(candidateDiscoveryApi, 'getJobAlerts').mockRejectedValue(
      new ApiError('Opozorila niso dosegljiva.', 503),
    )
    vi.spyOn(jobsApi, 'getCategories').mockResolvedValue([])
    vi.spyOn(jobsApi, 'getLocations').mockResolvedValue([])

    const wrapper = mount(JobAlertsPanel, { props: { emailVerified: true } })
    await flushPromises()

    expect(wrapper.get('[role="alert"]').text()).toContain('Opozorila niso dosegljiva.')
    expect(wrapper.text()).toContain('Opozoril ni mogoče naložiti')
  })

  it('creates an alert through the full dashboard form', async () => {
    vi.spyOn(candidateDiscoveryApi, 'getJobAlerts').mockResolvedValue([])
    vi.spyOn(jobsApi, 'getCategories').mockResolvedValue([{ id: 3, name: 'IT', slug: 'it' }])
    vi.spyOn(jobsApi, 'getLocations').mockResolvedValue([
      { id: 7, name: 'Ljubljana', slug: 'ljubljana' },
    ])
    const createSpy = vi.spyOn(candidateDiscoveryApi, 'createJobAlert').mockResolvedValue(alert)
    const wrapper = mount(JobAlertsPanel, { props: { emailVerified: true } })
    await flushPromises()

    const createButton = wrapper
      .findAll('button')
      .find((button) => button.text().includes('Novo opozorilo'))
    expect(createButton).toBeDefined()
    await createButton!.trigger('click')
    await wrapper.get('input[required]').setValue('Vue v Ljubljani')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(createSpy).toHaveBeenCalledWith(
      expect.objectContaining({
        name: 'Vue v Ljubljani',
        frequency: 'daily',
        is_active: true,
      }),
    )
    expect(wrapper.text()).toContain('Opozorilo je ustvarjeno.')
  })

  it('surfaces the backend alert quota error', async () => {
    vi.spyOn(candidateDiscoveryApi, 'getJobAlerts').mockResolvedValue([])
    vi.spyOn(jobsApi, 'getCategories').mockResolvedValue([])
    vi.spyOn(jobsApi, 'getLocations').mockResolvedValue([])
    vi.spyOn(candidateDiscoveryApi, 'createJobAlert').mockRejectedValue(
      new ApiError('Podatki niso veljavni.', 422, {
        alerts: ['Dosegli ste omejitev 20 opozoril.'],
      }),
    )
    const wrapper = mount(JobAlertsPanel, { props: { emailVerified: true } })
    await flushPromises()

    const createButton = wrapper
      .findAll('button')
      .find((button) => button.text().includes('Novo opozorilo'))
    await createButton!.trigger('click')
    await wrapper.get('input[required]').setValue('Še eno opozorilo')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(wrapper.get('[role="alert"]').text()).toContain('Dosegli ste omejitev 20 opozoril.')
  })

  it('marks a notification read only after the API succeeds', async () => {
    const notification: CandidateNotification = {
      id: '44f2',
      kind: 'job_alert_matches',
      alert_name: 'Vue v Ljubljani',
      match_count: 2,
      type: 'job_alert_matches',
      title: 'Novi oglasi za Vue',
      message: 'Našli smo 2 nova oglasa.',
      job_alert_id: 5,
      matched_count: 2,
      jobs: [
        {
          id: 12,
          slug: 'vue-razvijalec',
          title: 'Vue razvijalec',
          company: 'Produkt d.o.o.',
          location: 'Ljubljana',
          url: '/jobs/vue-razvijalec',
        },
      ],
      read_at: null,
      created_at: '2026-07-13T08:00:00Z',
    }
    vi.spyOn(candidateDiscoveryApi, 'getNotifications').mockResolvedValue({
      data: [notification],
      meta: null,
    })
    const markSpy = vi.spyOn(candidateDiscoveryApi, 'markNotificationRead').mockResolvedValue({
      ...notification,
      read_at: '2026-07-13T09:00:00Z',
    })

    const wrapper = mount(NotificationFeed, {
      global: { stubs: { RouterLink: RouterLinkStub } },
    })
    await flushPromises()
    await wrapper.get('button').trigger('click')
    await flushPromises()

    expect(markSpy).toHaveBeenCalledWith('44f2')
    expect(wrapper.text()).toContain('0 neprebranih')
    expect(wrapper.text()).not.toContain('Označi kot prebrano')
  })

  it('renders notification load failures with a retry action', async () => {
    const loadSpy = vi
      .spyOn(candidateDiscoveryApi, 'getNotifications')
      .mockRejectedValueOnce(new ApiError('Obvestila niso dosegljiva.', 503))
      .mockResolvedValueOnce({ data: [], meta: null })
    const wrapper = mount(NotificationFeed, {
      global: { stubs: { RouterLink: RouterLinkStub } },
    })
    await flushPromises()

    expect(wrapper.text()).toContain('Obvestila niso dosegljiva.')
    await wrapper.get('button').trigger('click')
    await flushPromises()
    expect(loadSpy).toHaveBeenCalledTimes(2)
    expect(wrapper.text()).toContain('Za zdaj je vse pregledano')
  })
})
