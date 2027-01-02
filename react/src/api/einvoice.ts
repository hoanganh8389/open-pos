import type { components } from './schema'
import { taxDigits, taxFormatError, validEmail } from '@tgs/pos-core'
import { BOOT } from '@/infrastructure/posBoot'
import { ApiError } from './client'
import { WP_REST } from './qrGateway'
import { wpRest } from './wpRest'

// Hoá đơn điện tử (C5; docs 10 Q3 = A sửa lại). Phát hành do plugin tgs-viettel-invoice ở WP. [2026-11-25 Võ Hoàng] Máy bán gọi
// REST của tgs_pos (`tgs-pos/v1/einvoice/{saleLedgerId}/…`, class-tgs-pos-einvoice-rest.php) thay cho admin-ajax; mỗi endpoint
// chạy ĐÚNG handler AJAX mà POS cũ gọi (không sửa plugin), trả nguyên `data` của handler:
//   GET  …/review        ← tgs_viettel_pos_get_items_for_review — dòng hàng, quà, cờ dưới 24 tháng, khách của phiếu bán
//   POST …/issue         ← tgs_viettel_send_from_sale           — phát hành + gửi CQT (khoá theo phiếu, không phát hành trùng)
//   POST …/retry         ← tgs_viettel_pos_retry_invoice         — gửi lại khi lần trước dở dang
//   POST …/email         ← tgs_viettel_pos_send_invoice_email    — gửi PDF hoá đơn vào email khách (NT-BH-034)
// Lỗi của handler → lỗi REST, `data.details` = nguyên `data` (step, need_confirm, under24_skus, requires_retry…).
// AJAX của chính tgs_pos (nonce tmd_pos_nonce) vẫn qua admin-ajax: tgs_pos_lookup_tax_code / tgs_pos_cache_tax_code (tra MST + bộ
// nhớ đệm), tgs_pos_sale_bill_zalo_notify (báo bill vào nhóm Zalo kế toán).
// Các lời gọi cần id phiếu bán trong local_ledger: tra qua `GET tgs-pos/v1/einvoice/sale/{orderId}` (tgs_pos), vì phiếu
// bán là bản sao của đơn PG. Dev / test: fake trong src/mocks/handlers/group-b/einvoice.ts.

/** Hoá đơn mới nhất của phiếu bán (tgs_pos einvoice/sale): state của tgs-viettel-invoice (done = đã lên thuế), issued = đã có số. */
export type SaleInvoice = { id: number; state: string; invoiceNo: string; issued: boolean }
export type EinvoiceSale = { orderId: string; saleLedgerId: number | null; zSaleLedgerId: number | null; mirrored: boolean; fallback?: boolean; invoice?: SaleInvoice | null }
/** Phiếu điều chỉnh hoá đơn của phiếu hoàn: status pending (chờ xác nhận gửi) · blocked (chờ HĐ gốc) · error · done · skipped (không cần). */
export type ReturnAdjustmentState = { queueId: number; status: string; invoiceNo: string; message: string }
export type EinvoiceReturn = {
  returnId: string
  returnLedgerId: number | null
  saleLedgerId: number | null
  mirrored: boolean
  saleInvoice: SaleInvoice | null
  adjustment: ReturnAdjustmentState | null
}

type WpInvoiceSchema = components['schemas']
export type EinvoiceItem = WpInvoiceSchema['WpEinvoiceReviewItem']
export type EinvoiceCustomer = WpInvoiceSchema['WpEinvoiceReviewCustomer']
export type EinvoiceReview = WpInvoiceSchema['WpEinvoiceReview']

/** Kết quả gửi. `step`: under24_warning (cần xác nhận) · already_processing · requires_retry · issue · send_cqt … */
export type EinvoiceIssueResult =
  | { ok: true; message: string; invoiceNo?: string; transactionUuid?: string; alreadySent?: boolean; nothingToSend?: boolean; queued?: boolean }
  | { ok: false; message: string; step?: string; needConfirm?: boolean; under24Skus?: string[]; requiresRetry?: boolean }

