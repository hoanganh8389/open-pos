// [2026-12-14 11:26 PM Võ Hoàng] NT-DM-026: ô Khai thuế — dòng không lên hoá đơn, cùng luật máy chủ (đóng góp)
import { describe, expect, it } from 'vitest'
import type { OrderDraft } from '@/api/types'
import { buildLocalOrder } from '@/features/fallback/localOrder'
import type { PricedTab } from '@/features/promotions/pricing'
import { sendsTax } from './productUnits'

describe('NT-DM-026 — sendsTax xét cả ô Khai thuế', () => {
  it('thiếu ô = lên hoá đơn; Không khai thuế / không gửi thuế / Nội bộ = không', () => {
    expect(sendsTax(undefined)).toBe(true)
    expect(sendsTax({ variant: 'normal', sendTax: true })).toBe(true)
    expect(sendsTax({ variant: 'normal', sendTax: true, declareTax: true })).toBe(true)
    expect(sendsTax({ variant: 'normal', sendTax: true, declareTax: false })).toBe(false)
    expect(sendsTax({ variant: 'normal', sendTax: false })).toBe(false)
    expect(sendsTax({ variant: 'internal', sendTax: true })).toBe(false)
  })
})

describe('NT-DM-026 — đơn dự phòng (mất mạng) có dòng Không khai thuế', () => {
  it('dòng có tiền ở lại bill chính, cờ sendTax = false (không lên hoá đơn); không tách bill Z', () => {
    const lines = [
      { lineId: 'l1', productId: 'CO', sku: 'CO', name: 'Khai thuế', unitName: 'Hộp', unitRatio: 1, unitPrice: 108000, qty: 1, taxRate: 8, promoDiscount: 0, sendTax: true },
      { lineId: 'l2', productId: 'KHONG', sku: 'KHONG', name: 'Không khai thuế', unitName: 'Hộp', unitRatio: 1, unitPrice: 54000, qty: 1, taxRate: 8, promoDiscount: 0,
        sendTax: sendsTax({ variant: 'normal', sendTax: true, declareTax: false }) },
    ]
    const priced = { lines, totals: { subtotal: 0, tax: 0, total: 0, untaxedSkus: [] }, promoDiscount: 0 } as unknown as PricedTab
    const draft = { id: 'd1', reservedCode: 'HD1', businessDate: '2026-12-14', payment: { mode: 'cash', cashGiven: 162000 }, customer: { retail: true },
      lines: lines.map((l) => ({ lineId: l.lineId, productId: l.productId, sku: l.sku, unitName: l.unitName, unitQty: 1, clientUnitPrice: l.unitPrice })) } as unknown as OrderDraft
    const o = buildLocalOrder(draft, priced)
    expect(o.lines.map((l) => [l.sku, l.sendTax])).toEqual([['CO', true], ['KHONG', false]])
    expect(o.total).toBe(162000)
    expect(o.zBill).toBeUndefined()
  })
})
