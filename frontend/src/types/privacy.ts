export type PrivacyRequestType = 'export' | 'restriction' | 'erasure'
export type PrivacyRequestStatus = 'pending' | 'processing' | 'completed' | 'rejected' | 'cancelled'

export interface PrivacyRequest {
  reference: string
  type: PrivacyRequestType
  status: PrivacyRequestStatus
  outcome_code: string | null
  requested_at: string
  completed_at: string | null
  cancelled_at: string | null
}

export interface PrivacyRestrictionResult {
  processing_restricted_at: string | null
  request: PrivacyRequest
}

export interface AccountErasurePayload {
  password: string
  confirmation: 'DELETE'
  acknowledge_retained_history: true
}
