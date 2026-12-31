import { formatQty, formatVnd, type Vnd } from './money'
import { QTY_DECIMALS, findSaleUnit, maxSaleQty, pickSellableUnit, preferredSaleUnit, sameUnit, toBaseQty, type SaleUnit } from './units'

// Cổng kiểm giỏ trước khi ra đơn: đối chiếu từng dòng với tồn + ĐVT + giá + thuế suất mới nhất.
// Port assets/js/pos-cart-verify.js (_verifyLine, _verifySkuTotals) của POS cũ, docs GIA_VA_DON_VI_TINH.md §10.
//
// Nguyên tắc (§10.4, §10.11): tự sửa những gì sửa được rồi báo lại một lượt; CHỈ chặn khi thật sự không bán được
// (hết tồn / không đủ 1 ĐVT). Thiếu giá không phải lý do chặn: bán giá 0, ghi chú nhẹ.

export type VerifyLine = {
  sku: string
  unit: string
  ratio: number
  /** Số lượng theo ĐVT đang chọn. */
  qty: number
  /** Giá trọn 1 ĐVT đang chọn (gồm thuế). */
  unitPrice: Vnd
  taxRate: number | null
  /** Quà tặng: luôn giá 0, đổi thuế suất không cần báo. */
  isGift?: boolean
  /** Hàng theo lô / mã định danh: lô đã quét là đã quét, không tự đổi số lượng. */
  isTracking?: boolean
}

export type FreshInfo = {
  /** Tồn theo đơn vị nhỏ nhất. */
  stock: number
  /** Bước này không hỏi tồn (server chốt tồn lúc tạo đơn): bỏ mọi nhánh tồn. */
  stockSkipped?: boolean
  /** Thuế suất mới nhất; undefined = không có thông tin, giữ nguyên. */
  taxRate?: number | null
  /** ĐVT thật trong bảng giá (buildSaleUnits), không tính đơn vị gốc ảo. */
  units: readonly SaleUnit[]
}

/** Phần tồn (đơn vị nhỏ nhất) của cùng mã đang bị chiếm ngoài chính dòng này. */
export type HeldElsewhere = { otherTabs: number; sameTabOtherLines: number }

export type LineChangeType = 'tax_changed' | 'unit_gone' | 'unit_downgraded' | 'qty_clamped' | 'price_changed'
export type LineChange = { type: LineChangeType; message: string }

export type VerifyLineResult = {
  line: VerifyLine
  /** Thay đổi cần báo thu ngân (dấu ↻ trên dòng + một toast / hộp tổng hợp). */
  changes: LineChange[]
  /** Ghi chú nhẹ không cần báo riêng (thiếu giá). */
  notes: string[]
  /** Lý do không bán được; có thì chặn thanh toán. */
  blocker: string | null
}

