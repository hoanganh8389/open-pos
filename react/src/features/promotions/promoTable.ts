import { disabledReason, formatVnd, type PromoOutcome, type SelectionRow } from '@tgs/pos-core'
import type { Product } from '@/api/types'
import type { InvoiceTab } from '@/features/cart/cartLogic'
import type { CoreEvaluate } from './corePromotions'

// Bảng "Chọn quà tặng / giá khuyến mãi" (modal khuyến mãi của POS cũ, tgs_pos pos-layout-tailwind.php + pos-promotion.js):
// mỗi dòng = một quà / một mã được giảm của một chương trình. Hai nguồn:
//   - máy chạy luật chép của website (dữ liệu giả): dòng chọn của engine (SelectionRow), tick theo từng dòng như POS cũ;
//   - máy nối kế toán: kết quả POST /policies/evaluate; tick theo CHƯƠNG TRÌNH (Core tính cả chương trình, không tách dòng) —
//     bỏ tick thì máy gọi lại evaluate chỉ với chương trình còn tick. Chương trình Core bỏ qua hiện kèm lý do, không tick được.

export type PromoRowKind = 'gift' | 'discount' | 'lowest' | 'skipped'

export type PromoTableRow = {
  rowKey: string
  /** Khoá gửi khi bấm dòng: dòng chọn (luật website) hoặc mã chương trình (Core). */
  toggleKey: string
  /** Chương trình của dòng (dòng cùng chương trình tick / bỏ cùng nhau ở chế độ Core). */
  programKey: string
  programName: string
  kind: PromoRowKind
  sku: string
  name: string
  /** Nhãn phụ dưới tên: nhóm quà / điều kiện / lý do bị bỏ qua. */
  note: string
  unitName: string
  giftQty: number | null
  stock: number | null
  listPrice: number | null
  promoPrice: number | null
  /** Cột "Đã chọn": số quà / số hàng được giảm đang áp. */
  selectedQty: number
  selected: boolean
  outOfStock: boolean
  /** Có = không tick được (hết tồn, trùng chương trình, Core bỏ qua…). */
  lockReason: string
  /** Nhóm "chọn 1 trong": phải chọn một quà của nhóm. */
  choiceGroup?: string
}

const LEGACY_REASON = { out_of_stock: 'Quà đã hết tồn', conflict: 'Trùng sản phẩm với chương trình đã chọn' } as const

function legacyNote(r: SelectionRow): string {
  if (r.rowType === 'lowest_gift_bundle') {
    const names = [...new Set(r.lowestGiftAllocations.map((a) => String(a.product_name ?? '')).filter(Boolean))].join(', ')
    return `Tặng ${r.giftQty} món rẻ nhất${names ? `: ${names}` : ''}`
  }
  if (r.rowType !== 'gift') return ''
  // getGiftGroupLabel của POS cũ: mua gì thì được nhóm quà này; nhóm "chọn 1 trong" ghi rõ.
  const parts: string[] = []
  if (r.giftScope === 'order') parts.push('Quà theo tổng hoá đơn')
  else if (r.buySku) parts.push(`Mua ${r.buyQtyRequired > 0 ? `${r.buyQtyRequired} ` : ''}${r.buySku}`)
  else if (r.groupIndex > 0) parts.push(`Nhóm ${r.groupIndex + 1}`)
  if (r.optionIndex !== null) parts.push('chọn 1 trong nhóm')
  return parts.join(' · ')
}

/** Dòng bảng từ engine luật website. qtyOfSku: số lượng mã đó trong giỏ (cột "Đã chọn" của dòng giảm giá). */
export function legacyRows(outcome: PromoOutcome | null, qtyOfSku: (sku: string) => number): PromoTableRow[] {
  if (!outcome) return []
  const { rows, selected } = outcome
  return rows.map((r) => {
    const on = !!selected[r.rowKey]
    const reason = on ? '' : disabledReason(r.rowKey, selected, rows)
    const gift = r.rowType !== 'discount'
    const kind: PromoRowKind = r.rowType === 'discount' ? 'discount' : r.rowType === 'gift' ? 'gift' : 'lowest'
    return {
      rowKey: r.rowKey,
      toggleKey: r.rowKey,
      programKey: String(r.promoId),
      programName: r.promoName,
      kind,
      sku: kind === 'lowest' ? '' : r.sku,
      name: kind === 'lowest' ? r.promoName : r.productName,
      note: legacyNote(r),
      unitName: kind === 'lowest' ? '' : r.unitName,
      giftQty: gift && r.giftQty > 0 ? r.giftQty : null,
      stock: kind === 'gift' ? r.displayStock : null,
      listPrice: gift ? null : r.listPrice > 0 ? r.listPrice : null,
      promoPrice: gift ? null : r.promoPrice === '' ? null : r.promoPrice,
      selectedQty: on ? (gift ? r.giftQty : qtyOfSku(r.sku)) : 0,
      selected: on,
      outOfStock: reason === 'out_of_stock',
      lockReason: reason ? LEGACY_REASON[reason] : '',
      ...(r.rowType === 'gift' && r.optionIndex !== null ? { choiceGroup: `${r.promoId}|${r.groupId}` } : {}),
    }
  })
}

