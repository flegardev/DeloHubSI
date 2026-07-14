import { mount, type VueWrapper } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import EmployerJobForm from '../EmployerJobForm.vue'
import type { EmployerCompany } from '@/types/employer'
import type { JobTaxonomies } from '@/types/jobs'

const companies: EmployerCompany[] = [
  {
    id: 3,
    name: 'Studio Koda d.o.o.',
    registration_number: null,
    website: null,
    description: null,
    verification_status: 'verified',
  },
]

const taxonomies: JobTaxonomies = {
  categories: [{ id: 5, name: 'Razvoj programske opreme', slug: 'razvoj' }],
  locations: [{ id: 7, name: 'Ljubljana', slug: 'ljubljana' }],
  skills: [{ id: 11, name: 'TypeScript', slug: 'typescript' }],
}

function createWrapper() {
  return mount(EmployerJobForm, {
    props: {
      companies,
      taxonomies,
      submitting: false,
      errors: {},
      initialJob: null,
    },
  })
}

async function fillCommonFields(wrapper: VueWrapper) {
  await wrapper.get('#job-title').setValue('Frontend razvijalec')
  await wrapper
    .get('#job-description')
    .setValue('Razvijajte dostopne in hitre uporabniške vmesnike za slovenske uporabnike.')
  await wrapper.get('#job-category').setValue('5')
  await wrapper.get('#job-location').setValue('7')
  await wrapper.get('input[value="11"]').setValue(true)
}

describe('EmployerJobForm', () => {
  it('emits the fixed student job API payload', async () => {
    const wrapper = createWrapper()
    await fillCommonFields(wrapper)
    await wrapper.get('#student-gross-rate').setValue('8.5')
    await wrapper.get('#student-hours').setValue('20')
    await wrapper.get('#student-schedule').setValue('Dopoldne po dogovoru')
    await wrapper.get('form').trigger('submit')

    expect(wrapper.emitted('save')?.[0]?.[0]).toEqual({
      company_id: 3,
      type: 'student',
      title: 'Frontend razvijalec',
      description: 'Razvijajte dostopne in hitre uporabniške vmesnike za slovenske uporabnike.',
      category_id: 5,
      location_id: 7,
      workplace: 'on_site',
      skill_ids: [11],
      student_details: {
        gross_hourly_rate: 8.5,
        weekly_hours: 20,
        schedule: 'Dopoldne po dogovoru',
        referral_required: false,
        paid_training: false,
      },
    })
  })

  it('splits career benefits into the backend JSON array', async () => {
    const wrapper = createWrapper()
    await wrapper.get('input[value="career"]').setValue()
    await fillCommonFields(wrapper)
    await wrapper.get('#career-salary-min').setValue('2800')
    await wrapper.get('#career-benefits').setValue('Prilagodljiv urnik\nIzobraževanja, Zavarovanje')
    await wrapper.get('form').trigger('submit')

    expect(wrapper.emitted('save')?.[0]?.[0]).toMatchObject({
      type: 'career',
      career_details: {
        salary_min: 2800,
        salary_basis: 'monthly',
        employment_type: 'full_time',
        contract_type: 'permanent',
        seniority_level: 'entry',
        benefits: ['Prilagodljiv urnik', 'Izobraževanja', 'Zavarovanje'],
      },
    })
  })
})
