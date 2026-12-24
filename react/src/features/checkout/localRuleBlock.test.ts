// [2026-12-24 Võ Hoàng] G5 — máy bán ở shop nguồn `local` kiểm trước bằng cùng luật máy chủ WP, cùng câu báo (đóng góp)
import { describe, expect, it } from 'vitest'
import { RULE_MESSAGES, ruleMessage } from '@tgs/pos-core'
import type { OrderDraft, Product } from '@/api/types'
import { localRuleBlock, ruleItemOf } from './checkout'

const product = (over: Partial<Product> = {}): Product => ({
  id: 'p1', sku: 'SP1', name: 'Sữa hộp', unitName: 'Hộp', price: 108000, taxRate: 8, groupCode: '', barcode: '', variant: 'normal', sendTax: true,
  units: [{ unit: 'Hộp', ratio: 1, price: 108000, isDefault: true }, { unit: 'Thùng', ratio: 12, price: 1200000, isDefault: false }],
  ...over,
})

const draft = (over: Partial<OrderDraft> = {}): OrderDraft => ({
  id: 'd1', businessDate: '2026-12-24', shiftId: 'ca-1', exportReasonCode: 'XBA', customer: { retail: true },
  lines: [{ lineId: 'l1', productId: 'SP1', sku: 'SP1', unitName: 'Hộp', unitQty: 2, clientUnitPrice: 108000 }],
  promotionSelections: [], payment: { mode: 'cash', cashGiven: 216000 }, clientTotal: 216000, coreVersion: '', promotionsVersion: '',
  ...over,
} as OrderDraft)

const opts = { allowManual: false, cashMethods: ['TM'], minTotal: 0 }
const manualLine = { lineId: 'l1', productId: 'SP1', sku: 'SP1', unitName: 'Hộp', unitQty: 1, clientUnitPrice: 108000, manualDiscount: { kind: 'amount' as const, value: 8000 }, manualReason: 'khách quen' }

describe('localRuleBlock — luật máy chủ WP chạy trên máy (shop nguồn local)', () => {
  it('đơn hợp lệ → không chặn', () => {
    expect(localRuleBlock(draft(), [product()], opts)).toBeNull()
  })

  it('ruleItemOf: ĐVT + giá như TGS_POS_Local_Orders::rule_item; không có units → một ĐVT theo unitName / price', () => {
    expect(ruleItemOf(product())).toEqual({ sku: 'SP1', taxRate: 8, sellable: true, units: [{ unit: 'Hộp', ratio: 1, price: 108000 }, { unit: 'Thùng', ratio: 12, price: 1200000 }] })
    expect(ruleItemOf(product({ units: undefined, price: 0 })).units).toEqual([{ unit: 'Hộp', ratio: 1, price: null }])
  })

  it('giảm tay khi tài khoản chưa có quyền → đúng câu báo của máy chủ WP (MANUAL_DISCOUNT)', () => {
    const d = draft({ lines: [manualLine], clientTotal: 100000, payment: { mode: 'cash', cashGiven: 100000 } })
    expect(localRuleBlock(d, [product()], opts)).toBe(ruleMessage('MANUAL_DISCOUNT', 'SP1'))
    expect(ruleMessage('MANUAL_DISCOUNT', 'SP1')).toContain(RULE_MESSAGES.MANUAL_DISCOUNT)
    expect(localRuleBlock(d, [product()], { ...opts, allowManual: true })).toBeNull()
  })

  it('có quyền nhưng thiếu lý do / lý do quá 200 ký tự → chặn', () => {
    const noReason = draft({ lines: [{ ...manualLine, manualReason: '   ' }], clientTotal: 100000, payment: { mode: 'cash', cashGiven: 100000 } })
    expect(localRuleBlock(noReason, [product()], { ...opts, allowManual: true })).toBe(ruleMessage('MANUAL_REASON_REQUIRED', 'SP1'))
    const long = draft({ lines: [{ ...manualLine, manualReason: 'ă'.repeat(201) }], clientTotal: 100000, payment: { mode: 'cash', cashGiven: 100000 } })
    expect(localRuleBlock(long, [product()], { ...opts, allowManual: true })).toBe(ruleMessage('MANUAL_REASON_TOO_LONG', 'SP1'))
  })

  it('hạ quà chương trình không lý do → GIFT_SHORT_REASON_REQUIRED (không cần quyền)', () => {
    const d = draft({ giftEntitlements: [{ policyKey: 'BH18-1', sku: 'SP1', entitled: 1, given: 0 }] } as Partial<OrderDraft>)
    expect(localRuleBlock(d, [product()], opts)).toBe(ruleMessage('GIFT_SHORT_REASON_REQUIRED', 'SP1'))
  })

  it('giá trên máy cũ / tổng lệch / tiền khách đưa thiếu → câu báo như máy chủ', () => {
    expect(localRuleBlock(draft({ clientTotal: 215999 }), [product()], opts)).toBe(ruleMessage('TOTAL_MISMATCH'))
    expect(localRuleBlock(draft({ payment: { mode: 'cash', cashGiven: 200000 } }), [product()], opts)).toBe(ruleMessage('CASH_INSUFFICIENT'))
    expect(localRuleBlock(draft({ lines: [{ lineId: 'l1', productId: 'SP1', sku: 'SP1', unitName: 'Hộp', unitQty: 1, clientUnitPrice: 100000 }], clientTotal: 100000 }), [product()], opts))
      .toBe(ruleMessage('PRICE_CHANGED', 'SP1'))
  })

  it('danh mục trên máy chưa có / thiếu mã → không đoán (null), máy chủ tự kiểm', () => {
    expect(localRuleBlock(draft(), undefined, opts)).toBeNull()
    expect(localRuleBlock(draft(), [product({ sku: 'KHAC' })], opts)).toBeNull()
  })
})
