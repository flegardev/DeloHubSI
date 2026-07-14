import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import CompanyVerificationResubmission from '../CompanyVerificationResubmission.vue'
import type { EmployerCompany } from '@/types/employer'

const company: EmployerCompany = {
  id: 5,
  name: 'Studio Sever',
  registration_number: 'OLD-123',
  website: 'https://example.test',
  description: null,
  verification_status: 'rejected',
  latest_verification: {
    id: 9,
    status: 'rejected',
    submission_note: null,
    review_note: 'Registrska številka se ne ujema z evidenco.',
    submitted_at: '2026-07-12T08:00:00Z',
    reviewed_at: '2026-07-13T08:00:00Z',
    reviewer: { id: 1, name: 'Skrbnica' },
  },
}

describe('CompanyVerificationResubmission', () => {
  it('shows the review reason and emits only corrected employer input', async () => {
    const wrapper = mount(CompanyVerificationResubmission, {
      props: { company, submitting: false, errors: {} },
    })

    expect(wrapper.text()).toContain('Registrska številka se ne ujema')
    await wrapper.get('input').setValue('SI-98765')
    await wrapper.get('textarea').setValue('Podatke smo preverili in popravili.')
    await wrapper.get('form').trigger('submit')

    expect(wrapper.emitted('submit')?.[0]).toEqual([
      {
        registration_number: 'SI-98765',
        submission_note: 'Podatke smo preverili in popravili.',
      },
    ])
  })
})
