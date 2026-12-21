// [2026-12-18 Võ Hoàng] NT-BH-133: chương trình khuyến mại bắt buộc thông tin khách (BH18 "Bắt buộc nhập thông tin khách hàng") — máy bán chặn
// thanh toán khi khách của hoá đơn thiếu trường chương trình yêu cầu (hoặc là Khách lẻ); máy chủ kiểm lại khi nhận đơn (đóng góp)
import type { CartCustomer } from '@/features/cart/cartLogic'

export type KhachField = 'phone' | 'name' | 'address' | 'taxCode' | 'email' | 'birthday'

export const KHACH_LABEL: Record<KhachField, string> = {
  phone: 'SĐT', name: 'Tên khách', address: 'Địa chỉ', taxCode: 'MST', email: 'Email', birthday: 'Ngày sinh',
}

const isField = (x: string): x is KhachField => x in KHACH_LABEL

export type KhachThieu = { key: string; missing: KhachField[] }

/** Chương trình đang áp còn thiếu trường khách nào. Không có khách = Khách lẻ (thiếu mọi trường bắt buộc). */
export function khachThieuCtkm(customer: CartCustomer | undefined, applied: readonly { key: string; requireCustomer?: readonly string[] }[] | undefined): KhachThieu[] {
  const out: KhachThieu[] = []
  for (const a of applied ?? []) {
    const req = [...new Set((a.requireCustomer ?? []).filter(isField))]
    const missing = req.filter((f) => !String(customer?.[f] ?? '').trim())
    if (missing.length) out.push({ key: a.key, missing })
  }
  return out
}

/** Trường bắt buộc của một chương trình, dạng chữ cho thu ngân ("SĐT, MST"). */
export function khachBatBuocText(requireCustomer: readonly string[] | undefined): string {
  return (requireCustomer ?? []).filter(isField).map((f) => KHACH_LABEL[f]).join(', ')
}

export function khachThieuMessage(items: readonly KhachThieu[]): string {
  return `Chương trình yêu cầu đủ thông tin khách: ${items.map((x) => `${x.key} cần ${x.missing.map((f) => KHACH_LABEL[f]).join(', ')}`).join('; ')}. Chọn hoặc bổ sung khách (F4) rồi thanh toán lại.`
}
