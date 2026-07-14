import { beforeEach, describe, expect, it, vi } from 'vitest'
import { apiClient } from '../client'
import { companyInvitationApi, employerTeamApi } from '../employer'

const team = {
  company: { id: 12, name: 'Primer d.o.o.' },
  membership_role: 'owner' as const,
  can_manage_team: true,
  can_invite: true,
  members: [
    {
      id: 1,
      user_id: 15,
      name: 'Maja Kovač',
      email: 'maja@example.com',
      role: 'owner' as const,
      joined_at: '2026-07-01T10:00:00Z',
    },
  ],
  invitations: [],
}

const invitation = {
  id: 7,
  email: 'nova@example.com',
  role: 'manager' as const,
  status: 'pending' as const,
  expires_at: '2026-07-20T10:00:00Z',
  accepted_at: null,
  revoked_at: null,
  created_at: '2026-07-13T10:00:00Z',
}

describe('employer team API', () => {
  beforeEach(() => vi.restoreAllMocks())

  it('uses the nested team and invitation endpoints', async () => {
    const get = vi.spyOn(apiClient, 'get').mockResolvedValue({ data: team })
    const post = vi.spyOn(apiClient, 'post').mockResolvedValue({ data: invitation })
    const remove = vi.spyOn(apiClient, 'delete').mockResolvedValue(null)

    await expect(employerTeamApi.getTeam(12)).resolves.toEqual(team)
    await expect(employerTeamApi.invite(12, 'nova@example.com')).resolves.toEqual(invitation)
    await expect(employerTeamApi.revokeInvitation(12, 7)).resolves.toBeNull()

    expect(get).toHaveBeenCalledWith('/employer/companies/12/team')
    expect(post).toHaveBeenCalledWith('/employer/companies/12/invitations', {
      email: 'nova@example.com',
    })
    expect(remove).toHaveBeenCalledWith('/employer/companies/12/invitations/7')
  })

  it('keeps invitation tokens in request bodies', async () => {
    const preview = {
      company: { id: 12, name: 'Primer d.o.o.' },
      email_hint: 'n***@example.com',
      role: 'manager' as const,
      status: 'pending' as const,
      expires_at: '2026-07-20T10:00:00Z',
    }
    const acceptance = {
      ...invitation,
      status: 'accepted' as const,
      accepted_at: '2026-07-13T11:00:00Z',
      company: { ...preview.company, logo_url: null, verified: true },
    }
    const post = vi
      .spyOn(apiClient, 'post')
      .mockResolvedValueOnce({ data: preview })
      .mockResolvedValueOnce({ data: acceptance })

    await expect(companyInvitationApi.preview('secret-token')).resolves.toEqual(preview)
    await expect(companyInvitationApi.accept('secret-token')).resolves.toEqual(acceptance)

    expect(post).toHaveBeenNthCalledWith(1, '/company-invitations/preview', {
      token: 'secret-token',
    })
    expect(post).toHaveBeenNthCalledWith(2, '/company-invitations/accept', {
      token: 'secret-token',
    })
  })
})
