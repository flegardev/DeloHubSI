export type UserRole = 'candidate' | 'employer' | 'admin'

export interface AuthUser {
  id: number
  name: string
  email: string
  role: UserRole
  email_verified: boolean
  locale: string
  processing_restricted_at: string | null
  created_at: string
}

export interface LoginCredentials {
  email: string
  password: string
}

export interface RegisterPayload {
  name: string
  email: string
  password: string
  password_confirmation: string
  role: Exclude<UserRole, 'admin'>
  terms_accepted: boolean
  terms_version: string
  privacy_version: string
}

export interface ForgotPasswordPayload {
  email: string
}

export interface ResetPasswordPayload {
  token: string
  email: string
  password: string
  password_confirmation: string
}

export interface AuthResult {
  user: AuthUser
  token: string
}

export type AuthApiResponse = AuthResult | { data: AuthResult }
export type UserApiResponse = AuthUser | { data: AuthUser | { user: AuthUser } }
