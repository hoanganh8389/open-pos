// [2027-01-02 Võ Hoàng] G11 — khuôn trả lời của POS Local API tại máy: y như TGS_POS_Local_Api::ok / fail của WP (đóng góp)
import { createHash } from 'node:crypto'

export type ApiReq = {
  method: string
  /** Đường dẫn sau gốc API, ví dụ /pos/orders. */
  path: string
  query: URLSearchParams
  headers: Record<string, string>
  body: unknown
  rawBody: string
}

export type ApiRes = { status: number; body: unknown; headers?: Record<string, string> }

export const SOURCE_HEADER = 'desktop-local'

/** { ok: true, data } — như TGS_POS_Local_Api::ok (không đệm). */
export function ok(data: unknown, status = 200, headers: Record<string, string> = {}): ApiRes {
  return { status, body: { ok: true, data }, headers: { 'Cache-Control': 'no-store', 'X-TGS-POS-Source': SOURCE_HEADER, ...headers } }
}

/** Lỗi nghiệp vụ: giữ code / message kiểu WP + khuôn kế toán { ok:false, error:{ code, message, details } } — như TGS_POS_Local_Api::fail. */
export function fail(code: string, message: string, status = 422, details?: unknown): ApiRes {
  const error: Record<string, unknown> = { code, message }
  if (details !== undefined && details !== null) error.details = details
  return { status, body: { code, message, data: { status }, ok: false, error }, headers: { 'Cache-Control': 'no-store' } }
}

export const isRecord = (v: unknown): v is Record<string, unknown> => typeof v === 'object' && v !== null && !Array.isArray(v)

/** Thân JSON là object hay không (TGS_POS_Local_Api::body trả null khi không phải mảng). */
export function bodyObject(req: ApiReq): Record<string, unknown> | null {
  return isRecord(req.body) ? req.body : null
}

/** Mã máy bán: thân `deviceId` hoặc header X-Device-Id; chữ / số / . _ : - tối đa 64 (TGS_POS_Local_Api::device_id). */
export function deviceIdOf(req: ApiReq, body: Record<string, unknown> | null): string {
  const raw = body && typeof body.deviceId === 'string' ? body.deviceId : req.headers['x-device-id'] ?? ''
  const v = raw.trim()
  return /^[A-Za-z0-9._:-]{1,64}$/.test(v) ? v : ''
}

/** Ngày Y-m-d hợp lệ hoặc ''. */
export function dateOrEmpty(v: unknown): string {
  if (typeof v !== 'string' || !/^\d{4}-\d{2}-\d{2}$/.test(v)) return ''
  const d = new Date(`${v}T00:00:00Z`)
  return !Number.isNaN(d.getTime()) && d.toISOString().slice(0, 10) === v ? v : ''
}

export const sha256 = (s: string): string => createHash('sha256').update(s).digest('hex')

/** Số đồng nguyên ≥ 0 hoặc null (TGS_POS_Local_Shift::vnd). */
export function vnd(v: unknown): number | null {
  return typeof v === 'number' && Number.isInteger(v) && v >= 0 ? v : null
}
