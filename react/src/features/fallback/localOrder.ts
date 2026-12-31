import { lineAmounts } from '@tgs/pos-core'
import type { ManualDiscount, Order, OrderDraft, OrderLine } from '@/api/types'
import type { PricedTab } from '@/features/promotions/pricing'
import { splitZBill, zBillCode } from '@/core/zBill'
import { giftTaxOffenders } from '@/core/giftTax'

// Chế độ dự phòng (D4; docs 16 §3): API kế toán chết thì máy tự dựng đơn từ hoá đơn đã tính (cùng hàm tiền / thuế với
// server, pos-core lineAmounts) để in bill, gửi về WP (local_ledger tạm) và phát hành hoá đơn trong ngày. Khi kế toán
// sống lại, đơn gốc (draft + offlineCreatedAt, cùng id) được gửi lên; server tính lại và bản sao chính thức thay bản
// tạm. Khuyến mãi tách theo từng chương trình không dựng lại ở đây (tiền giảm vẫn đúng từng dòng).

// [2026-12-01 01:10 PM Võ Hoàng] NT-BH-077 (L2): đơn tạm dựng TỪ ĐƠN ĐÃ GỬI (đóng băng) — giá, số lượng, tiền giảm, dòng quà lấy ở
// `draft.lines`; bảng tính (`priced`, nên là bản lưu lúc bấm thanh toán) chỉ cho tên / thuế suất / Gửi lên thuế. Trước: tiền lấy từ bảng tính
// hiện tại → khuyến mại đã mất lúc mất mạng thì bill / sổ website / hoá đơn khác tiền đã thu (báo cáo 109 L2). `customer`: khách đang chọn
// ở ô khách — bill in tên / SĐT khách thành viên (đơn chỉ mang mã khách).
export function buildLocalOrder(draft: OrderDraft, priced: PricedTab, now = new Date(), customer?: { name: string; phone: string }): Order {
  const meta = new Map(priced.lines.map((l) => [l.lineId, l]))
  const bySku = new Map(priced.lines.map((l) => [l.sku, l]))
  const lines: OrderLine[] = draft.lines
    .filter((d) => d.unitQty > 0)
    .map((d) => {
      const m = meta.get(d.lineId) ?? bySku.get(d.sku)
      const gift = !!d.isGift
      const promo = d.manualDiscount ? 0 : (d.promoDiscount ?? 0)
      const discount: ManualDiscount | undefined = d.manualDiscount ?? (promo > 0 ? { kind: 'amount', value: promo } : undefined)
      const taxRate = m?.taxRate ?? 0
      const a = gift ? { net: 0, tax: 0, gross: 0 } : lineAmounts({ unitPrice: d.clientUnitPrice, qty: d.unitQty, ...(discount ? { manualDiscount: discount } : {}), taxRate })
      return {
        lineId: d.lineId,
        productId: d.productId || m?.productId || '',
        sku: d.sku,
        unitName: d.unitName,
        unitQty: d.unitQty,
        clientUnitPrice: gift ? 0 : d.clientUnitPrice,
        ...(d.manualDiscount ? { manualDiscount: d.manualDiscount } : {}),
        ...(gift ? { isGift: true, ...(d.giftKey ? { giftKey: d.giftKey } : {}), ...(d.promotionId ? { promotionId: d.promotionId } : {}) } : {}),
        ...(d.policyRef ? { policyRef: d.policyRef } : {}),
        // NT-BH-144: bộ combo giá cố định của dòng — bill đơn dự phòng in "Combo <tên> × n" như đơn máy chủ trả.
        ...(d.combo?.length ? { combo: d.combo } : {}),
        name: m?.name ?? d.sku,
        unitRatio: (d as { unitRatio?: number }).unitRatio ?? m?.unitRatio ?? 1,
        unitPrice: gift ? 0 : d.clientUnitPrice,
        taxRate,
        amount: a.net,
        taxAmount: a.tax,
        promoDiscount: promo,
        promotions: [],
        // [2026-12-12 Võ Hoàng] NT-BH-121: quà Z theo chương trình không lên hoá đơn → tách sang bill Z như máy chủ (đóng góp)
        sendTax: (d as { zBill?: boolean }).zBill ? false : (m?.sendTax ?? true),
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
    customer: 'partnerId' in draft.customer ? { id: draft.customer.partnerId, name: customer?.name ?? '', phone: customer?.phone ?? '' } : 'phone' in draft.customer ? { id: '', name: draft.customer.name ?? '', phone: draft.customer.phone } : { id: '', name: 'Khách lẻ', phone: '' },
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
