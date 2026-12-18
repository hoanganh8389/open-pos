// [2026-11-21 Võ Hoàng] NT-BH-035 §3.6 — thêm khách trên máy bán không cần đơn, qua website + khoá API cầu nối (đóng góp)
import { normalizePhone } from '@tgs/pos-core'
import { BOOT } from '@/infrastructure/posBoot'
import { api, ApiError } from './client'
import { validTaxCode } from './einvoice'
import type { Customer } from './types'

// Nút "Thêm khách" cạnh ô tìm khách (phiếu NT-BH-035 §3.6, Q4): máy bán gửi WP (tgs_pos `TGS_POS_Customer_Gateway`,
// POST /wp-json/tgs-pos/v1/customers, cookie đăng nhập + nonce `wp_rest`). WP kiểm trùng SĐT (kế toán, rồi khách của website),
// tạo đối tượng khách bên kế toán qua cầu nối (core.partner.upsert, mã = SĐT) và ghi bản sao khách ở website như khách kèm đơn.
// Máy bán không giữ khoá API. Dev / test: fake trong src/mocks.

export type NewCustomerInput = { name: string; phone: string; address: string; taxCode: string }
export type NewCustomerField = keyof NewCustomerInput

/** Kết quả của WP: `existed` = SĐT đã có khách (kế toán hoặc website) → máy bán báo "Khách đã có" và chọn khách đó. */
export type AddCustomerResult = {
  customer: Customer
  existed: boolean
  /** ketoan: đã có bên kế toán; shop: khách cũ của website vừa đưa sang kế toán; new: khách mới tạo. */
  source: 'ketoan' | 'shop' | 'new'
  localSaved: boolean
  message: string
}

export type NewCustomerCheck = { ok: true; value: NewCustomerInput } | { ok: false; field: NewCustomerField; message: string }

/**
 * Kiểm form trước khi gửi (WP kiểm lại cùng luật): tên bắt buộc (≤ 200 ký tự); SĐT dạng Việt Nam — 10 số bắt đầu 0, +84 / 84
 * tự đổi về 0; địa chỉ ≤ 500 ký tự; MST nếu có: 10, 12 (CCCD), 13 số hoặc 10-3 (chi nhánh).
 */
export function validateNewCustomer(raw: Partial<Record<NewCustomerField, string>>): NewCustomerCheck {
  const name = (raw.name ?? '').trim()
  const phone = normalizePhone(raw.phone ?? '')
  const address = (raw.address ?? '').trim()
  const taxCode = (raw.taxCode ?? '').trim()
  if (!name) return { ok: false, field: 'name', message: 'Nhập tên khách' }
  if (name.length > 200) return { ok: false, field: 'name', message: 'Tên khách dài quá 200 ký tự' }
  if (!/^0\d{9}$/.test(phone)) return { ok: false, field: 'phone', message: 'SĐT phải có 10 số, bắt đầu bằng 0 (dạng Việt Nam)' }
  if (address.length > 500) return { ok: false, field: 'address', message: 'Địa chỉ dài quá 500 ký tự' }
  if (!validTaxCode(taxCode)) return { ok: false, field: 'taxCode', message: 'Mã số thuế phải có 10 số, 12 số nếu là căn cước công dân, hoặc 13 số nếu là chi nhánh' }
  return { ok: true, value: { name, phone, address, taxCode } }
}

/** Chữ đang gõ ở ô tìm khách → giá trị đầu của form: trông như SĐT thì điền ô SĐT, không thì điền ô tên. */
export function initialNewCustomer(initial = ''): Record<NewCustomerField, string> {
  const t = initial.trim()
  const isPhone = /^[\d\s+().-]{6,}$/.test(t)
  return { name: isPhone ? '' : t, phone: isPhone ? t : '', address: '', taxCode: '' }
}

/** Khách trả về → khách của giỏ (như chọn khách từ ô tìm: id = mã đối tượng kế toán). */
export function toCartCustomer(c: Customer) {
  return {
    id: c.id, name: c.name, phone: c.phone,
    ...(c.taxCode ? { taxCode: c.taxCode } : {}), ...(c.email ? { email: c.email } : {}), ...(c.address ? { address: c.address } : {}),
    birthday: c.birthday ?? null, memberLevel: c.memberLevel ?? null,
  }
}

const WP_REST: string = BOOT?.wpRest ?? '/wp-json/'

export function customerGatewayUrl(): string {
  return new URL(`${WP_REST.replace(/\/?$/, '/')}tgs-pos/v1/customers`, globalThis.location?.origin ?? 'http://localhost').href
}

