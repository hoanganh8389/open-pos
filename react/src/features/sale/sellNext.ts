import type { Customer } from '@/api/types'
import type { CartCustomer } from '@/features/cart/cartLogic'

// "Bán tiếp" (POS cũ: pos-orders.php renderSellNextCell → applySellNextCustomer ở pos-customer.js): nạp khách của đơn vào hoá
// đơn đang mở rồi quay về tab Bán hàng. Tra lại hồ sơ theo SĐT (hạng, sinh nhật, MST cho khuyến mãi); không có hồ sơ / không
// tra được thì dùng tạm tên + SĐT trên đơn. Đơn khách lẻ (không SĐT) không có nút. Hoá đơn đang thanh toán dở thì không đổi khách.

export type SellNextSource = { id?: string; name: string; phone: string }
export type SellNextResult = { ok: boolean; tone: 'success' | 'info' | 'warning' | 'error'; message: string }
export type SellNextDeps = {
  lookup: (phone: string) => Promise<Customer | null>
  locked: () => boolean
  setCustomer: (c: CartCustomer) => void
  activateSales: () => void
}

const LOCKED: SellNextResult = { ok: false, tone: 'error', message: 'Hoá đơn đang thanh toán dở, chưa đổi khách được.' }

export function toCartCustomer(c: Customer): CartCustomer {
  return { id: c.id, name: c.name, phone: c.phone, ...(c.taxCode ? { taxCode: c.taxCode } : {}), birthday: c.birthday ?? null, memberLevel: c.memberLevel ?? null }
}

export async function sellNext(src: SellNextSource, deps: SellNextDeps): Promise<SellNextResult> {
  const phone = src.phone.trim()
  const name = src.name.trim() || phone
  if (!phone) return { ok: false, tone: 'info', message: 'Đơn này là khách lẻ, không có số để nạp.' }
  if (deps.locked()) return LOCKED
  let customer: CartCustomer
  let result: SellNextResult
  try {
    const hit = await deps.lookup(phone)
    if (hit) {
      customer = toCartCustomer(hit)
      result = { ok: true, tone: 'success', message: `Đã chọn khách ${hit.name || phone}` }
    } else {
      customer = { name, phone }
      result = { ok: true, tone: 'info', message: `Chưa có hồ sơ cho ${phone}, đang để tạm tên trên đơn.` }
    }
  } catch {
    customer = src.id ? { id: src.id, name, phone } : { name, phone }
    result = { ok: true, tone: 'warning', message: 'Không tra được hồ sơ khách, đang dùng tạm SĐT và tên.' }
  }
  // Trong lúc tra mạng hoá đơn vừa vào thanh toán thì thôi.
  if (deps.locked()) return LOCKED
  deps.setCustomer(customer)
  deps.activateSales()
  return result
}
