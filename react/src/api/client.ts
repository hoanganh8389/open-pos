import type { ApiErrorBody } from '@tgs/pos-core'
import { BOOT, type WebsiteCodeSeq } from '@/infrastructure/posBoot'
import { noteServerTime } from '@/core/clockSkew'
import { messageFor } from '@/core/messages/vi'
import { getDeviceId, useSession } from './session'
import { INBOUND_BAD_RESPONSE, INBOUND_IMPLAUSIBLE, inspectInbound, logInbound } from './inbound/guard'
import type { ApiEnvelope, AuthTokens, PageMeta } from './types'

// Lớp gọi API duy nhất (docs 07 §1): gắn JWT, X-Branch, X-Device-Id, Idempotency-Key;
// tự refresh một lần khi 401; đổi mọi lỗi về ApiError có `code`.

export const API_BASE: string = BOOT?.apiBase ?? import.meta.env.VITE_API_BASE ?? '/api/v1'

/**
 * Gốc API là module `pos` của phần mềm kế toán (`…/api/v1/m`, kế hoạch module POS, S-MP-8). Khi đó đăng nhập đi qua
 * `/api/v1/auth/wp-sso` của Core và mã lỗi nghiệp vụ nằm ở `details.reason` (xem toApiErrorBody).
 */
export const KETOAN_MODULE: boolean = /\/m\/?$/.test(API_BASE)

/** Gốc API của Core kế toán (bỏ `/m`): đăng nhập, `/auth/me`. */
export const CORE_BASE: string = API_BASE.replace(/\/m\/?$/, '')

// [2026-12-24 Võ Hoàng] G5 — shop nguồn `local`: WP ghi gốc đơn; các đường bán đi REST WP cùng hợp đồng /pos/* (đóng góp)
/** Shop ở nguồn `local` (trang vỏ báo BOOT.sourceMode; mặc định ketoan). */
export const LOCAL_SOURCE: boolean = BOOT?.sourceMode === 'local'

// [2027-01-02 Võ Hoàng] G10 — shop `local`: voucher / điểm dùng được khi gọi được kế toán (đọc thẳng kế toán bằng phiên máy; lúc bán WP gửi ngay đơn lên kế toán) (đóng góp)
/** Shop nguồn `local` có bật G10 (BOOT.localVoucher). Tắt → voucher / điểm chặn như trước G10. */
export const LOCAL_VOUCHER: boolean = LOCAL_SOURCE && BOOT?.localVoucher === true

/** Gốc REST WP của các đường bán khi nguồn `local` (…/wp-json/tgs-pos/v1). */
export const WP_POS_BASE: string = `${(BOOT?.wpRest ?? '/wp-json/').replace(/\/?$/, '/')}tgs-pos/v1`

// [2026-12-25 Võ Hoàng] G7 — khuyến mãi tại chỗ: chương trình BH18 đã kéo về + hạn mức số lượng đọc ở WP (đóng góp)
// [2026-12-25 Võ Hoàng] G8 — tra / kiểm khách theo SĐT ở WP (sổ khách shop + danh bạ mạng) khi nguồn `local` (đóng góp)
// [2026-12-30 Võ Hoàng] G7 — lượt còn của chương trình (GET /pos/promo/quota, NT-BH-025) hỏi WP: lượt đơn WP chưa lên kế toán vẫn được đếm (đóng góp)
// [2026-12-25 Võ Hoàng] G8 — hoàn / đổi đơn gốc WP: tra đơn theo mã, phần còn trả được, phiếu trả, yêu cầu trả quá hạn, đổi hàng đi WP (đóng góp)
const LOCAL_GET = new Set(['/pos/bootstrap', '/pos/catalog/snapshot', '/pos/catalog/search', '/pos/stock', '/pos/customers', '/pos/customers/lookup', '/pos/customers/check', '/pos/shifts/current', '/pos/promotions', '/pos/promo/limits', '/pos/promo/quota', '/pos/orders/lookup'])
const LOCAL_GET_PATTERNS = [/^\/pos\/orders\/[A-Za-z0-9._:-]{1,64}\/returnable$/]
const LOCAL_POST = new Set(['/pos/orders', '/pos/sequences/reserve', '/pos/shifts/open', '/pos/shifts/close', '/pos/returns', '/pos/return-approvals', '/pos/exchanges'])
// [2026-12-25 Võ Hoàng] G8 — đơn QR chờ tiền của shop `local` nằm ở WP: xác nhận đã nhận tiền / tạo mã mới / huỷ đi WP (đóng góp)
const LOCAL_POST_PATTERNS = [/^\/pos\/orders\/[0-9a-f-]{8,64}\/qr\/(confirm|renew)$/i, /^\/pos\/orders\/[0-9a-f-]{8,64}\/cancel$/i]