/** Lý do bỏ qua không liên quan tới giỏ này (chương trình của chi nhánh / kênh khác): không hiện cho đỡ rối. */
const OUT_OF_SCOPE = /^ngoài phạm vi/

export type CoreTableInput = {
  /** Lần tính đầy đủ (mọi chương trình) — nguồn dòng của chương trình đang bị bỏ tick. */
  full?: CoreEvaluate
  /** Lần tính đang dùng (chỉ chương trình còn tick). */
  current?: CoreEvaluate
  excluded: readonly string[]
  tab: Pick<InvoiceTab, 'lines'>
  productBySku: (sku: string) => Product | undefined
  /** Tồn khả dụng của quà (ĐVT nhỏ nhất); undefined = chưa biết. */
  stockOf: (sku: string) => number | undefined
}

/** Dòng bảng từ kết quả Core (máy nối kế toán). */
export function coreRows(input: CoreTableInput): PromoTableRow[] {
  const { full, current, excluded, tab, productBySku, stockOf } = input
  const off = new Set(excluded)
  const keys = [...new Set([...(full?.applied ?? []).map((a) => a.policyRef.key), ...(current?.applied ?? []).map((a) => a.policyRef.key), ...(full?.skipped ?? []).map((s) => s.key), ...(current?.skipped ?? []).map((s) => s.key)])]
  const out: PromoTableRow[] = []
  const skippedRows: PromoTableRow[] = []
  for (const key of keys) {
    const isOff = off.has(key)
    // Chương trình bị bỏ tick: dòng lấy theo lần tính đầy đủ (để thu ngân thấy sẽ được gì nếu tick lại).
    const src = isOff ? full : current
    const applied = src?.applied.find((a) => a.policyRef.key === key)
    if (!applied) {
      const skip = (isOff ? full : current)?.skipped.find((s) => s.key === key) ?? full?.skipped.find((s) => s.key === key)
      if (!skip || OUT_OF_SCOPE.test(skip.reason)) continue
      skippedRows.push({
        rowKey: `skip:${key}`, toggleKey: key, programKey: key, programName: key, kind: 'skipped', sku: '', name: key, note: skip.reason, unitName: '',
        giftQty: null, stock: null, listPrice: null, promoPrice: null, selectedQty: 0, selected: false, outOfStock: false,
        // Đang bỏ tick thì vẫn tick lại được (Core tính lại); không thì Core đã bỏ qua — không tick được.
        lockReason: isOff ? '' : `Không áp: ${skip.reason}`,
      })
      continue
    }
    const name = applied.explain || key
    for (const g of src!.gifts.filter((x) => x.policyRef.key === key)) {
      const p = productBySku(g.sku)
      const stock = stockOf(g.sku)
      const outOfStock = stock !== undefined && stock <= 0
      out.push({
        rowKey: `gift:${key}:${g.sku}`, toggleKey: key, programKey: key, programName: name, kind: 'gift', sku: g.sku, name: p?.name ?? g.sku, note: name,
        unitName: p?.unitName ?? '', giftQty: g.qty, stock: stock ?? null, listPrice: null, promoPrice: null,
        selectedQty: isOff ? 0 : g.qty, selected: !isOff, outOfStock,
        // Hết tồn: không tick lại được; đang tick thì vẫn bỏ được (và bị tính "chưa hoàn tất" cho tới khi bỏ).
        lockReason: outOfStock && isOff ? 'Quà đã hết tồn' : '',
      })
    }
    for (const d of src!.discounts.filter((x) => x.policyRef.key === key)) {
      const line = tab.lines.find((l) => l.lineId === d.lineKey)
      const qty = line?.qty ?? 0
      const listPrice = line?.unitPrice ?? null
      out.push({
        rowKey: `disc:${key}:${d.lineKey}`, toggleKey: key, programKey: key, programName: name, kind: 'discount', sku: d.sku, name: line?.product.name ?? productBySku(d.sku)?.name ?? d.sku, note: name,
        unitName: line?.unit ?? '', giftQty: null, stock: null, listPrice,
        promoPrice: listPrice !== null && qty > 0 ? Math.max(0, Math.round(listPrice - d.amount / qty)) : null,
        selectedQty: isOff ? 0 : qty, selected: !isOff, outOfStock: false, lockReason: '',
      })
    }
  }
  // Như POS cũ: giảm giá trước, quà còn tồn, quà hết tồn; chương trình không áp xuống cuối.
  const rank = (r: PromoTableRow) => (r.kind === 'discount' ? 0 : r.outOfStock ? 2 : 1)
  return [...out.sort((a, b) => rank(a) - rank(b)), ...skippedRows]
}

