// [2026-11-25 Võ Hoàng] Gọi REST tgs-pos/v1 của website cho các màn thay trang phụ (Sổ CSKH, nhật ký, cài đặt, giao diện, đào tạo) (đóng góp)
import { BOOT } from '@/app/boot'
import { ApiError, type Query } from './client'

// REST của website (tgs_pos TGS_POS_Backoffice_Rest): cookie đăng nhập + nonce `wp_rest` (như cổng thêm khách, cổng QR). Phản hồi theo
// khuôn REST của WP — thành công là dữ liệu trần, lỗi là { code, message, data: { status } } → đổi về ApiError. Dev / test: MSW giả
// đúng các URL này (src/mocks/handlers/group-b/wpBackoffice.ts).

const WP_REST: string = BOOT?.wpRest ?? '/wp-json/'

/** URL tuyệt đối của một đường tgs-pos/v1 (MSW dùng chung hàm này để khớp đúng URL). */
export function wpRestUrl(path: string): string {
  return new URL(`${WP_REST.replace(/\/?$/, '/')}tgs-pos/v1${path}`, globalThis.location?.origin ?? 'http://localhost').href
}

async function send<T>(method: 'GET' | 'POST', path: string, opts: { query?: Query; body?: unknown; signal?: AbortSignal } = {}): Promise<T> {
  const qs = new URLSearchParams()
  for (const [k, v] of Object.entries(opts.query ?? {})) if (v !== undefined && v !== '') qs.set(k, String(v))
  const s = qs.toString()
  let res: Response
  try {
    res = await fetch(`${wpRestUrl(path)}${s ? `?${s}` : ''}`, {
      method,
      credentials: 'same-origin',
      signal: opts.signal,
      headers: { ...(opts.body !== undefined ? { 'Content-Type': 'application/json' } : {}), ...(BOOT?.wpNonce ? { 'X-WP-Nonce': BOOT.wpNonce } : {}) },
      body: opts.body === undefined ? undefined : JSON.stringify(opts.body),
    })
  } catch (e) {
    if ((e as Error)?.name === 'AbortError') throw e
    throw new ApiError(0, { code: 'NETWORK_ERROR', message: 'Không kết nối được website' })
  }
  const json = (await res.json().catch(() => null)) as unknown
  if (!res.ok) {
    const e = (json ?? {}) as { code?: string; message?: string }
    throw new ApiError(res.status, { code: e.code ?? 'WP_ERROR', message: e.message ?? `Website trả lỗi (HTTP ${res.status})` })
  }
  return json as T
}

export const wpRest = {
  get: <T>(path: string, query?: Query, signal?: AbortSignal) => send<T>('GET', path, { query, signal }),
  post: <T>(path: string, body: unknown) => send<T>('POST', path, { body }),
}
