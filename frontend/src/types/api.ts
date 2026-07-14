export type FieldErrors = Record<string, string[]>

export interface LaravelErrorPayload {
  message?: string
  errors?: FieldErrors
}

export interface PaginationMeta {
  current_page: number
  last_page: number
  per_page: number
  total: number
}

export interface PaginatedResponse<T> {
  data: T[]
  meta?: PaginationMeta
}

export type DataResponse<T> = T | { data: T }