export type EinvoiceCustomerOverride = WpInvoiceSchema['WpEinvoiceCustomerOverride']

export const AJAX_URL: string = BOOT?.ajaxUrl ?? '/wp-admin/admin-ajax.php'

function abs(u: string): string {
  return new URL(u, globalThis.location?.origin ?? 'http://localhost').href
}

export function einvoiceSaleUrl(orderId = ':orderId'): string {
  return abs(`${WP_REST.replace(/\/?$/, '/')}tgs-pos/v1/einvoice/sale/${orderId}`)
}

export const AJAX_ENDPOINT = abs(AJAX_URL)

type WpAjax<T> = { success: true; data: T } | { success: false; data?: FailData }

/** Shop có plugin hoá đơn Viettel (trang vỏ WP báo `einvoice`) — máy bán tự mở màn "Khách xuất hoá đơn" sau khi thanh toán. */
export function hasEinvoice(): boolean {
  return typeof window !== 'undefined' && window.__POS_BOOT__?.einvoice === true
}

/** [2027-01-02 Võ Hoàng] G9c: shop nguồn `local` bật hàng chờ hoá đơn (trang vỏ WP báo `einvoiceQueue`) (đóng góp) */
export function einvoiceQueueOn(): boolean {
  return typeof window !== 'undefined' && window.__POS_BOOT__?.einvoiceQueue === true
}

export type EinvoiceQueueInput = WpInvoiceSchema['WpEinvoiceQueueInput']

/** Nonce `tmd_pos_nonce` (AJAX tra MST, Zalo của tgs_pos); thiếu thì dùng nonce POS. */
const tmdNonce = (): string => BOOT?.tmdNonce ?? BOOT?.posNonce ?? ''

async function ajax<T>(action: string, fields: Record<string, string | number | boolean>, nonce: string = BOOT?.posNonce ?? ''): Promise<WpAjax<T>> {
  const body = new URLSearchParams({ action, nonce })
  if (BOOT?.blogId) body.set('blog_id', String(BOOT.blogId))
  for (const [k, v] of Object.entries(fields)) body.set(k, typeof v === 'boolean' ? (v ? '1' : '') : String(v))
  let res: Response
  try {
    res = await fetch(AJAX_ENDPOINT, { method: 'POST', credentials: 'same-origin', body })
  } catch {
    throw new ApiError(0, { code: 'NETWORK_ERROR', message: 'Không kết nối được WP để phát hành hoá đơn' })
  }
  const json = (await res.json().catch(() => null)) as WpAjax<T> | null
  if (!json) throw new ApiError(res.status, { code: 'GATEWAY_ERROR', message: `WP trả lời không đọc được (HTTP ${res.status})` })
  return json
}

type IssueData = WpInvoiceSchema['WpEinvoiceIssueResult']
type FailData = { message?: string; step?: string; need_confirm?: boolean; under24_skus?: string[]; requires_retry?: boolean }

function toResult(r: WpAjax<IssueData>): EinvoiceIssueResult {
  if (r.success) {
    const d = r.data ?? {}
    return {
      ok: true,
      message: d.message ?? 'Đã phát hành',
      ...(d.invoice_no ? { invoiceNo: String(d.invoice_no) } : {}),
      ...(d.transaction_uuid ? { transactionUuid: d.transaction_uuid } : {}),
      ...(d.already_sent ? { alreadySent: true } : {}),
      ...(d.nothing_to_send ? { nothingToSend: true } : {}),
      // [2027-01-02 Võ Hoàng] G9c — website không tới được nhà cung cấp: hoá đơn ở hàng chờ của website, tự phát hành khi có mạng (đóng góp)
      ...(d.queued ? { queued: true } : {}),
    }
  }
  const d = r.data ?? {}
  return {
    ok: false,
    message: d.message ?? 'Phát hành lỗi',
    ...(d.step ? { step: d.step } : {}),
    ...(d.need_confirm ? { needConfirm: true, under24Skus: d.under24_skus ?? [] } : {}),
    ...(d.requires_retry || d.step === 'requires_retry' ? { requiresRetry: true } : {}),
  }
}

