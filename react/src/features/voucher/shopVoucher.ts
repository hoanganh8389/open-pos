import { cartTotals, formatVnd, type Vnd } from '@tgs/pos-core'
import type { PricedLine, PricedTab } from '@/features/promotions/pricing'

// Voucher TGS / hãng (kế toán NT-BH-026, module `voucher`): mã gắn SĐT khách, dùng một lần (phần dư mất). Máy nhập mã / chọn trong
// danh sách voucher còn hạn của khách; trừ SAU khuyến mại (và voucher đổi điểm):
// - voucher TGS = chiết khấu chia vào dòng (dòng CK trên bill; giảm doanh thu + thuế bên kế toán);
// - voucher hãng = một dòng thanh toán theo hình thức kế toán khai (doanh thu đủ); khách trả phần còn lại.
// Máy chủ (module pos) kiểm lại mã (của khách, đã dùng, hạn, đơn tối thiểu, giỏ có sản phẩm / nhãn) và tính lại đúng cách này.
// [2026-11-27 Võ Hoàng] NT-BH-050: voucher giảm % có trần (tính trên tiền áp dụng TRƯỚC voucher, làm tròn đồng nửa lên — roundMoney, cùng cách module voucher
// tính ở máy chủ), mã lô không gắn SĐT (nhập mã), giới hạn mỗi khách / cửa hàng do máy chủ báo `usable: false`.

/** Một voucher của khách (GET /api/v1/m/voucher/customer — máy gọi /pos/vouchers/customer, client.ts đổi đường). */
export type ShopVoucher = {
  code: string
  campaignName: string
  kind: 'cash' | 'next_purchase'
  issuer: 'tgs' | 'brand'
  paymentMethodCode: string | null
  faceValue: Vnd
  /** NT-BH-050: 'percent' = giảm `discountPercent`% tiền áp dụng, tối đa `maxDiscount` (null = không trần). Thiếu = mệnh giá tiền. */
  discountType?: 'amount' | 'percent'
  discountPercent?: number | null
  maxDiscount?: Vnd | null
  /** "50.000đ" / "Giảm 10%, tối đa 50.000đ" — máy chủ dựng. */
  valueLabel?: string
  minOrder: Vnd
  expiresOn: string | null
  usable: boolean
  /** Mã hàng trong giỏ được trừ (voucher lần mua sau); null = cả đơn. */
  applicableSkus?: string[] | null
  reason?: string
  message?: string
}

export type VoucherUse = { code: string; issuer: 'tgs' | 'brand'; amount: Vnd; methodCode?: string; campaignName: string }
export type ShopVoucherResult = { priced: PricedTab; uses: VoucherUse[]; payments: { methodCode: string; amount: Vnd }[]; errors: Record<string, string> }

const lineGross = (l: PricedLine): Vnd => {
  if (l.gift) return 0
  const base = l.unitPrice * l.qty
  const manual = l.manualDiscount ? (l.manualDiscount.kind === 'amount' ? l.manualDiscount.value : (base * l.manualDiscount.value) / 100) : 0
  return Math.max(0, Math.round(base - manual - l.promoDiscount - (l.voucherDiscount ?? 0)))
}

/** Chia `amount` theo trọng số (phần nguyên, dư dồn dòng lớn nhất) — tổng đúng bằng `amount`. */
export function allocate(amount: Vnd, weights: readonly number[]): Vnd[] {
  const sum = weights.reduce((t, w) => t + w, 0)
  if (sum <= 0) return weights.map(() => 0)
  const shares = weights.map((w) => Math.floor((amount * w) / sum))
  let rest = amount - shares.reduce((t, x) => t + x, 0)
  for (const i of weights.map((w, i) => [w, i] as const).sort((a, b) => b[0] - a[0]).map(([, i]) => i)) {
    if (rest <= 0) break
    if (weights[i]! > 0) { shares[i]! += 1; rest -= 1 }
  }
  return shares
}

/**
 * Áp các voucher đã chọn lên hoá đơn đã tính khuyến mại. TGS trước (chiết khấu vào dòng áp dụng), hãng sau (dòng thanh toán). Mỗi mã tối
 * đa mệnh giá, tối đa phần còn phải trả; mã không còn gì để trừ / không dùng được → `errors[mã]`, không áp.
 */
/**
 * Tiền tối đa một voucher trừ trên đơn: mệnh giá, hoặc % × tiền áp dụng (cả đơn / dòng áp dụng, tính trên hoá đơn TRƯỚC voucher TGS / hãng — sau khuyến mại và voucher đổi điểm), làm tròn
 * đồng, tối đa trần — đúng cách module voucher tính (`voucherValue`), để số máy hiện khớp số máy chủ nhận.
 */
export function voucherFace(v: Pick<ShopVoucher, 'faceValue' | 'discountType' | 'discountPercent' | 'maxDiscount' | 'applicableSkus'>, lines: readonly PricedLine[]): Vnd {
  if (v.discountType !== 'percent') return v.faceValue
  const base = lines.filter((l) => !v.applicableSkus || v.applicableSkus.includes(l.sku)).reduce((t, l) => t + lineGross(l), 0)
  const raw = Math.floor((base * (v.discountPercent ?? 0)) / 100 + 0.5)
  return v.maxDiscount ? Math.min(raw, v.maxDiscount) : raw
}

