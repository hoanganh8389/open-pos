// [2026-12-10 Võ Hoàng] NGHIEM-THU — NT-BH-109: Ra đơn từ đơn online chờ — dựng phần điền sẵn cho hoá đơn (hàm thuần) (đóng góp)
import type { Bootstrap, Product } from '@/api/types'
import type { OnlineOrder } from '@/api/hooks/online'
import { toCartProduct, type OnlineFill } from '@/features/cart/cartLogic'

export const ONLINE_STATUS_LABEL = { new: 'Đang chờ', done: 'Đã ra đơn', cancelled: 'Đã huỷ (bom)' } as const

/** Tạm tính theo giá bot báo (chỉ để xem; bán theo bảng giá cửa hàng). */
export const onlineSubtotal = (o: Pick<OnlineOrder, 'lines'>) => o.lines.reduce((s, l) => s + l.qty * l.price, 0)

export type OnlineFillResult = { fill: OnlineFill; missing: string[] }

/**
 * Đơn chờ → phần điền sẵn cho hoá đơn: hàng theo danh mục máy bán (mã không có trong danh mục → `missing`), khách (SĐT + tên), giao khi có
 * địa chỉ (phí ship chỉ giữ khi kế toán đã khai mã dịch vụ phí ship — chưa khai thì `feeDropped`), kênh = nguồn nếu có trong DM Kênh bán.
 */
export function onlineFill(o: OnlineOrder, products: readonly Product[], boot: Bootstrap | undefined): OnlineFillResult {
  const bySku = new Map(products.map((p) => [p.sku, p]))
  const missing: string[] = []
  const lines: OnlineFill['lines'] = []
  for (const l of o.lines) {
    const product = bySku.get(l.sku)
    if (!product) missing.push(l.sku)
    else lines.push({ product: toCartProduct(product), ...(l.unitName ? { unitName: l.unitName } : {}), qty: l.qty })
  }
  const name = o.customerName.trim() || 'Khách online'
  const source = (boot?.saleSources ?? []).find((s) => s.code.toUpperCase() === o.source.toUpperCase())
  return {
    fill: {
      onlineOrderId: o.id, lines, customer: { name, phone: o.phone },
      ...(source ? { saleSource: source.code } : {}),
      note: [`Đơn online ${o.code}`, o.note.trim()].filter(Boolean).join(' · '),
    },
    missing,
  }
}