/**
 * Gọi REST rồi đổi về khuôn `{ success, data }` của AJAX cũ: lỗi có câu trả lời của website (handler từ chối, thiếu quyền,
 * chưa bật plugin) → `success: false` + `data` của handler; mất mạng / website trả lời không đọc được → ném ApiError như trước.
 */
async function viaRest<T>(path: string, body?: unknown): Promise<WpAjax<T>> {
  try {
    const data = await wpRest<T>(path, body === undefined ? {} : { method: 'POST', body })
    return { success: true, data }
  } catch (e) {
    if (!(e instanceof ApiError) || e.status === 0 || e.code === 'GATEWAY_ERROR') throw e
    const details = (e.details && typeof e.details === 'object' ? e.details : {}) as FailData
    return { success: false, data: { ...details, message: details.message ?? e.message } }
  }
}

export function einvoiceReturnUrl(returnId = ':returnId'): string {
  return abs(`${WP_REST.replace(/\/?$/, '/')}tgs-pos/v1/einvoice/return-status/${returnId}`)
}

async function getJson<T>(url: string): Promise<T> {
  let res: Response
  try {
    res = await fetch(url, { credentials: 'same-origin', headers: BOOT?.wpNonce ? { 'X-WP-Nonce': BOOT.wpNonce } : {} })
  } catch {
    throw new ApiError(0, { code: 'NETWORK_ERROR', message: 'Không kết nối được WP' })
  }
  if (!res.ok) throw new ApiError(res.status, { code: 'GATEWAY_ERROR', message: `WP từ chối (HTTP ${res.status})` })
  return (await res.json()) as T
}

export const einvoice = {
  /** Phiếu hoàn PG → bản sao WP + phiếu điều chỉnh hoá đơn (hộp xem lại phiếu hoàn đổi nút theo trạng thái). */
  returnStatus(returnId: string): Promise<EinvoiceReturn> {
    return getJson<EinvoiceReturn>(einvoiceReturnUrl(encodeURIComponent(returnId)))
  },

  async sale(orderId: string): Promise<EinvoiceSale> {
    let res: Response
    try {
      res = await fetch(einvoiceSaleUrl(encodeURIComponent(orderId)), {
        credentials: 'same-origin',
        headers: BOOT?.wpNonce ? { 'X-WP-Nonce': BOOT.wpNonce } : {},
      })
    } catch {
      throw new ApiError(0, { code: 'NETWORK_ERROR', message: 'Không kết nối được WP' })
    }
    if (!res.ok) throw new ApiError(res.status, { code: 'GATEWAY_ERROR', message: `WP từ chối (HTTP ${res.status})` })
    return (await res.json()) as EinvoiceSale
  },

  async review(saleLedgerId: number): Promise<EinvoiceReview> {
    const r = await viaRest<EinvoiceReview>(`/einvoice/${saleLedgerId}/review`)
    if (!r.success) throw new ApiError(422, { code: 'EINVOICE_REVIEW', message: r.data?.message ?? 'Không đọc được đơn để lập hoá đơn' })
    return r.data
  },

  async issue(o: { saleLedgerId: number; customer: EinvoiceCustomerOverride; excludedItemIds: number[]; forceUnder24: boolean }): Promise<EinvoiceIssueResult> {
    return toResult(
      await viaRest<IssueData>(`/einvoice/${o.saleLedgerId}/issue`, {
        customer: o.customer,
        excludedItemIds: o.excludedItemIds,
        forceUnder24: o.forceUnder24,
      }),
    )
  },

  // [2026-12-05 08:40 AM Võ Hoàng] Gửi lại mang ĐÚNG danh sách dòng thu ngân đã bỏ chọn như lần phát hành đầu — trước đây thiếu nên
  // lần tự gửi lại đưa cả quà đã bỏ lên hoá đơn / bị chặn cả đơn (kiểm 04/12, lỗi 1) (đóng góp)
  async retry(saleLedgerId: number, customer: EinvoiceCustomerOverride, excludedItemIds: number[]): Promise<EinvoiceIssueResult> {
    return toResult(await viaRest<IssueData>(`/einvoice/${saleLedgerId}/retry`, { customer, excludedItemIds }))
  },

  /**
   * [2027-01-02 Võ Hoàng] G9c — gửi hoá đơn ở hàng chờ trên máy về hàng chờ của website (POST /einvoice/queue). Lỗi ném ApiError (mất mạng:
   * status 0; 409 EINVOICE_NOT_MIRRORED = đơn chưa về website; 409 EINVOICE_QUEUE_OFF = shop đã tắt hàng chờ) (đóng góp)
   */
  queue(body: EinvoiceQueueInput): Promise<IssueData> {
    return wpRest<IssueData>('/einvoice/queue', { method: 'POST', body })
  },
}

