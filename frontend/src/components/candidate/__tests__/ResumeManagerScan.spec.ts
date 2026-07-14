import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import ResumeManager from '../ResumeManager.vue'
import type { CandidateResume, ResumeScanStatus } from '@/types/applications'

function resume(id: number, scanStatus: ResumeScanStatus): CandidateResume {
  return {
    id,
    display_name: `CV ${scanStatus}`,
    original_filename: `${scanStatus}.pdf`,
    size_bytes: 2048,
    is_default: scanStatus === 'clean',
    scan_status: scanStatus,
    scanned_at: scanStatus === 'pending' ? null : '2026-07-13T10:00:00Z',
    created_at: '2026-07-13T09:00:00Z',
  }
}

describe('ResumeManager security scan states', () => {
  it('explains every state and only enables clean resume downloads', async () => {
    const wrapper = mount(ResumeManager, {
      props: {
        resumes: [
          resume(1, 'pending'),
          resume(2, 'clean'),
          resume(3, 'infected'),
          resume(4, 'error'),
        ],
        busyId: null,
        errors: {},
        profileReady: true,
      },
    })

    expect(wrapper.text()).toContain('Varnostni pregled poteka')
    expect(wrapper.text()).toContain('Varnostno preverjen')
    expect(wrapper.text()).toContain('Nevarna datoteka')
    expect(wrapper.text()).toContain('Pregled ni uspel')
    expect(wrapper.find('article').classes()).toContain('sm:flex-row')

    const downloadButtons = wrapper
      .findAll('button')
      .filter((button) => button.text() === 'Prenesi')
    expect(downloadButtons).toHaveLength(4)
    expect(downloadButtons.map((button) => button.attributes('disabled') !== undefined)).toEqual([
      true,
      false,
      true,
      true,
    ])

    await downloadButtons[1]!.trigger('click')
    expect(wrapper.emitted('download')).toEqual([[expect.objectContaining({ id: 2 })]])
  })
})
