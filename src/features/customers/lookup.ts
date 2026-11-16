import { foldVietnamese, isFullPhone, normalizePhone } from '@tgs/pos-core'
import type { Customer, Order } from '@/api/types'

// Logic màn Tra cứu lịch sử toàn quốc (POS cũ pos-customer-lookup.php + assets/js/pos-customer-lookup.js): gõ SĐT / tên →
// KHÁCH NÀO → MUA Ở SHOP NÀO → ĐƠN NÀO → ĐƠN GỒM GÌ. Đơn của khách lấy ở module pos (mọi chi nhánh), chia theo shop ngay trên máy.

export type LookupQuery = { kind: 'phone' | 'name'; q: string } | { kind: 'invalid'; message: string }

/**
 * Luật tìm như POS cũ: số thì gõ vài số cuối cũng được (khớp theo đuôi số, tối thiểu 3 số); tên gõ không dấu cũng ra, tối thiểu
 * 3 ký tự.
 */
export function parseLookupQuery(raw: string): LookupQuery {
  const s = raw.trim()
  if (!s) return { kind: 'invalid', message: 'Nhập số điện thoại hoặc tên khách rồi bấm Tra cứu.' }
  if (/^[\d\s.+-]+$/.test(s)) {
    const digits = normalizePhone(s)
    return digits.length >= 3 ? { kind: 'phone', q: digits } : { kind: 'invalid', message: 'Gõ ít nhất 3 số của SĐT.' }
  }
  return foldVietnamese(s).replace(/\s+/g, '').length >= 3 ? { kind: 'name', q: s } : { kind: 'invalid', message: 'Tên khách gõ tối thiểu 3 ký tự.' }
}

/** Câu báo khi không có khách nào khớp. */
export function notFoundMessage(q: Extract<LookupQuery, { q: string }>): string {
  if (q.kind === 'phone') return isFullPhone(q.q) ? `Không có khách nào dùng SĐT ${q.q}.` : `Không có khách nào có SĐT chứa ${q.q}.`
  return `Không có khách nào tên khớp "${q.q}".`
}

export type ShopSummary = { code: string; name: string; orders: number; total: number; lastAt: string }

export const ALL_SHOPS = ''
/** Đơn thiếu thông tin chi nhánh (fake / đơn cũ) coi là của shop đang đứng. */
export type HomeShop = { code: string; name: string }

export const shopOf = (o: Order, home: HomeShop): HomeShop => (o.branch?.code ? { code: o.branch.code, name: o.branch.name || o.branch.code } : home)

export const itemCount = (o: Order) => o.lines.reduce((s, l) => s + l.unitQty, 0)

/** Danh sách "Shop đã mua": số đơn (không tính đơn huỷ), tiền (đơn hoàn tất), lần mua gần nhất; mới nhất trước. */
export function shopsOf(orders: readonly Order[], home: HomeShop): ShopSummary[] {
  const map = new Map<string, ShopSummary>()
  for (const o of orders) {
    const shop = shopOf(o, home)
    const s = map.get(shop.code) ?? { ...shop, orders: 0, total: 0, lastAt: '' }
    if (o.status !== 'cancelled') s.orders += 1
    if (o.status === 'completed') s.total += o.total
    if (o.createdAt > s.lastAt) s.lastAt = o.createdAt
    map.set(shop.code, s)
  }
  return [...map.values()].sort((a, b) => b.lastAt.localeCompare(a.lastAt) || a.name.localeCompare(b.name, 'vi'))
}

/** Ô số của thẻ khách: Số shop, Số đơn, Tổng tiền, Mua gần nhất. */
export function lookupStats(orders: readonly Order[], customer: Customer, home: HomeShop) {
  const shops = shopsOf(orders, home)
  return {
    shopCount: shops.length,
    orderCount: shops.reduce((s, x) => s + x.orders, 0),
    total: shops.reduce((s, x) => s + x.total, 0),
    lastAt: shops[0]?.lastAt || customer.lastOrderAt || '',
  }
}

export function ordersOfShop(orders: readonly Order[], shop: string, home: HomeShop): Order[] {
  return shop === ALL_SHOPS ? [...orders] : orders.filter((o) => shopOf(o, home).code === shop)
}