/**
 * Đường đi REST WP khi shop ở nguồn `local` (TGS_POS_Doc_Lap_Rest / Local_Sequence / Local_Orders / Local_Shift / Promo_Rest G7). Đường khác
 * (báo cáo, hoàn / đổi…) vẫn đi kế toán: kế toán không trả lời thì màn đó báo lỗi như hôm nay, màn bán vẫn bán (P-0).
 */
export function localRoute(path: string, method: RequestOptions['method'] = 'GET', enabled = LOCAL_SOURCE): boolean {
  if (!enabled) return false
  return method === 'GET' ? LOCAL_GET.has(path) || LOCAL_GET_PATTERNS.some((re) => re.test(path)) : method === 'POST' && (LOCAL_POST.has(path) || LOCAL_POST_PATTERNS.some((re) => re.test(path)))
}

/** G8: WP báo đơn không phải đơn gốc WP của shop (bán khi còn nguồn kế toán / shop khác) → hỏi kế toán như cũ. */
export const LOCAL_ORDER_NOT_FOUND = 'POS_LOCAL_ORDER_NOT_FOUND'
const LOCAL_FALLBACK = new Set(['/pos/orders/lookup', '/pos/returns', '/pos/return-approvals', '/pos/exchanges'])

/** Đường hoàn / đổi đi WP mà WP không có đơn gốc → gửi lại kế toán (kế toán sập thì màn đó báo lỗi như hôm nay). */
export function localFallsBack(path: string, err: unknown, enabled = LOCAL_SOURCE): boolean {
  return enabled && err instanceof ApiError && err.status === 404 && err.code === LOCAL_ORDER_NOT_FOUND && (LOCAL_FALLBACK.has(path) || LOCAL_GET_PATTERNS.some((re) => re.test(path)))
}

/** Đường đọc voucher / điểm thành viên (module loyalty / voucher của kế toán). */
export function loyaltyPath(path: string): boolean {
  return path.startsWith('/pos/loyalty/') || path === '/pos/vouchers/customer' || /^\/pos\/customers\/[^/]+\/loyalty$/.test(path)
}

/**
 * Voucher / điểm thành viên: chặn khi nguồn `local` (chốt 24/12 ý 8 — Khánh phụ trách) — trừ khi G10 bật (BOOT.localVoucher): khi đó
 * đọc thẳng kế toán như shop nguồn ketoan, kế toán không trả lời thì báo LOCAL_VOUCHER_DOWN_MESSAGE (localVoucherDown).
 */
export function localBlocked(path: string, enabled = LOCAL_SOURCE && !LOCAL_VOUCHER): boolean {
  return enabled && loyaltyPath(path)
}

export const LOCAL_VOUCHER_MESSAGE = 'Voucher / điểm thành viên tạm chưa dùng được khi cửa hàng bán độc lập (đơn ghi ở website). Bán không voucher / điểm.'
/** G10: câu khi kế toán không trả lời (cùng câu TGS_POS_Local_Voucher::MSG_DOWN của website). */
export const LOCAL_VOUCHER_DOWN_MESSAGE = 'Voucher / điểm cần kết nối kế toán: kế toán đang không trả lời. Bỏ voucher / điểm để bán, hoặc thử lại sau.'