export async function addCustomer(input: NewCustomerInput): Promise<AddCustomerResult> {
  let res: Response
  try {
    res = await fetch(customerGatewayUrl(), {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', ...(BOOT?.wpNonce ? { 'X-WP-Nonce': BOOT.wpNonce } : {}) },
      body: JSON.stringify(input),
    })
  } catch {
    throw new ApiError(0, { code: 'NETWORK_ERROR', message: 'Không kết nối được website' })
  }
  const json = (await res.json().catch(() => null)) as { code?: string; message?: string; data?: { details?: unknown } } | AddCustomerResult | null
  if (!res.ok) {
    const e = (json ?? {}) as { code?: string; message?: string; data?: { details?: unknown } }
    throw new ApiError(res.status, { code: e.code ?? 'GATEWAY_ERROR', message: e.message ?? `Không thêm được khách (HTTP ${res.status})`, details: e.data?.details })
  }
  return json as AddCustomerResult
}

// [2026-12-08 09:40 PM Võ Hoàng] NGHIEM-THU — NT-BH-106: sửa thông tin khách ở máy bán (BH17 bật "Sửa thông tin khách tại máy bán") (đóng góp)
// PUT /wp-json/tgs-pos/v1/customers/<mã khách> — website kiểm công tắc bên kế toán rồi gọi core.partner.upsert bằng khoá cầu nối (như thêm
// khách). Không đổi SĐT (mã khách = SĐT, điểm tra theo SĐT). Ô để trống = giữ giá trị cũ (core.partner.upsert không xoá trường).

export type EditCustomerInput = { name: string; address: string; taxCode: string; email: string }
export type EditCustomerField = keyof EditCustomerInput
export type EditCustomerCheck = { ok: true; value: EditCustomerInput } | { ok: false; field: EditCustomerField; message: string }

/** Kiểm form sửa khách (website kiểm lại cùng luật): tên bắt buộc ≤ 200; địa chỉ ≤ 500; MST như thêm khách; email đúng dạng nếu có. */
export function validateEditCustomer(raw: Partial<Record<EditCustomerField, string>>): EditCustomerCheck {
  const name = (raw.name ?? '').trim()
  const address = (raw.address ?? '').trim()
  const taxCode = (raw.taxCode ?? '').trim()
  const email = (raw.email ?? '').trim()
  if (!name) return { ok: false, field: 'name', message: 'Nhập tên khách' }
  if (name.length > 200) return { ok: false, field: 'name', message: 'Tên khách dài quá 200 ký tự' }
  if (address.length > 500) return { ok: false, field: 'address', message: 'Địa chỉ dài quá 500 ký tự' }
  if (!validTaxCode(taxCode)) return { ok: false, field: 'taxCode', message: 'Mã số thuế phải có 10 số, 12 số nếu là căn cước công dân, hoặc 13 số nếu là chi nhánh' }
  if (email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) return { ok: false, field: 'email', message: 'Email chưa đúng dạng' }
  return { ok: true, value: { name, address, taxCode, email } }
}

export type EditCustomerResult = { customer: Customer; message: string }

export async function editCustomer(code: string, input: EditCustomerInput): Promise<EditCustomerResult> {
  let res: Response
  try {
    res = await fetch(`${customerGatewayUrl()}/${encodeURIComponent(code)}`, {
      method: 'PUT',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', ...(BOOT?.wpNonce ? { 'X-WP-Nonce': BOOT.wpNonce } : {}) },
      body: JSON.stringify(input),
    })
  } catch {
    throw new ApiError(0, { code: 'NETWORK_ERROR', message: 'Không kết nối được website' })
  }
  const json = (await res.json().catch(() => null)) as { code?: string; message?: string; data?: { details?: unknown } } | EditCustomerResult | null
  if (!res.ok) {
    const e = (json ?? {}) as { code?: string; message?: string; data?: { details?: unknown } }
    throw new ApiError(res.status, { code: e.code ?? 'GATEWAY_ERROR', message: e.message ?? `Không sửa được khách (HTTP ${res.status})`, details: e.data?.details })
  }
  return json as EditCustomerResult
}

// [2026-12-09 Võ Hoàng] Hộp "Thêm khách" tra khách đúng SĐT lúc gõ đủ số (chốt 09/12 mục 2) (đóng góp)
/** Tra khách đúng SĐT `phone` (đã chuẩn hoá 0xxxxxxxxx) qua ô tìm khách của máy bán; không có → null. */
export async function findCustomerByPhone(phone: string): Promise<Customer | null> {
  const list = await api.get<Customer[]>('/pos/customers', { q: phone })
  return list.find((c) => normalizePhone(c.phone) === phone) ?? null
}