/** Người mua trên đơn PG → trường customer_override của plugin. */
export function customerOverrideOf(b: { name?: string; companyName?: string; taxCode?: string; address?: string; phone?: string; email?: string }): EinvoiceCustomerOverride {
  const out: EinvoiceCustomerOverride = {}
  if (b.name?.trim()) out.customer_name = b.name.trim()
  if (b.companyName?.trim()) out.customer_company_name = b.companyName.trim()
  if (b.taxCode?.trim()) out.customer_tax_code = b.taxCode.trim()
  if (b.address?.trim()) out.customer_address = b.address.trim()
  if (b.phone?.trim()) out.customer_phone = b.phone.trim()
  if (b.email?.trim()) out.customer_email = b.email.trim()
  return out
}

/** Mã số thuế hợp lệ (NT-BH-034): 10 số, 12 số (căn cước công dân), 13 số (chi nhánh, có thể viết 10-3). Trống = không có MST. */
export function validTaxCode(v: string): boolean {
  const t = v.trim()
  return t === '' || /^(\d{10}|\d{12}|\d{13}|\d{10}-\d{3})$/.test(t)
}

// ── NT-BH-034: tra MST, email PDF, báo Zalo — y POS cũ ──────────────────────────────────────────────────────────────────

/** Kết quả tra mã số thuế (pos-tax-lookup.js cũ). `info` có thì tự điền + khoá Tên công ty / Địa chỉ (ô nào có chữ). */
export type TaxLookup = {
  queried: string
  found: boolean
  info?: { company_name: string; address: string; status: string; is_active: boolean }
  /** Doanh nghiệp ngừng hoạt động / mã cá nhân không tra. */
  warning?: string
  error?: string
  fromCache?: boolean
}

type LookupData = {
  found?: boolean; personal?: boolean; message?: string; code?: string; lookup?: string; tax_code?: string
  company_name?: string; address?: string; status?: string; is_active?: boolean; from_cache?: boolean
}

function applyLookup(digits: string, d: LookupData): TaxLookup {
  const info = { company_name: String(d.company_name ?? ''), address: String(d.address ?? ''), status: String(d.status ?? ''), is_active: d.is_active !== false }
  return {
    queried: digits,
    found: true,
    info,
    fromCache: !!d.from_cache,
    ...(info.is_active ? {} : { warning: `Đơn vị này đang ở trạng thái: ${info.status || 'không hoạt động'}` }),
  }
}

