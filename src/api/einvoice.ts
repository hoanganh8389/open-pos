import { BOOT } from '@/app/boot'
import { ApiError } from './client'
import { WP_REST } from './qrGateway'

// Hoá đơn điện tử (C5; docs 10 Q3 = A sửa lại). Phát hành do plugin tgs-viettel-invoice ở WP, gọi ĐÚNG các AJAX mà
// POS cũ đang gọi (không sửa plugin):
//   tgs_viettel_pos_get_items_for_review  — dòng hàng, quà, cờ dưới 24 tháng, khách của phiếu bán
//   tgs_viettel_send_from_sale            — phát hành + gửi CQT (khoá theo phiếu, không phát hành trùng)
//   tgs_viettel_pos_retry_invoice          — gửi lại khi lần trước dở dang
// Các AJAX cần id phiếu bán trong local_ledger: tra qua `GET tgs-pos/v1/einvoice/sale/{orderId}` (tgs_pos), vì phiếu
// bán là bản sao của đơn PG. Dev / test: fake trong src/mocks/handlers/group-b/einvoice.ts.

export type EinvoiceSale = { orderId: string; saleLedgerId: number | null; zSaleLedgerId: number | null; mirrored: boolean; fallback?: boolean }

export type EinvoiceItem = {
  item_id: number
  name: string
  sku: string
  unit_name: string
  quantity: number
  price: number
  discount_amount: number
  tax_percent: number
  is_kct: number
  tax_amount: number
  is_gift: boolean
  is_under24_promo_danger: boolean
  /** Mặt hàng không gửi lên thuế (TGS_Item_Variant::sends_tax = false): WP tự loại khỏi hoá đơn, khoá không cho tích lại. */
  is_no_tax: boolean
}

export type EinvoiceCustomer = { name: string; phone: string; address: string; tax_code: string; company_name: string; email: string }

export type EinvoiceReview = {
  main_items: EinvoiceItem[]
  gift_items: EinvoiceItem[]
  all_items: EinvoiceItem[]
  has_under24_main: boolean
  under24_main_skus: string[]
  nothing_to_send: boolean
  sale_code: string
  sale_date: string
  customer: EinvoiceCustomer
}

/** Kết quả gửi. `step`: under24_warning (cần xác nhận) · already_processing · requires_retry · issue · send_cqt … */
export type EinvoiceIssueResult =
  | { ok: true; message: string; invoiceNo?: string; transactionUuid?: string; alreadySent?: boolean; nothingToSend?: boolean }
  | { ok: false; message: string; step?: string; needConfirm?: boolean; under24Skus?: string[]; requiresRetry?: boolean }

export type EinvoiceCustomerOverride = Partial<Record<'customer_name' | 'customer_company_name' | 'customer_tax_code' | 'customer_address' | 'customer_phone' | 'customer_email', string>>

export const AJAX_URL: string = BOOT?.ajaxUrl ?? '/wp-admin/admin-ajax.php'

function abs(u: string): string {
  return new URL(u, globalThis.location?.origin ?? 'http://localhost').href
}

export function einvoiceSaleUrl(orderId = ':orderId'): string {
  return abs(`${WP_REST.replace(/\/?$/, '/')}tgs-pos/v1/einvoice/sale/${orderId}`)
}

export const AJAX_ENDPOINT = abs(AJAX_URL)

type WpAjax<T> = { success: true; data: T } | { success: false; data?: { message?: string; step?: string; need_confirm?: boolean; under24_skus?: string[]; requires_retry?: boolean } }

async function ajax<T>(action: string, fields: Record<string, string | number | boolean>): Promise<WpAjax<T>> {
  const body = new URLSearchParams({ action, nonce: BOOT?.posNonce ?? '' })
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

function toResult(r: WpAjax<{ message?: string; invoice_no?: string; transaction_uuid?: string; already_sent?: boolean; nothing_to_send?: boolean }>): EinvoiceIssueResult {
  if (r.success) {
    const d = r.data ?? {}
    return {
      ok: true,
      message: d.message ?? 'Đã phát hành',
      ...(d.invoice_no ? { invoiceNo: String(d.invoice_no) } : {}),
      ...(d.transaction_uuid ? { transactionUuid: d.transaction_uuid } : {}),
      ...(d.already_sent ? { alreadySent: true } : {}),
      ...(d.nothing_to_send ? { nothingToSend: true } : {}),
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

export const einvoice = {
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
    const r = await ajax<EinvoiceReview>('tgs_viettel_pos_get_items_for_review', { sale_ledger_id: saleLedgerId })
    if (!r.success) throw new ApiError(422, { code: 'EINVOICE_REVIEW', message: r.data?.message ?? 'Không đọc được đơn để lập hoá đơn' })
    return r.data
  },

  async issue(o: { saleLedgerId: number; customer: EinvoiceCustomerOverride; excludedItemIds: number[]; forceUnder24: boolean }): Promise<EinvoiceIssueResult> {
    return toResult(
      await ajax('tgs_viettel_send_from_sale', {
        sale_ledger_id: o.saleLedgerId,
        customer_override: JSON.stringify(o.customer),
        excluded_item_ids: JSON.stringify(o.excludedItemIds),
        force_under24: o.forceUnder24,
      }),
    )
  },

  async retry(saleLedgerId: number, customer: EinvoiceCustomerOverride): Promise<EinvoiceIssueResult> {
    return toResult(await ajax('tgs_viettel_pos_retry_invoice', { sale_ledger_id: saleLedgerId, customer_override: JSON.stringify(customer) }))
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

/** MST hợp lệ: 10 số, hoặc 10 số + "-" + 3 số (chi nhánh), hoặc 13 số liền. Trống = không có MST. */
export function validTaxCode(v: string): boolean {
  const t = v.trim()
  return t === '' || /^\d{10}(-?\d{3})?$/.test(t)
}
