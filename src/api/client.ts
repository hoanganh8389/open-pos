import type { ApiErrorBody } from '@tgs/pos-core'
import { BOOT } from '@/app/boot'
import { messageFor } from '@/core/messages/vi'
import { getDeviceId, useSession } from './session'
import type { ApiEnvelope, AuthTokens, PageMeta } from './types'

// Lớp gọi API duy nhất (docs 07 §1): gắn JWT, X-Branch, X-Device-Id, Idempotency-Key;
// tự refresh một lần khi 401; đổi mọi lỗi về ApiError có `code`.

export const API_BASE: string = BOOT?.apiBase ?? import.meta.env.VITE_API_BASE ?? '/api/v1'

export class ApiError extends Error {
  readonly code: string
  readonly status: number
  readonly details: unknown

  constructor(status: number, body: ApiErrorBody) {
    super(messageFor(body.code, body.message))
    this.name = 'ApiError'
    this.code = body.code
    this.status = status
    this.details = body.details
  }

  /** Lỗi mạng / server tạm thời: được tự gửi lại với cùng Idempotency-Key. */
  get retryable(): boolean {
    return this.code === 'NETWORK_ERROR' || this.code === 'IN_PROGRESS' || this.status >= 500
  }
}

export type Query = Record<string, string | number | undefined>

export type RequestOptions = {
  method?: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE'
  body?: unknown
  query?: Query
  idempotencyKey?: string
  signal?: AbortSignal
  /** Không gắn token (đăng nhập, refresh). */
  anonymous?: boolean
}

export type ApiResult<T> = { data: T; meta?: PageMeta; replayed: boolean }

export async function request<T>(path: string, opts: RequestOptions = {}): Promise<ApiResult<T>> {
  const res = await send(path, opts)
  if (res.status === 401 && !opts.anonymous && (await refreshOnce())) {
    return parse<T>(await send(path, opts))
  }
  return parse<T>(res)
}

export const api = {
  get: <T>(path: string, query?: Query, signal?: AbortSignal) =>
    request<T>(path, { query, signal }).then((r) => r.data),
  post: <T>(path: string, body: unknown, opts: Omit<RequestOptions, 'method' | 'body'> = {}) =>
    request<T>(path, { ...opts, method: 'POST', body }),
}

/** URL tuyệt đối của một endpoint. Fake API (MSW) dùng chung hàm này để khớp đúng URL. */
export function apiUrl(path: string): string {
  return new URL(`${API_BASE}${path}`, globalThis.location?.origin ?? 'http://localhost').href
}

function url(path: string, query?: Query): string {
  const qs = new URLSearchParams()
  for (const [k, v] of Object.entries(query ?? {})) if (v !== undefined) qs.set(k, String(v))
  const s = qs.toString()
  return `${apiUrl(path)}${s ? `?${s}` : ''}`
}

async function send(path: string, opts: RequestOptions): Promise<Response> {
  const { accessToken, branchCode } = useSession.getState()
  const headers: Record<string, string> = { Accept: 'application/json', 'X-Device-Id': getDeviceId() }
  if (opts.body !== undefined) headers['Content-Type'] = 'application/json'
  if (!opts.anonymous && accessToken) headers.Authorization = `Bearer ${accessToken}`
  if (branchCode) headers['X-Branch'] = branchCode
  if (opts.idempotencyKey) headers['Idempotency-Key'] = opts.idempotencyKey
  try {
    return await fetch(url(path, opts.query), {
      method: opts.method ?? 'GET',
      headers,
      body: opts.body === undefined ? undefined : JSON.stringify(opts.body),
      signal: opts.signal,
    })
  } catch (err) {
    if (err instanceof DOMException && err.name === 'AbortError') throw err
    throw new ApiError(0, { code: 'NETWORK_ERROR', message: 'Không kết nối được máy chủ' })
  }
}

async function parse<T>(res: Response): Promise<ApiResult<T>> {
  let body: ApiEnvelope<T> | null = null
  try {
    body = (await res.json()) as ApiEnvelope<T>
  } catch {
    // Không phải JSON (proxy lỗi, trang HTML…): xử lý như lỗi server bên dưới.
  }
  if (body?.ok === true) {
    return { data: body.data, meta: body.meta, replayed: res.headers.get('Idempotent-Replayed') === 'true' }
  }
  if (body?.ok === false) throw new ApiError(res.status, body.error)
  throw new ApiError(res.status, {
    code: res.status >= 500 ? 'SERVER_ERROR' : 'BAD_RESPONSE',
    message: `HTTP ${res.status}`,
  })
}

let refreshing: Promise<boolean> | null = null

// Nhiều request cùng gặp 401 thì chỉ refresh một lần.
function refreshOnce(): Promise<boolean> {
  refreshing ??= (async () => {
    const { refreshToken, setTokens, signOut } = useSession.getState()
    if (!refreshToken) return false
    try {
      const res = await send('/pos/auth/refresh', { method: 'POST', body: { refreshToken }, anonymous: true })
      const { data } = await parse<Pick<AuthTokens, 'accessToken' | 'refreshToken'>>(res)
      setTokens(data.accessToken, data.refreshToken)
      return true
    } catch {
      signOut()
      return false
    }
  })().finally(() => {
    refreshing = null
  })
  return refreshing
}