/** Đường lui: trình duyệt gọi thẳng api.vietqr.io (mở CORS), lấy được thì gửi về WP cache cho lần sau. */
async function lookupFromBrowser(digits: string, lookup: string): Promise<TaxLookup> {
  try {
    const res = await fetch(`https://api.vietqr.io/v2/business/${encodeURIComponent(lookup)}`, { headers: { Accept: 'application/json' } })
    const json = (await res.json()) as { code?: string; data?: { name?: string; address?: string; status?: string } }
    if (json?.code !== '00' || !json.data) return { queried: digits, found: false, error: json?.code === '51' ? 'Mã số thuế không tồn tại.' : 'Mã số thuế không hợp lệ.' }
    const status = String(json.data.status ?? '')
    void ajax('tgs_pos_cache_tax_code', { tax_code: digits, payload: JSON.stringify(json) }, tmdNonce()).catch(() => undefined)
    return applyLookup(digits, { company_name: json.data.name, address: json.data.address, status, is_active: status === '' || status.toLowerCase().includes('đang hoạt động') })
  } catch {
    return { queried: digits, found: false, error: 'Không kết nối được dịch vụ tra cứu mã số thuế.' }
  }
}

/**
 * Tra mã số thuế qua WP (tgs_pos_lookup_tax_code, có bộ nhớ đệm). Mã 12 số (căn cước) không tra — chỉ nhắc nhập tay; WP không ra
 * mạng được thì trình duyệt tự tra (không bao giờ cắt 10 số đầu của CCCD đem tra).
 */
export async function lookupTaxCode(raw: string): Promise<TaxLookup> {
  const digits = taxDigits(raw)
  if (!digits) return { queried: '', found: false }
  const fmt = taxFormatError(digits)
  if (fmt) return { queried: digits, found: false, error: fmt }
  if (digits.length === 12) return { queried: digits, found: false, warning: 'Mã căn cước cá nhân — không tra được tên đơn vị. Nhập tên khách bằng tay.' }
  try {
    const r = await ajax<LookupData>('tgs_pos_lookup_tax_code', { tax_code: digits }, tmdNonce())
    if (r.success && r.data?.personal) return { queried: digits, found: false, warning: r.data.message || 'Mã căn cước cá nhân — không tra được tên đơn vị.' }
    if (r.success) return applyLookup(digits, r.data)
    const d = (r.data ?? {}) as LookupData
    if (d.code === 'upstream_unavailable') return lookupFromBrowser(digits, d.lookup || digits.slice(0, 10))
    return { queried: digits, found: false, error: d.message || 'Không tra được mã số thuế.' }
  } catch {
    return lookupFromBrowser(digits, digits.slice(0, 10))
  }
}

/** Gửi PDF hoá đơn vào email khách (đúng endpoint nút "Gửi email" của màn Danh sách gửi thuế). Email trống / sai → bỏ qua (null). */
export async function sendInvoiceEmail(saleLedgerId: number, email: string): Promise<{ ok: boolean; message: string } | null> {
  const to = email.trim()
  if (!to || !validEmail(to)) return null
  try {
    const r = await viaRest<WpInvoiceSchema['WpEinvoiceEmailResult']>(`/einvoice/${saleLedgerId}/email`, { email: to })
    return r.success ? { ok: true, message: `Đã gửi hoá đơn tới ${to}` } : { ok: false, message: r.data?.message || 'lỗi không rõ' }
  } catch {
    return { ok: false, message: `không gửi được tới ${to}` }
  }
}

// [2026-12-05 08:40 AM Võ Hoàng] Bỏ 'deferred' (hoãn gửi thuế) — không còn đường hoãn phát hành (chốt 01/12) (đóng góp)
export type ZaloTaxState = 'sent' | 'no_tax' | 'no_review'

/** Báo bill của đơn vào nhóm Zalo kế toán (tgs_audit_log). Chạy nền, nuốt lỗi — không bao giờ chặn in bill. */
export function notifySaleBillZalo(saleLedgerId: number | null | undefined, taxState: ZaloTaxState, clientError = ''): Promise<void> {
  if (!saleLedgerId) return Promise.resolve()
  const fields = { sale_ledger_id: saleLedgerId, tax_state: taxState, ...(clientError ? { client_error: clientError.slice(0, 300) } : {}) }
  return ajax('tgs_pos_sale_bill_zalo_notify', fields, tmdNonce()).then(() => undefined, () => undefined)
}
