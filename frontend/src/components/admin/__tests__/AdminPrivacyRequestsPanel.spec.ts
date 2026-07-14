import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { ApiError } from '@/api/client'
import { setLocale } from '@/i18n'
import type { AdminPrivacyRequest } from '@/types/operations'
import AdminPrivacyRequestsPanel from '../AdminPrivacyRequestsPanel.vue'

const apiMocks = vi.hoisted(() => ({
  getPrivacyRequests: vi.fn(),
}))

vi.mock('@/api/operations', () => ({
  adminOperationsApi: {
    getPrivacyRequests: apiMocks.getPrivacyRequests,
  },
}))

function privacyRequest(overrides: Partial<AdminPrivacyRequest> = {}): AdminPrivacyRequest {
  return {
    reference: 'privacy-2026-001',
    type: 'export',
    status: 'completed',
    outcome_code: 'json_delivered',
    requested_at: '2026-07-13T09:00:00Z',
    completed_at: '2026-07-13T09:01:00Z',
    cancelled_at: null,
    candidate: {
      id: 42,
      name: 'Maja Zasebnost',
      email: 'maja@example.test',
      anonymized_at: null,
    },
    ...overrides,
  }
}

describe('AdminPrivacyRequestsPanel', () => {
  beforeEach(() => vi.resetAllMocks())

  it('renders minimized oversight data and loads requested pages', async () => {
    apiMocks.getPrivacyRequests
      .mockResolvedValueOnce({
        data: [privacyRequest()],
        meta: { current_page: 1, last_page: 2, per_page: 30, total: 31 },
      })
      .mockResolvedValueOnce({
        data: [
          privacyRequest({
            reference: 'privacy-2026-031',
            type: 'erasure',
            status: 'processing',
            outcome_code: null,
          }),
        ],
        meta: { current_page: 2, last_page: 2, per_page: 30, total: 31 },
      })

    const wrapper = mount(AdminPrivacyRequestsPanel)
    await flushPromises()

    expect(apiMocks.getPrivacyRequests).toHaveBeenCalledWith({ page: 1 })
    expect(wrapper.text()).toContain('31 zahtev')
    expect(wrapper.text()).toContain('privacy-2026-001')
    expect(wrapper.text()).toContain('Maja Zasebnost')
    expect(wrapper.text()).toContain('maja@example.test')
    expect(wrapper.text()).toContain('Samo za pregled')

    await wrapper.get('[aria-label="Naslednja stran zahtev za zasebnost"]').trigger('click')
    await flushPromises()

    expect(apiMocks.getPrivacyRequests).toHaveBeenLastCalledWith({ page: 2 })
    expect(wrapper.text()).toContain('privacy-2026-031')
    expect(wrapper.text()).toContain('Rezultat še ni zabeležen')
  })

  it('applies supported filters and rejects an inverted date range locally', async () => {
    apiMocks.getPrivacyRequests.mockResolvedValue({
      data: [],
      meta: { current_page: 1, last_page: 1, per_page: 30, total: 0 },
    })

    const wrapper = mount(AdminPrivacyRequestsPanel)
    await flushPromises()

    await wrapper.get('select[name="type"]').setValue('export')
    await wrapper.get('select[name="status"]').setValue('completed')
    await wrapper.get('input[name="candidate_id"]').setValue('42')
    await wrapper.get('input[name="requested_from"]').setValue('2026-07-01')
    await wrapper.get('input[name="requested_to"]').setValue('2026-07-14')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(apiMocks.getPrivacyRequests).toHaveBeenLastCalledWith({
      type: 'export',
      status: 'completed',
      candidateId: 42,
      requestedFrom: '2026-07-01',
      requestedTo: '2026-07-14',
      page: 1,
    })

    const callsBeforeInvalidRange = apiMocks.getPrivacyRequests.mock.calls.length
    await wrapper.get('input[name="requested_from"]').setValue('2026-07-15')
    await wrapper.get('form').trigger('submit')

    expect(wrapper.text()).toContain('Začetni datum ne sme biti poznejši od končnega.')
    expect(apiMocks.getPrivacyRequests).toHaveBeenCalledTimes(callsBeforeInvalidRange)
  })

  it('exposes loading, error, retry, and empty states', async () => {
    apiMocks.getPrivacyRequests
      .mockRejectedValueOnce(new ApiError('Pregled zasebnosti ni dosegljiv.', 503))
      .mockResolvedValueOnce({
        data: [],
        meta: { current_page: 1, last_page: 1, per_page: 30, total: 0 },
      })

    const wrapper = mount(AdminPrivacyRequestsPanel)
    expect(wrapper.find('[aria-busy="true"]').exists()).toBe(true)

    await flushPromises()
    expect(wrapper.text()).toContain('Pregled zasebnosti ni dosegljiv.')

    const retryButton = wrapper
      .findAll('button')
      .find((button) => button.text() === 'Poskusi znova')
    expect(retryButton).toBeDefined()
    await retryButton!.trigger('click')
    await flushPromises()

    expect(apiMocks.getPrivacyRequests).toHaveBeenCalledTimes(2)
    expect(wrapper.text()).toContain('Ni zahtev za izbrane filtre')
  })

  it('renders the read-only oversight surface in English', async () => {
    setLocale('en')
    apiMocks.getPrivacyRequests.mockResolvedValue({
      data: [],
      meta: { current_page: 1, last_page: 1, per_page: 30, total: 0 },
    })

    const wrapper = mount(AdminPrivacyRequestsPanel)
    await flushPromises()

    expect(wrapper.text()).toContain('Privacy requests')
    expect(wrapper.text()).toContain('Read only')
    expect(wrapper.text()).toContain('No requests match the selected filters')
  })
})
