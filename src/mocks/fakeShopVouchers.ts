import { normalizePhone } from '@tgs/pos-core'
import type { ShopVoucher, IssuedVoucher, VoucherUse } from '@/features/voucher/shopVoucher'
import { isActive } from './scenarios'

// Voucher TGS / hãng giả (kế toán NT-BH-026, module voucher) cho chạy máy không nối kế toán: mỗi mã gắn một SĐT khách, dùng một lần.
// Kịch bản `voucher_next_purchase`: mọi đơn có khách được phát voucher lần mua sau (in trên bill).

type Fake = Omit<ShopVoucher, 'usable' | 'applicableSkus' | 'reason' | 'message'> & { phone: string; skus?: string[] }

const PHONE = '0901234567'
const FAKES: Fake[] = [
  { code: 'TGS20K-DEMO', campaignName: 'TGS 20K', kind: 'cash', issuer: 'tgs', paymentMethodCode: null, faceValue: 20_000, minOrder: 50_000, expiresOn: '2099-12-31', phone: PHONE },
  { code: 'ABB50K-DEMO', campaignName: 'Abbott 50K', kind: 'cash', issuer: 'brand', paymentMethodCode: 'voucher', faceValue: 50_000, minOrder: 0, expiresOn: '2099-12-31', phone: PHONE },
]
const used = new Map<string, string>()

/** Kiểm như module voucher: của khách, đã dùng, đơn tối thiểu, giỏ có sản phẩm áp dụng. */
function check(f: Fake, phone: string, skus: readonly string[], total: number): ShopVoucher {
  const base = { code: f.code, campaignName: f.campaignName, kind: f.kind, issuer: f.issuer, paymentMethodCode: f.paymentMethodCode, faceValue: f.faceValue, minOrder: f.minOrder, expiresOn: f.expiresOn }
  const bad = (reason: string, message: string): ShopVoucher => ({ ...base, usable: false, reason, message })
  if (f.phone !== phone) return bad('VOUCHER_NOT_OWNER', `Voucher ${f.code} không thuộc khách này`)
  if (used.has(f.code)) return bad('VOUCHER_USED', `Voucher ${f.code} đã dùng ở đơn ${used.get(f.code)}`)
  if (f.minOrder > 0 && total < f.minOrder) return bad('VOUCHER_MIN_ORDER', `Voucher ${f.code} cần đơn tối thiểu ${f.minOrder.toLocaleString('vi-VN')}đ`)
  const hit = f.skus ? skus.filter((s) => f.skus!.includes(s)) : null
  if (hit && !hit.length) return bad('VOUCHER_NOT_APPLICABLE', `Voucher ${f.code} chỉ dùng khi giỏ có sản phẩm áp dụng`)
  return { ...base, usable: true, applicableSkus: hit }
}

/** GET /pos/vouchers/customer (máy thật: /api/v1/m/voucher/customer). */
export function customerVouchers(q: { phone: string; code?: string; skus: string[]; total: number }): ShopVoucher[] {
  const phone = normalizePhone(q.phone)
  const list = q.code ? FAKES.filter((f) => f.code === q.code!.trim().toUpperCase()) : FAKES.filter((f) => f.phone === phone && !used.has(f.code))
  return list.map((f) => check(f, phone, q.skus, q.total))
}

/** Kiểm + dùng mã khi nhận đơn: trả lỗi (câu) hoặc các voucher dùng được (theo thứ tự gửi). */
export function takeVouchers(codes: readonly string[], phone: string, skus: readonly string[], total: number): string | ShopVoucher[] {
  const out: ShopVoucher[] = []
  for (const c of codes) {
    const f = FAKES.find((x) => x.code === c.trim().toUpperCase())
    if (!f) return `Không có voucher ${c}`
    const v = check(f, normalizePhone(phone), skus, total)
    if (!v.usable) return v.message ?? `Voucher ${c} không dùng được`
    out.push(v)
  }
  return out
}

export function markUsed(uses: readonly VoucherUse[], orderCode: string): void {
  for (const u of uses) used.set(u.code, orderCode)
}

/** Voucher lần mua sau giả (kịch bản voucher_next_purchase). */
export function issuedFor(orderId: string, phone: string): IssuedVoucher[] {
  if (!isActive('voucher_next_purchase') || !phone) return []
  return [{ code: `L${orderId.replace(/\W/g, '').slice(-9).toUpperCase()}`, campaignName: 'Lần mua sau 30K', faceValue: 30_000, expiresOn: '2099-12-31' }]
}

export function resetShopVouchers(): void {
  used.clear()
}
