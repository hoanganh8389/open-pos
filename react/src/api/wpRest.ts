// [2026-11-25 Võ Hoàng] Lời gọi REST WP (tgs-pos/v1) dùng chung cho các màn sau bán thay trang cũ (đóng góp)
import { BOOT } from '@/infrastructure/posBoot'
import { ApiError, validRequestId } from './client'
import type { components } from './schema'

// REST của WP (namespace tgs-pos/v1): cookie đăng nhập + nonce `wp_rest` (trang vỏ truyền qua __POS_BOOT__), như cổng QR /
// thêm khách. Khuôn REST của WP: thành công trả thẳng đối tượng; lỗi { code, message, data: { status, details } } → ApiError
// (details = nguyên `data` của AJAX cũ khi endpoint gọi lại handler AJAX). Dev / test: fake trong src/mocks.

export type WpErrorBody = components['schemas']['WpErrorBody']

const WP_REST: string = BOOT?.wpRest ?? '/wp-json/'

/** URL tuyệt đối của `tgs-pos/v1<path>`. Fake API (MSW) dùng chung hàm này để khớp đúng URL. */
export function wpRestUrl(path: string): string {
  return new URL(`${WP_REST.replace(/\/?$/, '/')}tgs-pos/v1${path}`, globalThis.location?.origin ?? 'http://localhost').href
}

export type WpRestOptions = {
  method?: 'GET' | 'POST' | 'DELETE'
  query?: Record<string, string | number | undefined>
  /** Thân JSON. */
  body?: unknown
  /** Thân multipart (tải ảnh). */
  form?: FormData
  signal?: AbortSignal
}

export async function wpRest<T>(path: string, o: WpRestOptions = {}): Promise<T> {
  const u = new URL(wpRestUrl(path))
  for (const [k, v] of Object.entries(o.query ?? {})) if (v !== undefined && v !== '') u.searchParams.set(k, String(v))
  const headers: Record<string, string> = BOOT?.wpNonce ? { 'X-WP-Nonce': BOOT.wpNonce } : {}
  const sentRequestId = u.origin === globalThis.location?.origin ? globalThis.crypto?.randomUUID?.() : undefined
  if (sentRequestId) headers['X-Request-Id'] = sentRequestId
  let body: BodyInit | undefined
  if (o.form) body = o.form
  else if (o.body !== undefined) {
    headers['Content-Type'] = 'application/json'
    body = JSON.stringify(o.body)
  }
  let res: Response
  try {
    res = await fetch(u.href, { method: o.method ?? (body ? 'POST' : 'GET'), credentials: 'same-origin', headers, body, signal: o.signal })
  } catch (e) {
    if (e instanceof DOMException && e.name === 'AbortError') throw e
    throw new ApiError(0, { code: 'NETWORK_ERROR', message: 'Không kết nối được website' }, sentRequestId)
  }
  const requestId = validRequestId(res.headers.get('X-Request-Id')) ?? sentRequestId
  const json = (await res.json().catch(() => null)) as unknown
  if (!res.ok) {
    const e = (json ?? {}) as Partial<WpErrorBody>
    throw new ApiError(res.status, { code: e.code ?? 'GATEWAY_ERROR', message: e.message ?? `Website từ chối (HTTP ${res.status})`, details: e.data?.details }, requestId)
  }
  if (json === null) throw new ApiError(res.status, { code: 'GATEWAY_ERROR', message: `Website trả lời không đọc được (HTTP ${res.status})` }, requestId)
  return json as T
}

/** Viết gọn cho GET / POST JSON (các màn Sổ CSKH, nhật ký, cài đặt, giao diện, đào tạo). */
wpRest.get = <T>(path: string, query?: WpRestOptions['query'], signal?: AbortSignal): Promise<T> => wpRest<T>(path, { query, signal })
wpRest.post = <T>(path: string, body: unknown): Promise<T> => wpRest<T>(path, { method: 'POST', body })