/** Nhãn cột "Loại": "TẶNG 2" / "GIẢM 30%" / "HẾT TỒN" (getPromotionSelectionRowTypeLabel của POS cũ). */
export function typeLabel(r: PromoTableRow): string {
  if (r.outOfStock) return 'HẾT TỒN'
  if (r.kind === 'skipped') return 'KHÔNG ÁP'
  if (r.kind === 'gift' || r.kind === 'lowest') return r.giftQty ? `TẶNG ${r.giftQty.toLocaleString('vi-VN')}` : 'TẶNG'
  if (r.listPrice && r.promoPrice !== null && r.promoPrice < r.listPrice) {
    const pct = Math.round(((r.listPrice - r.promoPrice) / r.listPrice) * 100)
    if (pct > 0) return `GIẢM ${pct}%`
  }
  return 'GIÁ KM'
}

/** Bỏ dấu, chữ thường: gõ "sua" vẫn khớp "Sữa". */
export const fold = (s: string) => s.normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/đ/g, 'd').replace(/Đ/g, 'D').toLowerCase()

/** Ô lọc: theo mã hàng hoặc tên hàng (kể cả tên chương trình). */
export function filterRows(rows: readonly PromoTableRow[], keyword: string): PromoTableRow[] {
  const k = fold(keyword.trim())
  if (!k) return [...rows]
  return rows.filter((r) => fold(r.sku).includes(k) || fold(r.name).includes(k) || fold(r.programName).includes(k))
}

/**
 * Số mục "chưa hoàn tất" (getPromotionPendingActionCount của POS cũ) — còn mục thì chưa cho thanh toán:
 *   - nhóm quà "chọn 1 trong" của chương trình đang áp mà chưa chọn quà nào (nhóm còn quà có tồn);
 *   - quà hết tồn của chương trình đang tick (bỏ tick chương trình, hoặc nhập thêm quà rồi mở lại).
 */
export function pendingCount(rows: readonly PromoTableRow[]): number {
  let n = 0
  const groups = new Map<string, PromoTableRow[]>()
  for (const r of rows) if (r.choiceGroup) groups.set(r.choiceGroup, [...(groups.get(r.choiceGroup) ?? []), r])
  for (const [group, list] of groups) {
    if (list.some((r) => r.selected) || !list.some((r) => !r.outOfStock)) continue
    const program = list[0]!.programKey
    if (rows.some((r) => r.programKey === program && r.selected && r.choiceGroup !== group)) n++
  }
  n += rows.filter((r) => r.selected && r.outOfStock).length
  return n
}

/** Chế độ Core: bấm một dòng → danh sách chương trình bị bỏ tick mới (tick lại = bỏ khỏi danh sách). */
export function toggleExcluded(excluded: readonly string[], key: string): string[] {
  return excluded.includes(key) ? excluded.filter((k) => k !== key) : [...excluded, key]
}

/** Dấu vân tay các dòng khuyến mãi: đổi (có chương trình mới) thì bấm Thanh toán lại tự mở hộp như lần đầu. */
export const rowsSignature = (rows: readonly PromoTableRow[]) => rows.filter((r) => r.kind !== 'skipped').map((r) => r.rowKey).sort().join('|')

/**
 * Bấm Thanh toán có cần mở hộp khuyến mãi trước không (openPromoReminderOnCheckout + needsCompactPromotionReview của POS cũ):
 * còn mục chưa hoàn tất, hoặc giỏ có dòng khuyến mãi mà thu ngân chưa mở xem (seen = dấu vân tay lúc mở xem gần nhất).
 */
export function needsPromoReview(rows: readonly PromoTableRow[], seen: string | undefined): boolean {
  if (pendingCount(rows) > 0) return true
  const sig = rowsSignature(rows)
  return sig !== '' && sig !== seen
}

export const money = (v: number | null) => (v === null ? '' : formatVnd(v))

// [2026-11-25 Võ Hoàng] Chuyển sang kho quà: số quà còn thiếu ở kho quà của dòng (0 = đủ / không phải dòng quà / chưa biết tồn) (đóng góp)
/** Dòng quà HẾT TỒN hoặc tồn ít hơn SL tặng: số còn thiếu (SL tặng − tồn kho quà, tồn âm tính như 0). */
export function giftShortQty(r: PromoTableRow): number {
  if (r.kind !== 'gift' || r.stock === null || r.giftQty === null) return 0
  return Math.max(0, r.giftQty - Math.max(0, r.stock))
}