/** G10: đọc voucher / điểm của shop `local` mà kế toán không trả lời (mất mạng / quá giờ / lỗi máy chủ) → lỗi 409 câu rõ, như lúc bán. */
export function localVoucherDown(path: string, err: unknown, enabled = LOCAL_VOUCHER): ApiError | null {
  if (!enabled || !loyaltyPath(path) || !(err instanceof ApiError) || !err.retryable) return null
  return new ApiError(409, { code: 'VOUCHER_NOT_AVAILABLE', message: LOCAL_VOUCHER_DOWN_MESSAGE }, err.requestId)
}

export function validRequestId(value: string | null | undefined): string | undefined {
  return value && /^[A-Za-z0-9._:-]{1,96}$/.test(value) ? value : undefined
}

export class ApiError extends Error {
  readonly requestId?: string
  readonly code: string
  readonly status: number
  readonly details: unknown
  /** [2026-11-25 Võ Hoàng] Câu lỗi nguyên văn của máy chủ (mã có câu cố định như FORBIDDEN thì `message` là câu cố định). */
  readonly serverMessage: string

  constructor(status: number, body: ApiErrorBody, requestId?: string | null) {
    super(messageFor(body.code, body.message))
    this.name = 'ApiError'
    this.requestId = validRequestId(requestId)
    this.code = body.code
    this.status = status
    this.details = body.details
    this.serverMessage = body.message ?? ''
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
  /** Gốc khác API_BASE (đăng nhập ở Core kế toán). */
  base?: string
}

export type ApiResult<T> = { data: T; meta?: PageMeta; replayed: boolean; requestId?: string }

export async function request<T>(path: string, opts: RequestOptions = {}): Promise<ApiResult<T>> {
  try {
    return await requestOnce<T>(path, opts)
  } catch (err) {
    if (!opts.base && localFallsBack(path, err)) return requestOnce<T>(path, { ...opts, base: API_BASE })
    throw localVoucherDown(path, err) ?? err
  }
}

async function requestOnce<T>(path: string, opts: RequestOptions): Promise<ApiResult<T>> {
  if (localBlocked(path)) throw new ApiError(409, { code: 'VOUCHER_NOT_AVAILABLE', message: LOCAL_VOUCHER_MESSAGE })
  const branch = useSession.getState().branchCode
  let res = await send(path, opts)
  // [2026-12-26 Võ Hoàng] G9a — shop `local`: trang mở lại từ bản lưu máy lúc mất mạng mang nonce cũ → website trả 403
  // rest_cookie_invalid_nonce; xin nonce mới (cookie vẫn sống) rồi gửi lại một lần (yêu cầu bị chặn trước khi xử lý nên gửi lại an toàn) (đóng góp)
  if (res.status === 403 && !opts.base && localRoute(path, opts.method ?? 'GET') && (await staleNonce(res)) && (await refreshWpNonce())) res = await send(path, opts)
  if (res.status === 401 && !opts.anonymous && (await refreshOnce())) {
    if (opts.idempotencyKey && branch !== useSession.getState().branchCode) {
      throw new ApiError(409, { code: 'BRANCH_CHANGED', message: 'Chi nhánh đã đổi. Kiểm tra lại giao dịch trước khi gửi tiếp.' })
    }
    return guardInbound(path, opts, branch, await parse<T>(await send(path, opts)))
  }
  return guardInbound(path, opts, branch, await parse<T>(res))
}

/**
 * G1 — ranh giới tin cậy: phản hồi thành công của kế toán qua lớp kiểm chung (api/inbound/guard.ts) TRƯỚC khi tới người gọi,
 * nên không có dữ liệu sai nào vào React Query, IndexedDB (danh mục, bootstrap, khuyến mãi đã nhớ) hay state.
 * Vi phạm → ApiError 502 (máy chủ phía trên trả dữ liệu không dùng được): `retryable` như lỗi máy chủ, nên mọi nơi đã có đường lùi
 * dùng lại đúng đường đó — bootstrap / danh mục giữ bản đã lưu, khuyến mãi dùng kết quả đã nhớ của giỏ, chốt đơn ra trạng thái
 * "chưa rõ" (không báo thành công, không tự gửi lại: orders.ts). Mã yêu cầu giữ nguyên.
 * Công tắc `strictInbound` của vỏ WP (TGS_POS_STRICT_INBOUND = false trong wp-config) chỉ ghi nhật ký, không chặn — đường quay về;
 * khoá nguy hiểm (__proto__…) luôn bị chặn.
 */
export function guardInbound<T>(path: string, opts: RequestOptions, branch: string | null, result: ApiResult<T>, strict = BOOT?.strictInbound !== false,
  local = !opts.base && localRoute(path, opts.method ?? 'GET')): ApiResult<T> {
  const verdict = inspectInbound({ method: opts.method ?? 'GET', path, branch, query: opts.query, body: opts.body, local }, result.data)
  if (!verdict) return result
  const enforced = strict || verdict.issues.some((i) => i.rule === 'dangerous-key')
  logInbound(verdict, result.requestId, enforced)
  if (!enforced) return result
  throw new ApiError(502, { code: verdict.code, message: '', details: { endpoint: verdict.endpoint, issues: verdict.issues } }, result.requestId)
}

/** Lỗi do lớp kiểm G1 từ chối phản hồi (không phải lỗi mạng / máy chủ báo). */
export const isRejectedResponse = (err: unknown): boolean =>
  err instanceof ApiError && (err.code === INBOUND_BAD_RESPONSE || err.code === INBOUND_IMPLAUSIBLE)

export const api = {
  get: <T>(path: string, query?: Query, signal?: AbortSignal) =>
    request<T>(path, { query, signal }).then((r) => r.data),
  post: <T>(path: string, body: unknown, opts: Omit<RequestOptions, 'method' | 'body'> = {}) =>
    request<T>(path, { ...opts, method: 'POST', body }),
}

/** URL tuyệt đối của một endpoint. Fake API (MSW) dùng chung hàm này để khớp đúng URL. */
export function apiUrl(path: string, base: string = API_BASE): string {
  return new URL(`${base}${path}`, globalThis.location?.origin ?? 'http://localhost').href
}

function url(path: string, query?: Query, base?: string): string {
  const qs = new URLSearchParams()
  for (const [k, v] of Object.entries(query ?? {})) if (v !== undefined) qs.set(k, String(v))
  const s = qs.toString()
  return `${apiUrl(path, base)}${s ? `?${s}` : ''}`
}

/**
 * Module pos của kế toán chưa đọc header X-Branch (D-MP-8): đường /pos/* gửi thêm chi nhánh — GET ở query `branch`, lệnh ghi ở
 * `branchCode` của thân (nếu thân chưa có). API giả bỏ qua các trường này.
 */
export function withModuleBranch(path: string, opts: RequestOptions, branchCode: string | null, enabled = KETOAN_MODULE): RequestOptions {
  if (!enabled || !branchCode || !path.startsWith('/pos/')) return opts
  const method = opts.method ?? 'GET'
  if (method === 'GET') return opts.query?.branch !== undefined ? opts : { ...opts, query: { ...opts.query, branch: branchCode } }
  const b = opts.body
  if (!b || typeof b !== 'object' || Array.isArray(b)) return opts
  // Đổi hàng (POST /pos/exchanges): thân lồng phiếu hoàn + đơn mới — máy chủ đọc chi nhánh ở `return` / `order`, không ở cấp ngoài
  // (rà thao tác 25/11: thiếu thì bị từ chối POS_BRANCH_REQUIRED khi đơn vị có nhiều chi nhánh).
  if (path === '/pos/exchanges') {
    const x = b as { return?: unknown; order?: unknown }
    const fill = (v: unknown) => (v && typeof v === 'object' && !Array.isArray(v) && !('branchCode' in v) ? { ...v, branchCode } : v)
    return { ...opts, body: { ...b, return: fill(x.return), order: fill(x.order) } }
  }
  if (!('branchCode' in b)) return { ...opts, body: { ...b, branchCode } }
  return opts
}

/** Số cuối website báo hợp lệ: số nguyên 1…99 999 999 (module pos kế toán từ chối số khác). */
export const WEBSITE_LAST_MAX = 99_999_999
const validLast = (n: unknown): n is number => Number.isInteger(n) && (n as number) >= 1 && (n as number) <= WEBSITE_LAST_MAX

/**
 * NT-BH-027 (18/11/2026): số cuối bộ đếm 'bt' của shop ở website (BOOT.codeSeq) cho chi nhánh của phiên — chỉ khi mã shop website
 * trùng mã chi nhánh (khác mã thì hai dãy mã khác nhau, không cần nối). Số không hợp lệ / 0 (shop chưa có phiếu hoàn) thì bỏ.
 */
export function websiteLast(branchCode: string | null, seq: WebsiteCodeSeq | null | undefined = BOOT?.codeSeq): { lastSale?: number; lastReturn?: number } {
  if (!seq || !branchCode || String(seq.shop ?? '').toUpperCase() !== branchCode.toUpperCase()) return {}
  return { ...(validLast(seq.sale) ? { lastSale: seq.sale } : {}), ...(validLast(seq.return) ? { lastReturn: seq.return } : {}) }
}

/**
 * Gửi kèm số cuối website khi khởi động màn bán (GET /pos/bootstrap → query) và khi xin dải số (POST /pos/sequences/reserve → thân):
 * máy chủ chỉ NÂNG bộ đếm lên ≥ số đó (không hạ) nên gửi lại nhiều lần không sao. Đã có trong yêu cầu thì giữ nguyên.
 */
export function withWebsiteLast(path: string, opts: RequestOptions, branchCode: string | null, seq: WebsiteCodeSeq | null | undefined = BOOT?.codeSeq): RequestOptions {
  const last = websiteLast(branchCode, seq)
  if (!Object.keys(last).length) return opts
  const method = opts.method ?? 'GET'
  if (path === '/pos/bootstrap' && method === 'GET') return { ...opts, query: { ...last, ...opts.query } }
  const b = opts.body
  if (path === '/pos/sequences/reserve' && method === 'POST' && b && typeof b === 'object' && !Array.isArray(b)) {
    return { ...opts, body: { ...last, ...b } }
  }
  return opts
}

// [2026-11-21 Võ Hoàng] NT-BH-035 §3.4 — gửi mã máy khi giữ dải số (đóng góp)
/**
 * NT-BH-035 §3.4: xin dải số (POST /pos/sequences/reserve) gửi kèm `deviceId` = mã máy đã lưu ở máy (localStorage
 * `tgs_pos_device_id`) để kế toán ghi vào `mod_pos.code_reservations.device_id` (báo cáo số bỏ trống chỉ được máy nào).
 * Thân đã có `deviceId` thì giữ nguyên; mã máy rỗng thì không gửi (kế toán vẫn nhận, như máy cũ). Đường khác không đổi.
 */
export function withDeviceId(path: string, opts: RequestOptions, deviceId: string = getDeviceId()): RequestOptions {
  const b = opts.body
  if (path !== '/pos/sequences/reserve' || (opts.method ?? 'GET') !== 'POST' || !b || typeof b !== 'object' || Array.isArray(b)) return opts
  const id = deviceId.trim().slice(0, 64)
  if (!id) return opts
  return { ...opts, body: { deviceId: id, ...b } }
}

/**
 * Đường điểm thành viên nằm ở module `loyalty` của kế toán (NT-BH-020), không ở module pos: chính sách và điểm của khách đọc
 * ở /loyalty/*, tra voucher đổi điểm ở /loyalty/vouchers/* (bước 2). Không nối kế toán thì giữ nguyên.
 */
export function moduleRoute(path: string, enabled = KETOAN_MODULE): string {
  if (!enabled) return path
  if (path === '/pos/loyalty/program') return '/loyalty/program'
  if (path.startsWith('/pos/loyalty/vouchers/')) return path.slice('/pos'.length)
  // Voucher TGS / hãng (NT-BH-026) ở module `voucher` của kế toán.
  if (path === '/pos/vouchers/customer') return '/voucher/customer'
  const m = /^\/pos\/customers\/([^/]+)\/loyalty$/.exec(path)
  return m ? `/loyalty/customers/${m[1]}` : path
}

async function send(path: string, rawOpts: RequestOptions): Promise<Response> {
  const { accessToken, branchCode } = useSession.getState()
  const local = !rawOpts.base && localRoute(path, rawOpts.method ?? 'GET')
  const opts = withDeviceId(path, withWebsiteLast(path, withModuleBranch(path, rawOpts, branchCode), branchCode))
  const headers: Record<string, string> = { Accept: 'application/json', 'X-Device-Id': getDeviceId() }
  if (opts.body !== undefined) headers['Content-Type'] = 'application/json'
  // Nguồn `local`: cookie đăng nhập WP + nonce wp_rest, không gửi phiên kế toán sang website.
  if (local) {
    if (BOOT?.wpNonce) headers['X-WP-Nonce'] = BOOT.wpNonce
  } else if (!opts.anonymous && accessToken) headers.Authorization = `Bearer ${accessToken}`
  if (branchCode) headers['X-Branch'] = branchCode
  if (opts.idempotencyKey) headers['Idempotency-Key'] = opts.idempotencyKey
  try {
    const sentAt = Date.now()
    const res = await fetch(url(local ? path : moduleRoute(path), opts.query, local ? WP_POS_BASE : opts.base), {
      method: opts.method ?? 'GET',
      headers,
      body: opts.body === undefined ? undefined : JSON.stringify(opts.body),
      signal: opts.signal,
      ...(local ? { credentials: 'same-origin' as const } : {}),
    })
    // [2026-12-23 10:59 PM Võ Hoàng] NGHIEM-THU — chốt 23/12 mục 4: đo lệch giờ theo header Date của API (khi chưa có serverNow của
    // bootstrap; khác nguồn gốc mà máy chủ không mở header thì trình duyệt trả null → bỏ qua) (đóng góp)
    // Đường `local` (website) không phải máy chủ kế toán → không đo.
    if (!local) noteServerTime(res.headers?.get?.('Date'), sentAt, Date.now(), 'dateHeader')
    return res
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
  const requestId = validRequestId(res.headers.get('X-Request-Id'))
  if (res.ok && body?.ok === true && Object.hasOwn(body, 'data')) {
    return {
      data: body.data,
      meta: body.meta,
      replayed: res.headers.get('Idempotent-Replayed') === 'true',
      ...(requestId ? { requestId } : {}),
    }
  }
  if (body?.ok === false && typeof body.error?.code === 'string' && body.error.code.trim() &&
      (body.error.message === undefined || typeof body.error.message === 'string')) {
    throw new ApiError(res.status, toApiErrorBody(body.error), requestId)
  }
  throw new ApiError(res.status, {
    code: res.status >= 500 ? 'SERVER_ERROR' : 'BAD_RESPONSE',
    message: `HTTP ${res.status}`,
  }, requestId)
}

/**
 * Lỗi của module `pos` bên kế toán: mã chung (VALIDATION_ERROR, CONFLICT…) + `details: { reason: 'POS_…', items?, …dữ liệu }`
 * (danh sách mã hàng ở `items`, dữ liệu khác trải cạnh `reason`). Đổi về mã của hợp đồng máy bán (bỏ tiền tố POS_, ví dụ
 * POS_PRICE_CHANGED → PRICE_CHANGED); details = `items` nếu có, không thì các khoá còn lại — để màn bán xử lý như với API giả.
 * `context` / `remedy` của Core (BIZCITY-ERRORS §4b) không phải dữ liệu của lỗi nên bỏ ra. Lỗi khác giữ nguyên.
 */
/** Khoá không phải dữ liệu của lỗi: mã, danh sách (lấy riêng), ngữ cảnh / khắc phục của Core. */
const OWN_KEYS = new Set(['reason', 'items', 'context', 'remedy'])

export function toApiErrorBody(e: ApiErrorBody): ApiErrorBody {
  const d = e.details as { reason?: unknown; items?: unknown } | null | undefined
  // Voucher (NT-BH-026): lý do VOUCHER_* của module voucher giữ nguyên mã (máy bán nhận cả từ module pos).
  if (!d || typeof d !== 'object' || Array.isArray(d) || typeof d.reason !== 'string' || !(d.reason.startsWith('POS_') || d.reason.startsWith('VOUCHER_'))) return e
  const { reason, items } = d as Record<string, unknown>
  const rest = Object.fromEntries(Object.entries(d).filter(([k]) => !OWN_KEYS.has(k)))
  const code = (reason as string).startsWith('POS_') ? (reason as string).slice(4) : (reason as string)
  return { code, message: e.message, details: items ?? (Object.keys(rest).length ? rest : undefined) }
}

let refreshing: Promise<boolean> | null = null

/** Phản hồi 403 của REST WP vì nonce `wp_rest` hết hạn / sai (đọc bản sao, không đụng thân phản hồi gốc). */
export async function staleNonce(res: Response): Promise<boolean> {
  try {
    const body = (await res.clone().json()) as { code?: unknown }
    return body?.code === 'rest_cookie_invalid_nonce'
  } catch {
    return false // nuot-loi: không phải JSON của WP
  }
}

let nonceRefresh: Promise<boolean> | null = null

/**
 * G9a: xin nonce `wp_rest` mới của người đang đăng nhập website (`admin-ajax.php?action=rest-nonce` của lõi WP, cookie) và thay vào BOOT.
 * Hết phiên đăng nhập website (trả '0' / lỗi) → false. Nhiều yêu cầu cùng gặp thì chỉ xin một lần.
 */
export function refreshWpNonce(): Promise<boolean> {
  nonceRefresh ??= (async () => {
    if (!BOOT) return false
    try {
      const ajax = new URL(BOOT.ajaxUrl ?? '/wp-admin/admin-ajax.php', globalThis.location?.origin ?? 'http://localhost')
      ajax.searchParams.set('action', 'rest-nonce')
      const res = await fetch(ajax.href, { credentials: 'same-origin' })
      const text = res.ok ? (await res.text()).trim() : ''
      if (!/^[0-9a-f]{6,32}$/i.test(text)) return false
      BOOT.wpNonce = text
      return true
    } catch {
      return false // nuot-loi: website chưa trả lời
    }
  })().finally(() => {
    nonceRefresh = null
  })
  return nonceRefresh
}

// [2026-12-01 01:40 PM Võ Hoàng] NT-BH-077 (L6): máy nối kế toán không có refresh token — hết phiên thì xin vé SSO mới của website rồi đổi
// phiên Core (auth.ts đăng ký hàm này). Không được → false (máy báo "tải lại trang"), không xoá phiên (giữ cửa hàng).
let reauth: (() => Promise<boolean>) | null = null
export function setReauth(fn: (() => Promise<boolean>) | null) {
  reauth = fn
}

// Nhiều request cùng gặp 401 thì chỉ refresh một lần.
function refreshOnce(): Promise<boolean> {
  refreshing ??= (async () => {
    if (KETOAN_MODULE) {
      try {
        return reauth ? await reauth() : false
      } catch {
        return false // nuot-loi: website / kế toán chưa trả lời — người gọi báo hết phiên
      }
    }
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
