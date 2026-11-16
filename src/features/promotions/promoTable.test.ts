import { describe, expect, it } from 'vitest'
import type { PromoOutcome, SelectionRow } from '@tgs/pos-core'
import type { Product } from '@/api/types'
import type { InvoiceTab } from '@/features/cart/cartLogic'
import { coreEvaluateBody, coreKeysToSend, type CoreEvaluate } from './corePromotions'
import { coreRows, filterRows, legacyRows, needsPromoReview, pendingCount, rowsSignature, toggleExcluded, typeLabel } from './promoTable'

// Hộp "Chọn quà tặng / giá khuyến mãi" (câu H2): lọc, đếm "chưa hoàn tất", bỏ tick → danh sách chương trình gửi evaluate.

function row(p: Partial<SelectionRow> & Pick<SelectionRow, 'rowKey' | 'promoId' | 'rowType' | 'sku'>): SelectionRow {
  return {
    promoOrder: 0, promoType: p.rowType === 'discount' ? 'percent_discount' : 'buy_x_get_y', promoCode: '', promoName: `CT ${p.promoId}`, allowStack: false,
    giftScope: 'line', scopeSkus: [], stockQty: 10, displayStock: 10, groupId: 'g0', groupIndex: 0, optionIndex: null, giftPoolMode: '', giftPoolKey: '',
    giftPoolMax: 0, giftEntitlement: 0, productId: 0, productName: `Hàng ${p.sku}`, unitName: 'Hộp', unitRatio: 1, giftQty: 0, listPrice: 0, promoPrice: '',
    buySku: '', buyQtyRequired: 0, lowestGiftAllocations: [], ...p,
  }
}

function outcome(rows: SelectionRow[], selected: Record<string, true>): PromoOutcome {
  return { available: [], rows, selected, applied: [], couponErrors: {}, lineDiscounts: {}, linePromotions: {}, discountTotal: 0, gifts: [] }
}

// CT 1: giảm 30% SUA330 + nhóm quà "chọn 1 trong" (QUA-A / QUA-B); CT 2: tặng 2 QUA-C (hết tồn).
const legacy = [
  row({ rowKey: 'd1', promoId: 1, rowType: 'discount', sku: 'SUA330', productName: 'Sữa bột 330g', listPrice: 100_000, promoPrice: 70_000, scopeSkus: ['sua330'] }),
  row({ rowKey: 'a', promoId: 1, rowType: 'gift', sku: 'QUA-A', groupId: 'g1', optionIndex: 0, giftQty: 1, scopeSkus: ['sua330'] }),
  row({ rowKey: 'b', promoId: 1, rowType: 'gift', sku: 'QUA-B', groupId: 'g1', optionIndex: 1, giftQty: 1, scopeSkus: ['sua330'] }),
  row({ rowKey: 'c', promoId: 2, rowType: 'gift', sku: 'QUA-C', giftQty: 2, stockQty: 0, displayStock: 0, scopeSkus: ['sua900'] }),
]

describe('Bảng khuyến mãi — luật website (dữ liệu giả)', () => {
  it('dòng + nhãn Loại: GIẢM 30%, TẶNG 2, HẾT TỒN (không tick được)', () => {
    const rows = legacyRows(outcome(legacy, { d1: true }), () => 3)
    expect(rows.map(typeLabel)).toEqual(['GIẢM 30%', 'TẶNG 1', 'TẶNG 1', 'HẾT TỒN'])
    expect(rows[0]).toMatchObject({ selected: true, selectedQty: 3, listPrice: 100_000, promoPrice: 70_000 })
    expect(rows[3]).toMatchObject({ outOfStock: true, lockReason: 'Quà đã hết tồn', stock: 0 })
    expect(rows[1]!.note).toBe('chọn 1 trong nhóm')
  })

  it('lọc theo mã / tên hàng, không phân biệt dấu', () => {
    const rows = legacyRows(outcome(legacy, {}), () => 0)
    expect(filterRows(rows, 'sua bot').map((r) => r.rowKey)).toEqual(['d1'])
    expect(filterRows(rows, 'qua-').map((r) => r.rowKey)).toEqual(['a', 'b', 'c'])
    expect(filterRows(rows, '  ')).toHaveLength(4)
    expect(filterRows(rows, 'không có')).toEqual([])
  })

  it('chưa hoàn tất: chương trình đang áp mà nhóm "chọn 1 trong" chưa chọn quà', () => {
    expect(pendingCount(legacyRows(outcome(legacy, { d1: true }), () => 1))).toBe(1)
    expect(pendingCount(legacyRows(outcome(legacy, { d1: true, b: true }), () => 1))).toBe(0)
    // Chương trình chưa áp (không dòng nào tick): không bắt chọn quà.
    expect(pendingCount(legacyRows(outcome(legacy, {}), () => 1))).toBe(0)
  })

  it('tự mở hộp khi bấm Thanh toán: có dòng mà chưa xem, hoặc còn mục chưa hoàn tất', () => {
    const rows = legacyRows(outcome(legacy, { d1: true, a: true }), () => 1)
    expect(needsPromoReview(rows, undefined)).toBe(true)
    expect(needsPromoReview(rows, rowsSignature(rows))).toBe(false)
    expect(needsPromoReview([], undefined)).toBe(false)
    const pending = legacyRows(outcome(legacy, { d1: true }), () => 1)
    expect(needsPromoReview(pending, rowsSignature(pending))).toBe(true)
  })
})