export function verifyLine(input: VerifyLine, fresh: FreshInfo | undefined, held: HeldElsewhere = { otherTabs: 0, sameTabOtherLines: 0 }): VerifyLineResult {
  const line: VerifyLine = { ...input }
  const changes: LineChange[] = []
  const notes: string[] = []
  const done = (blocker: string | null = null): VerifyLineResult => ({ line, changes, notes, blocker })

  // Server không trả về mã này: giữ nguyên, không đoán.
  if (!fresh) return done()

  // Thuế suất theo danh mục mới nhất: vừa khai thì tự mở khoá, vừa bị xoá thì chặn ở bước tạo đơn (TAX_NOT_DECLARED).
  if (fresh.taxRate !== undefined && fresh.taxRate !== line.taxRate) {
    const message = fresh.taxRate === null ? 'Mã này CHƯA khai thuế suất — không ra đơn được' : `Thuế suất ${line.taxRate ?? 0}% → ${fresh.taxRate}%`
    line.taxRate = fresh.taxRate
    if (!line.isGift) changes.push({ type: 'tax_changed', message })
  }

  // Tồn kiểm TRƯỚC mọi nhánh ĐVT / giá.
  const available = fresh.stockSkipped ? Infinity : Math.max(0, fresh.stock - held.otherTabs - held.sameTabOtherLines)
  if (available <= 0) {
    const base = toBaseQty(line.qty, line.ratio)
    if (fresh.stock <= 0) return done('Hết hàng')
    if (held.sameTabOtherLines > 0) return done(`Tồn còn ${fresh.stock}, nhưng hoá đơn này đang đặt tổng cộng ${held.sameTabOtherLines + base} — bỏ bớt dòng trùng`)
    return done(`Tồn còn ${fresh.stock}, đang bị hoá đơn khác giữ hết ${held.otherTabs}`)
  }

  const oldPrice = line.unitPrice

  // Bảng giá chưa khai ĐVT nào: bán giá 0, vẫn kiểm số lượng với tồn.
  if (fresh.units.length === 0) {
    if (toBaseQty(line.qty, line.ratio) > available) return done(`Số lượng ${toBaseQty(line.qty, line.ratio)} vượt tồn còn lại ${available}`)
    line.unitPrice = 0
    notes.push('Bảng giá chưa khai ĐVT cho mã này — đang bán giá 0')
    return done()
  }

  // ĐVT đang chọn phải còn trong bảng giá (so theo TÊN). Không còn → ĐVT bán chính.
  const baseQty = toBaseQty(line.qty, line.ratio)
  let unit = fresh.units.some((u) => sameUnit(u.unit, line.unit)) ? findSaleUnit(fresh.units, line.unit, line.ratio) : null
  if (!unit) {
    unit = preferredSaleUnit(fresh.units)!
    changes.push({ type: 'unit_gone', message: `ĐVT "${line.unit}" không còn trong bảng giá → chuyển sang "${unit.unit}"` })
  }
  applyUnit(line, unit, baseQty)
  if (unit.price === null || unit.price <= 0) notes.push(`ĐVT "${unit.unit}" chưa khai giá — đang bán giá 0`)

  // ĐVT lớn hơn tồn (không đủ 1 thùng) → hạ về ĐVT lớn nhất còn bán được.
  // NT-DM-033: dòng đang số lẻ (0,3 Kg) không hạ ĐVT — kẹp số lẻ ở dưới (0,25 Kg)
  if (line.ratio > available && Number.isInteger(line.qty)) {
    const better = pickSellableUnit(fresh.units, available)
    if (better && better.ratio !== line.ratio) {
      const before = line.unit
      applyUnit(line, better, baseQty)
      changes.push({ type: 'unit_downgraded', message: `Tồn còn ${available} → không đủ 1 "${before}", chuyển sang "${better.unit}"` })
    }
  }

  // Kẹp số lượng theo tồn thật (hàng theo lô không tự đổi).
  if (toBaseQty(line.qty, line.ratio) > available && !line.isTracking) {
    // [2026-12-24 Võ Hoàng] NGHIEM-THU — NT-DM-033: dòng đang số lẻ (chỉ có khi ĐVT cho bán số lẻ) kẹp tới 3 chữ số lẻ, câu báo in đúng số lẻ (đóng góp)
    const max = maxSaleQty(available, line.ratio, Number.isInteger(line.qty) ? 0 : QTY_DECIMALS)
    if (max <= 0) return done(`Tồn còn ${available}, không đủ 1 "${line.unit}"`)
    changes.push({ type: 'qty_clamped', message: `Số lượng ${formatQty(line.qty)} → ${formatQty(max)} ${line.unit} (tồn chỉ còn ${available})` })
    line.qty = max
  }

  // Chỉ báo đổi giá khi vẫn cùng ĐVT. POS cũ báo cả khi vừa đổi ĐVT ("150.000 → 6.500" lúc hạ Thùng xuống Lon) —
  // thừa, việc đổi ĐVT đã được báo ở trên.
  if (sameUnit(input.unit, line.unit) && oldPrice > 0 && line.unitPrice > 0 && Math.abs(line.unitPrice - oldPrice) >= 1) {
    changes.push({ type: 'price_changed', message: `Đơn giá ${formatVnd(oldPrice)}đ → ${formatVnd(line.unitPrice)}đ / ${line.unit}` })
  }
  return done()
}

/** Gán ĐVT, giữ nguyên số lượng theo đơn vị nhỏ nhất; giá theo đúng ĐVT đó (quà luôn 0). */
function applyUnit(line: VerifyLine, unit: SaleUnit, baseQty: number) {
  line.unit = unit.unit
  line.ratio = unit.ratio
  line.qty = baseQty / unit.ratio
  line.unitPrice = line.isGift ? 0 : (unit.price ?? 0)
}

/**
 * Kiểm tổng theo mã trong MỘT hoá đơn: cộng mọi dòng cùng mã (dòng bán + dòng quà) theo đơn vị nhỏ nhất rồi so với
 * tồn. Từng dòng tự "đủ" nhưng cộng lại thì xuất âm (vụ 211132001 Phố Lu: bán 8 vỉ = 32 hộp + tặng 2 hộp, tồn 33).
 * Mã đã có blocker ở verifyLine thì bỏ qua để khỏi báo trùng.
 */
export function verifySkuTotals(
  lines: readonly Pick<VerifyLine, 'sku' | 'qty' | 'ratio'>[],
  fresh: Readonly<Record<string, Pick<FreshInfo, 'stock' | 'stockSkipped'> | undefined>>,
  alreadyBlocked: ReadonlySet<string> = new Set(),
): { sku: string; message: string }[] {
  const need = new Map<string, number>()
  for (const l of lines) need.set(l.sku, (need.get(l.sku) ?? 0) + toBaseQty(l.qty, l.ratio))
  const out: { sku: string; message: string }[] = []
  for (const [sku, total] of need) {
    const info = fresh[sku]
    if (!info || info.stockSkipped || alreadyBlocked.has(sku)) continue
    if (total <= info.stock + 0.0005) continue
    out.push({ sku, message: `Tổng cả hoá đơn (gồm hàng tặng cùng mã) cần ${total}, tồn chỉ còn ${Math.max(0, info.stock)} — giảm số lượng hoặc bỏ bớt quà` })
  }
  return out
}
