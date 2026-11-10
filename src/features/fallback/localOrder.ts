import { lineAmounts } from '@tgs/pos-core'
import type { ManualDiscount, Order, OrderDraft, OrderLine } from '@/api/types'
import type { PricedTab } from '@/features/promotions/pricing'
import { splitZBill, zBillCode } from '@/core/zBill'
import { giftTaxOffenders } from '@/core/giftTax'

// Chế độ dự phòng (D4; docs 16 §3): API kế toán chết thì máy tự dựng đơn từ hoá đơn đã tính (cùng hàm tiền / thuế với
// server, pos-core lineAmounts) để in bill, gửi về WP (local_ledger tạm) và phát hành hoá đơn trong ngày. Khi kế toán
// sống lại, đơn gốc (draft + offlineCreatedAt, cùng id) được gửi lên; server tính lại và bản sao chính thức thay bản
// tạm. Khuyến mãi tách theo từng chương trình không dựng lại ở đây (tiền giảm vẫn đúng từng dòng).

export function buildLocalOrder(draft: OrderDraft, priced: PricedTab, now = new Date()): Order {
  const lines: OrderLine[] = priced.lines
    .filter((l) => l.qty > 0)
    .map((l) => {
      const discount: ManualDiscount | undefined = l.manualDiscount ?? (l.promoDiscount > 0 ? { kind: 'amount', value: l.promoDiscount } : undefined)
      const gift = !!l.gift
      const a = gift ? { net: 0, tax: 0, gross: 0 } : lineAmounts({ unitPrice: l.unitPrice, qty: l.qty, ...(discount ? { manualDiscount: discount } : {}), taxRate: l.taxRate })
      return {
        lineId: l.lineId,
        productId: l.productId,
        sku: l.sku,
        unitName: l.unitName,
        unitQty: l.qty,
        clientUnitPrice: gift ? 0 : l.unitPrice,
        ...(l.manualDiscount ? { manualDiscount: l.manualDiscount } : {}),
        ...(gift ? { isGift: true, giftKey: l.gift!.key, ...(l.gift!.promotionId ? { promotionId: l.gift!.promotionId } : {}) } : {}),
        name: l.name,
        unitRatio: l.unitRatio,
        unitPrice: gift ? 0 : l.unitPrice,
        taxRate: l.taxRate ?? 0,
        amount: a.net,
        taxAmount: a.tax,
        promoDiscount: l.manualDiscount ? 0 : l.promoDiscount,
        promotions: [],
        sendTax: l.sendTax,
      }
    })
  // Bill Z theo ô Gửi lên thuế, cùng luật với server (core/zBill.ts).
  const { main, z: zLines } = splitZBill(lines)
  // Dự phòng luôn ra đơn (khách đã cầm hàng); quà mã có gửi thuế chỉ ghi lại để báo cáo.
  const giftTaxWarnings = giftTaxOffenders(lines)
  const subtotal = lines.reduce((t, l) => t + l.amount, 0)
  const taxTotal = lines.reduce((t, l) => t + l.taxAmount, 0)
  const total = subtotal + taxTotal
  const code = draft.reservedCode ?? `DP${draft.id.slice(-8).toUpperCase()}`
  const p = draft.payment
  return {
    id: draft.id,
    code,
    status: 'completed',
    businessDate: draft.businessDate,
    createdAt: now.toISOString(),
    customer: 'partnerId' in draft.customer ? { id: draft.customer.partnerId, name: '', phone: '' } : 'phone' in draft.customer ? { id: '', name: draft.customer.name ?? '', phone: draft.customer.phone } : { id: '', name: 'Khách lẻ', phone: '' },
    lines: main,
    ...(zLines.length ? { zBill: { code: zBillCode(code), lines: zLines } } : {}),
    subtotal,
    taxTotal,
    total,
    payment: p.mode === 'cash' ? { ...p, change: Math.max(0, p.cashGiven - total) } : p,
    flags: { oversold: false, promoMismatch: false },
    ...(draft.saleSource ? { saleSource: draft.saleSource } : {}),
    promotions: [],
    ...(draft.policyRefs?.length ? { policyRefs: draft.policyRefs } : {}),
    ...(giftTaxWarnings.length ? { giftTaxWarnings } : {}),
    mirror: { status: 'pending' },
  }
}