const product = (sku: string, name: string) => ({ id: sku, sku, name, unitName: 'Hộp', taxRate: 8, price: 0 }) as unknown as Product
const products = new Map([['SUA330', product('SUA330', 'Sữa 330')], ['QUA01', product('QUA01', 'Bình nước')], ['QUA02', product('QUA02', 'Balo')]])
const tab = {
  id: 't1', no: 1, note: '',
  lines: [{ lineId: 'l1', product: products.get('SUA330'), unit: 'Hộp', ratio: 1, unitPrice: 300_000, qty: 2 }],
} as unknown as InvoiceTab

const full: CoreEvaluate = {
  applied: [
    { policyRef: { key: 'CT-QUA', version: 1, hash: 'h1' }, explain: 'Mua 2 tặng 1 bình nước' },
    { policyRef: { key: 'CT-GIAM', version: 2, hash: 'h2' }, explain: 'SUA330 giảm 10 %' },
    { policyRef: { key: 'CT-BALO', version: 1, hash: 'h3' }, explain: 'Tặng balo' },
  ],
  skipped: [
    { key: 'CT-TONG', reason: 'tổng đơn 600.000 chưa đủ 1.000.000' },
    { key: 'CT-KHAC', reason: 'ngoài phạm vi chi nhánh' },
  ],
  policyRefs: [],
  gifts: [
    { sku: 'QUA01', qty: 1, policyRef: { key: 'CT-QUA', version: 1, line: 'gift' } },
    { sku: 'QUA02', qty: 1, policyRef: { key: 'CT-BALO', version: 1, line: 'gift' } },
  ],
  discounts: [{ lineKey: 'l1', sku: 'SUA330', qty: 2, amount: 60_000, policyRef: { key: 'CT-GIAM', version: 2, line: 'discount' } }],
}
const stock: Record<string, number> = { QUA01: 5, QUA02: 0 }
const input = { full, current: full, excluded: [] as string[], tab, productBySku: (s: string) => products.get(s), stockOf: (s: string) => stock[s] }

describe('Bảng khuyến mãi — máy nối kế toán (Core evaluate)', () => {
  it('dòng quà / giảm giá theo chương trình; chương trình bị bỏ qua hiện kèm lý do (trừ ngoài phạm vi)', () => {
    const rows = coreRows(input)
    expect(rows.map((r) => [r.rowKey, typeLabel(r)])).toEqual([
      ['disc:CT-GIAM:l1', 'GIẢM 10%'],
      ['gift:CT-QUA:QUA01', 'TẶNG 1'],
      ['gift:CT-BALO:QUA02', 'HẾT TỒN'],
      ['skip:CT-TONG', 'KHÔNG ÁP'],
    ])
    expect(rows[0]).toMatchObject({ listPrice: 300_000, promoPrice: 270_000, selectedQty: 2, selected: true })
    expect(rows[3]).toMatchObject({ selected: false, lockReason: 'Không áp: tổng đơn 600.000 chưa đủ 1.000.000' })
  })

  it('quà hết tồn của chương trình đang tick = chưa hoàn tất; bỏ tick thì hết và không tick lại được', () => {
    expect(pendingCount(coreRows(input))).toBe(1)
    const off = coreRows({ ...input, excluded: ['CT-BALO'], current: { ...full, applied: full.applied.filter((a) => a.policyRef.key !== 'CT-BALO'), gifts: full.gifts.slice(0, 1) } })
    expect(pendingCount(off)).toBe(0)
    expect(off.find((r) => r.programKey === 'CT-BALO')).toMatchObject({ selected: false, lockReason: 'Quà đã hết tồn' })
  })

  it('bỏ tick → evaluate chỉ gửi chương trình còn tick; tick lại → tính tất cả', () => {
    const excluded = toggleExcluded([], 'CT-QUA')
    expect(excluded).toEqual(['CT-QUA'])
    expect(coreKeysToSend(full, excluded)).toEqual(['CT-GIAM', 'CT-BALO', 'CT-TONG', 'CT-KHAC'])
    expect(coreKeysToSend(full, toggleExcluded(excluded, 'CT-QUA'))).toBeNull()
    expect(coreKeysToSend(full, ['CT-QUA', 'CT-GIAM', 'CT-BALO', 'CT-TONG', 'CT-KHAC'])).toEqual([])
    const body = coreEvaluateBody(tab, 'CN01', '2026-11-16', { time: '10:00', weekday: 1 }, coreKeysToSend(full, excluded)!)
    expect(body.policies).toEqual([{ key: 'CT-GIAM' }, { key: 'CT-BALO' }, { key: 'CT-TONG' }, { key: 'CT-KHAC' }])
    expect(coreEvaluateBody(tab, 'CN01', '2026-11-16', { time: '10:00', weekday: 1 })).not.toHaveProperty('policies')
  })

  it('chương trình bị bỏ tick vẫn hiện dòng (theo lần tính đầy đủ) để tick lại', () => {
    const current: CoreEvaluate = { ...full, applied: full.applied.filter((a) => a.policyRef.key !== 'CT-QUA'), gifts: full.gifts.filter((g) => g.policyRef.key !== 'CT-QUA') }
    const rows = coreRows({ ...input, excluded: ['CT-QUA'], current })
    expect(rows.find((r) => r.rowKey === 'gift:CT-QUA:QUA01')).toMatchObject({ selected: false, selectedQty: 0, lockReason: '' })
  })
})
