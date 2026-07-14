import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { ApiError } from '@/api/client'
import EmployerTeamPanel from '../EmployerTeamPanel.vue'
import type { CompanyTeam, EmployerCompany } from '@/types/employer'

const apiMocks = vi.hoisted(() => ({
  getTeam: vi.fn(),
  invite: vi.fn(),
  revokeInvitation: vi.fn(),
}))

vi.mock('@/api/employer', () => ({ employerTeamApi: apiMocks }))

const ownerCompany: EmployerCompany = {
  id: 4,
  name: 'Studio Primer',
  registration_number: 'SI-1',
  website: null,
  description: null,
  membership_role: 'owner',
}

const managerCompany: EmployerCompany = {
  ...ownerCompany,
  id: 5,
  name: 'Drugo podjetje',
  membership_role: 'manager',
}

function team(overrides: Partial<CompanyTeam> = {}): CompanyTeam {
  return {
    company: { id: 4, name: 'Studio Primer' },
    membership_role: 'owner',
    can_manage_team: true,
    can_invite: true,
    members: [
      {
        id: 1,
        user_id: 21,
        name: 'Maja Kovač',
        email: 'maja@example.com',
        role: 'owner',
        joined_at: '2026-07-01T10:00:00Z',
      },
    ],
    invitations: [
      {
        id: 10,
        email: 'pending@example.com',
        role: 'manager',
        status: 'pending',
        expires_at: '2026-07-20T10:00:00Z',
        accepted_at: null,
        revoked_at: null,
        created_at: '2026-07-13T10:00:00Z',
      },
    ],
    ...overrides,
  }
}

