import { apiClient } from './client'
import type { DataResponse } from '@/types/api'
import type {
  CompanyInvitation,
  CompanyInvitationAcceptance,
  CompanyInvitationPreview,
  CompanyTeam,
} from '@/types/employer'

function unwrapData<T>(response: DataResponse<T>): T {
  return typeof response === 'object' && response !== null && 'data' in response
    ? response.data
    : response
}

export const employerTeamApi = {
  async getTeam(companyId: number): Promise<CompanyTeam> {
    return unwrapData(
      await apiClient.get<DataResponse<CompanyTeam>>(`/employer/companies/${companyId}/team`),
    )
  },

  async invite(companyId: number, email: string): Promise<CompanyInvitation> {
    return unwrapData(
      await apiClient.post<DataResponse<CompanyInvitation>>(
        `/employer/companies/${companyId}/invitations`,
        { email },
      ),
    )
  },

  revokeInvitation(companyId: number, invitationId: number): Promise<null> {
    return apiClient.delete<null>(`/employer/companies/${companyId}/invitations/${invitationId}`)
  },
}

export const companyInvitationApi = {
  async preview(token: string): Promise<CompanyInvitationPreview> {
    return unwrapData(
      await apiClient.post<DataResponse<CompanyInvitationPreview>>('/company-invitations/preview', {
        token,
      }),
    )
  },

  async accept(token: string): Promise<CompanyInvitationAcceptance> {
    return unwrapData(
      await apiClient.post<DataResponse<CompanyInvitationAcceptance>>(
        '/company-invitations/accept',
        { token },
      ),
    )
  },
}

export { unwrapData }
