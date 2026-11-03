import type { ReturnableLine } from '@/api/types'

// Tiền hoàn của một dòng — máy xem trước và server (fake / module pos) tính chung một hàm để hai bên ra cùng số.
// Theo tỉ lệ số lượng trên số khách ĐÃ TRẢ cho dòng (sau giảm giá, gồm thuế); hoàn nốt phần còn lại thì trả đúng số
// tiền còn lại, để tổng các lần hoàn không lệch 1đ so với tiền đã thu. Luật thu hồi quà / giảm giá khi hoàn một phần
// đơn có khuyến mãi: chờ phòng kế toán (câu G1).
export function refundFor(l: Pick<ReturnableLine, 'soldQty' | 'returnedQty' | 'lineTotal' | 'refundedAmount'>, qty: number): number {
  if (!(qty > 0)) return 0
  if (l.returnedQty + qty >= l.soldQty) return l.lineTotal - l.refundedAmount
  return Math.round((l.lineTotal * qty) / l.soldQty)
}