describe('EmployerTeamPanel', () => {
  beforeEach(() => {
    vi.resetAllMocks()
    apiMocks.getTeam.mockResolvedValue(team())
  })

  it('lets an owner invite and keeps a failed revoke visible', async () => {
    apiMocks.invite.mockResolvedValue({
      id: 11,
      email: 'nova@example.com',
      role: 'manager',
      status: 'pending',
      expires_at: '2026-07-21T10:00:00Z',
      accepted_at: null,
      revoked_at: null,
      created_at: '2026-07-13T11:00:00Z',
    })
    apiMocks.revokeInvitation.mockRejectedValue(new ApiError('Preklic ni uspel.', 503))
    vi.spyOn(window, 'confirm').mockReturnValue(true)

    const wrapper = mount(EmployerTeamPanel, { props: { companies: [ownerCompany] } })
    await flushPromises()

    expect(wrapper.text()).toContain('Maja Kovač')
    await wrapper.get('#team-invite-email').setValue('NOVA@example.com')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(apiMocks.invite).toHaveBeenCalledWith(4, 'nova@example.com')
    expect(wrapper.text()).toContain('nova@example.com')

    const pendingRow = wrapper
      .findAll('li')
      .find((item) => item.text().includes('pending@example.com'))
    expect(pendingRow).toBeDefined()
    await pendingRow!.get('button').trigger('click')
    await flushPromises()

    expect(apiMocks.revokeInvitation).toHaveBeenCalledWith(4, 10)
    expect(wrapper.text()).toContain('pending@example.com')
    expect(wrapper.text()).toContain('Preklic ni uspel.')
  })

  it('reloads authoritative invitation history after an expiry race', async () => {
    const expiredInvitation = {
      ...team().invitations[0]!,
      status: 'expired' as const,
    }
    apiMocks.getTeam
      .mockResolvedValueOnce(team())
      .mockResolvedValueOnce(team({ invitations: [expiredInvitation] }))
    apiMocks.revokeInvitation.mockResolvedValue(null)
    vi.spyOn(window, 'confirm').mockReturnValue(true)

    const wrapper = mount(EmployerTeamPanel, { props: { companies: [ownerCompany] } })
    await flushPromises()
    const revoke = wrapper.findAll('button').find((button) => button.text() === 'Prekliči povabilo')
    await revoke!.trigger('click')
    await flushPromises()

    expect(apiMocks.revokeInvitation).toHaveBeenCalledWith(4, 10)
    expect(apiMocks.getTeam).toHaveBeenCalledTimes(2)
    expect(wrapper.text()).toContain('Poteklo')
    expect(wrapper.text()).toContain('je medtem poteklo')
    expect(wrapper.text()).not.toContain('je preklicano')
  })

  it('refreshes a terminal invitation after a revoke conflict', async () => {
    const acceptedInvitation = {
      ...team().invitations[0]!,
      status: 'accepted' as const,
      accepted_at: '2026-07-13T12:00:00Z',
    }
    apiMocks.getTeam
      .mockResolvedValueOnce(team())
      .mockResolvedValueOnce(team({ invitations: [acceptedInvitation] }))
    apiMocks.revokeInvitation.mockRejectedValue(new ApiError('Povabilo je že sprejeto.', 422))
    vi.spyOn(window, 'confirm').mockReturnValue(true)

    const wrapper = mount(EmployerTeamPanel, { props: { companies: [ownerCompany] } })
    await flushPromises()
    const revoke = wrapper.findAll('button').find((button) => button.text() === 'Prekliči povabilo')
    await revoke!.trigger('click')
    await flushPromises()

    expect(apiMocks.getTeam).toHaveBeenCalledTimes(2)
    expect(wrapper.text()).toContain('Sprejeto')
    expect(wrapper.text()).toContain('Povabilo je že sprejeto.')
    expect(wrapper.text()).not.toContain('Prekliči povabilo')
  })

  it('serializes invitation and revocation writes for the selected company', async () => {
    let resolveRevoke: (() => void) | undefined
    apiMocks.revokeInvitation.mockImplementation(
      () =>
        new Promise<null>((resolve) => {
          resolveRevoke = () => resolve(null)
        }),
    )
    vi.spyOn(window, 'confirm').mockReturnValue(true)

    const wrapper = mount(EmployerTeamPanel, { props: { companies: [ownerCompany] } })
    await flushPromises()
    await wrapper
      .findAll('button')
      .find((button) => button.text() === 'Prekliči povabilo')!
      .trigger('click')

    expect(wrapper.get('#team-invite-email').attributes('disabled')).toBeDefined()
    expect(wrapper.get('button[type="submit"]').attributes('disabled')).toBeDefined()
    expect(wrapper.text()).toContain('Počakajte ...')

    resolveRevoke!()
    await flushPromises()
  })

  it('keeps manager access read-only', async () => {
    apiMocks.getTeam.mockResolvedValue(
      team({
        company: { id: 5, name: 'Drugo podjetje' },
        membership_role: 'manager',
        can_manage_team: false,
        can_invite: false,
      }),
    )
    const wrapper = mount(EmployerTeamPanel, { props: { companies: [managerCompany] } })
    await flushPromises()

    expect(apiMocks.getTeam).toHaveBeenCalledWith(5)
    expect(wrapper.text()).toContain('samo za branje')
    expect(wrapper.text()).toContain('življenjepise kandidatov')
    expect(wrapper.text()).toContain('interne zapiske')
    expect(wrapper.find('#team-invite-email').exists()).toBe(false)
    expect(wrapper.text()).not.toContain('Prekliči povabilo')
  })

  it('uses can_invite separately from team management permission', async () => {
    apiMocks.getTeam.mockResolvedValue(team({ can_invite: false }))
    const wrapper = mount(EmployerTeamPanel, { props: { companies: [ownerCompany] } })
    await flushPromises()

    expect(wrapper.find('#team-invite-email').exists()).toBe(false)
    expect(wrapper.text()).toContain('potrjena podjetje in e-poštni naslov lastnika')
    expect(wrapper.text()).toContain('Prekliči povabilo')
  })

  it('shows load failure without hiding the selector and retries independently', async () => {
    apiMocks.getTeam.mockRejectedValueOnce(new ApiError('Storitev ekipe ni dosegljiva.', 503))

    const wrapper = mount(EmployerTeamPanel, {
      props: { companies: [ownerCompany, managerCompany] },
    })
    expect(wrapper.find('[aria-busy="true"]').exists()).toBe(true)
    await flushPromises()

    expect(wrapper.text()).toContain('Storitev ekipe ni dosegljiva.')
    expect(wrapper.find('select').exists()).toBe(true)

    apiMocks.getTeam.mockResolvedValueOnce(team())
    const retry = wrapper.findAll('button').find((button) => button.text() === 'Poskusi znova')
    await retry!.trigger('click')
    await flushPromises()

    expect(apiMocks.getTeam).toHaveBeenCalledTimes(2)
    expect(wrapper.text()).toContain('Maja Kovač')
  })

  it('does not apply a late invitation response to a newly selected company', async () => {
    let resolveInvite: ((value: CompanyTeam['invitations'][number]) => void) | undefined
    apiMocks.invite.mockImplementation(
      () =>
        new Promise((resolve) => {
          resolveInvite = resolve
        }),
    )
    apiMocks.getTeam.mockImplementation((companyId: number) =>
      Promise.resolve(
        companyId === 4
          ? team()
          : team({
              company: { id: 5, name: 'Drugo podjetje' },
              membership_role: 'owner',
              invitations: [],
            }),
      ),
    )

    const wrapper = mount(EmployerTeamPanel, {
      props: { companies: [ownerCompany, { ...managerCompany, membership_role: 'owner' }] },
    })
    await flushPromises()
    await wrapper.get('#team-invite-email').setValue('late@example.com')
    await wrapper.get('form').trigger('submit')
    expect(
      wrapper
        .findAll('button')
        .find((button) => button.text() === 'Prekliči povabilo')
        ?.attributes('disabled'),
    ).toBeDefined()
    await wrapper.get('select').setValue('5')
    await flushPromises()

    expect((wrapper.get('#team-invite-email').element as HTMLInputElement).value).toBe('')

    resolveInvite!({
      id: 12,
      email: 'late@example.com',
      role: 'manager',
      status: 'pending',
      expires_at: '2026-07-21T10:00:00Z',
      accepted_at: null,
      revoked_at: null,
      created_at: '2026-07-13T11:00:00Z',
    })
    await flushPromises()

    expect(wrapper.text()).not.toContain('late@example.com')
    expect(wrapper.text()).not.toContain('je poslano')
  })

  it('rolls a failed revoke back only on its initiating team', async () => {
    let rejectRevoke: ((reason: unknown) => void) | undefined
    apiMocks.revokeInvitation.mockImplementation(
      () =>
        new Promise((_resolve, reject) => {
          rejectRevoke = reject
        }),
    )
    apiMocks.getTeam.mockImplementation((companyId: number) =>
      Promise.resolve(
        companyId === 4
          ? team()
          : team({
              company: { id: 5, name: 'Drugo podjetje' },
              membership_role: 'owner',
              invitations: [],
            }),
      ),
    )
    vi.spyOn(window, 'confirm').mockReturnValue(true)

    const wrapper = mount(EmployerTeamPanel, {
      props: { companies: [ownerCompany, { ...managerCompany, membership_role: 'owner' }] },
    })
    await flushPromises()
    const revoke = wrapper.findAll('button').find((button) => button.text() === 'Prekliči povabilo')
    await revoke!.trigger('click')
    await wrapper.get('select').setValue('5')
    await flushPromises()

    rejectRevoke!(new ApiError('Preklic ni uspel.', 503))
    await flushPromises()

    expect(wrapper.text()).not.toContain('pending@example.com')
    expect(wrapper.text()).not.toContain('Preklic ni uspel.')
  })
})
