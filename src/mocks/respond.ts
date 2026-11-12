import { delay, HttpResponse } from 'msw'
import { ERROR_STATUS, type ErrorCode } from '@tgs/pos-core'
import { KETOAN_MODULE, apiUrl } from '@/api/client'
import { REAL_GROUPS } from '@/app/env'
import { messageFor } from '@/core/messages/vi'
import type { PageMeta } from '@/api/types'
import { db } from './db'
import { isActive, latencyMs } from './scenarios'

// Khuôn phản hồi giống tgs-ketoan (docs 06 §1): { ok, data, meta } / { ok:false, error }.

export const url = apiUrl

export function ok<T>(data: T, init: { status?: number; meta?: PageMeta; headers?: HeadersInit } = {}) {
  return HttpResponse.json({ ok: true, data, ...(init.meta ? { meta: init.meta } : {}) }, init)
}

export function fail(code: ErrorCode | 'NOT_FOUND', details?: unknown, message?: string, status?: number) {
  return HttpResponse.json(
    { ok: false, error: { code, message: message ?? messageFor(code), details } },
    { status: status ?? ERROR_STATUS[code] },
  )
}

/**
 * Chạy trước mọi handler: độ trễ giả và các kịch bản áp cho toàn bộ API.
 * Trả về Response nếu kịch bản chặn request, undefined nếu đi tiếp.
 */
/** Phiên do API thật cấp (fake không có trong db.tokens). */
const REAL_AUTH = KETOAN_MODULE || REAL_GROUPS.includes('auth')

export async function guard(request: Request, opts: { anonymous?: boolean } = {}): Promise<Response | undefined> {
  await delay(latencyMs())
  if (isActive('offline')) return HttpResponse.error()
  // API kế toán (module pos) chết, WP vẫn sống → máy bán chuyển chế độ dự phòng (docs 16).
  if (isActive('pg_down')) return fail('SOURCE_A_UNAVAILABLE', undefined, 'API kế toán không phản hồi (giả pg_down)', 503)
  if (isActive('network_flaky') && Math.random() < 0.2) {
    return fail('SOURCE_A_UNAVAILABLE', undefined, 'Lỗi giả 503 (network_flaky)', 503)
  }
  if (opts.anonymous) return undefined
  const token = request.headers.get('Authorization')?.replace(/^Bearer /, '')
  // Đăng nhập đi API thật (module kế toán, hoặc nhóm auth thật ở hybrid): phần giả không tra được phiên thật,
  // chỉ cần có phiên; hết hạn thì API thật tự báo.
  if (REAL_AUTH) return token && !isActive('session_expired') ? undefined : fail('UNAUTHORIZED', undefined, undefined, 401)
  const session = token ? db.tokens.get(token) : undefined
  if (!session || session.expiresAt < Date.now() || isActive('session_expired')) {
    return fail('UNAUTHORIZED', undefined, undefined, 401)
  }
  return undefined
}

export function deviceIdOf(request: Request): string {
  return request.headers.get('X-Device-Id') ?? 'unknown-device'
}