export function applyShopVouchers(priced: PricedTab, vouchers: readonly ShopVoucher[]): ShopVoucherResult {
  const errors: Record<string, string> = {}
  const before = priced.lines
  const uses: VoucherUse[] = []
  let lines = priced.lines
  for (const v of vouchers.filter((x) => x.issuer === 'tgs')) {
    if (!v.usable) { errors[v.code] = v.message ?? 'Voucher không dùng được cho đơn này'; continue }
    const idx = lines.map((_, i) => i).filter((i) => lineGross(lines[i]!) > 0 && (!v.applicableSkus || v.applicableSkus.includes(lines[i]!.sku)))
    const room = idx.reduce((t, i) => t + lineGross(lines[i]!), 0)
    const amount = Math.min(voucherFace(v, before), room)
    if (amount <= 0) { errors[v.code] = 'Đơn không còn tiền để trừ — bỏ bớt voucher'; continue }
    const parts = allocate(amount, idx.map((i) => lineGross(lines[i]!)))
    lines = lines.map((l, i) => {
      const k = idx.indexOf(i)
      return k >= 0 && parts[k] ? { ...l, voucherDiscount: (l.voucherDiscount ?? 0) + parts[k]! } : l
    })
    uses.push({ code: v.code, issuer: 'tgs', amount, campaignName: v.campaignName })
  }
  const totals = uses.length
    ? cartTotals(lines.map((l) => {
        const disc = l.manualDiscount ? 0 : l.promoDiscount + (l.voucherDiscount ?? 0)
        return { sku: l.sku, unitPrice: l.unitPrice, qty: l.qty, taxRate: l.taxRate, ...(l.manualDiscount ? { manualDiscount: l.manualDiscount } : disc > 0 ? { manualDiscount: { kind: 'amount' as const, value: disc } } : {}) }
      }))
    : priced.totals
  // Tổng khách trả = tổng trước voucher − tiền voucher TGS (tiền dòng là số nguyên đồng; máy chủ cộng thành tiền dòng y như vậy).
  const tgs = uses.reduce((t, u) => t + u.amount, 0)
  const after: PricedTab = { ...priced, lines, totals: uses.length ? { ...totals, total: priced.totals.total - tgs } : totals }
  let due = after.totals.total
  const payments: ShopVoucherResult['payments'] = []
  for (const v of vouchers.filter((x) => x.issuer === 'brand')) {
    if (!v.usable) { errors[v.code] = v.message ?? 'Voucher không dùng được cho đơn này'; continue }
    if (!v.paymentMethodCode) { errors[v.code] = 'Voucher hãng chưa có hình thức thanh toán — báo kế toán'; continue }
    const scope = v.applicableSkus ? after.lines.filter((l) => v.applicableSkus!.includes(l.sku)).reduce((t, l) => t + lineGross(l), 0) : due
    const amount = Math.min(voucherFace(v, before), due, scope)
    if (amount <= 0) { errors[v.code] = 'Đơn không còn tiền phải trả để trừ — bỏ bớt voucher'; continue }
    due -= amount
    payments.push({ methodCode: v.paymentMethodCode, amount })
    uses.push({ code: v.code, issuer: 'brand', amount, methodCode: v.paymentMethodCode, campaignName: v.campaignName })
  }
  return { priced: after, uses, payments, errors }
}

/** Mã gửi lên máy chủ (đúng thứ tự thu ngân chọn, chỉ mã đã áp). */
export const voucherCodes = (r: Pick<ShopVoucherResult, 'uses'>): string[] => r.uses.map((u) => u.code)

/** Dòng hiển thị: "Voucher TGS20K (TGS 20K): −20.000" / "Voucher ABB-001 (Abbott 50K) — thanh toán VC-ABBOTT: 30.000". */
export function voucherLabel(u: VoucherUse): string {
  return u.issuer === 'tgs'
    ? `Voucher ${u.code} (${u.campaignName}): −${formatVnd(u.amount)}`
    : `Voucher ${u.code} (${u.campaignName}) — thanh toán ${u.methodCode}: ${formatVnd(u.amount)}`
}

/** Lỗi voucher máy chủ trả (details.reason VOUCHER_* → mã giữ nguyên ở client.ts): câu máy chủ đã đủ ý, kèm hướng xử lý. */
export function voucherErrorMessage(code: string, message: string): string | null {
  if (!code.startsWith('VOUCHER_')) return null
  const hint: Record<string, string> = {
    VOUCHER_NOT_OWNER: 'Chọn đúng khách được phát voucher.',
    VOUCHER_USED: 'Bỏ voucher đó khỏi đơn.',
    VOUCHER_NEED_CUSTOMER: 'Chọn khách trước.',
    VOUCHER_NO_ROOM: 'Bỏ bớt voucher.',
    VOUCHER_UNAVAILABLE: 'Báo quản lý cấp quyền dùng voucher.',
  }
  return hint[code] ? `${message} ${hint[code]}` : message
}

/** Voucher lần mua sau máy chủ tự phát cho đơn (in trên bill). */
export type IssuedVoucher = { code: string; campaignName: string; faceValue: Vnd; expiresOn: string | null; skus?: string[]; brandCodes?: string[] }

export function issuedVoucherLines(list: readonly IssuedVoucher[] | undefined): { label: string; value: string }[] {
  return (list ?? []).map((v) => ({
    label: `Voucher lần mua sau ${v.campaignName}${v.expiresOn ? ` (HSD ${v.expiresOn.split('-').reverse().join('/')})` : ''}`,
    value: `${v.code} · ${formatVnd(v.faceValue)}`,
  }))
}
