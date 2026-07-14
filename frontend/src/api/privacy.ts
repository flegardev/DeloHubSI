import { apiClient } from './client'
import { unwrapData } from './jobs'
import type { DataResponse } from '@/types/api'
import type {
  AccountErasurePayload,
  PrivacyRequest,
  PrivacyRestrictionResult,
} from '@/types/privacy'

export const candidatePrivacyApi = {
  async getRequests(): Promise<PrivacyRequest[]> {
    return unwrapData(
      await apiClient.get<DataResponse<PrivacyRequest[]>>('/candidate/privacy/requests'),
    )
  },

  async exportData(): Promise<Record<string, unknown>> {
    return unwrapData(
      await apiClient.get<DataResponse<Record<string, unknown>>>('/candidate/privacy/export'),
    )
  },

  async restrict(password: string): Promise<PrivacyRestrictionResult> {
    return unwrapData(
      await apiClient.post<DataResponse<PrivacyRestrictionResult>>(
        '/candidate/privacy/restriction',
        { password },
      ),
    )
  },

  async unrestrict(password: string): Promise<PrivacyRestrictionResult> {
    return unwrapData(
      await apiClient.delete<DataResponse<PrivacyRestrictionResult>>(
        '/candidate/privacy/restriction',
        { body: JSON.stringify({ password }) },
      ),
    )
  },

  eraseAccount(payload: AccountErasurePayload): Promise<null> {
    return apiClient.delete<null>('/candidate/privacy/account', {
      body: JSON.stringify(payload),
    })
  },
}
