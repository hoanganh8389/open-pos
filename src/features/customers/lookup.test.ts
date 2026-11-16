import { describe, expect, it } from 'vitest'
import type { Customer, Order } from '@/api/types'
import { ALL_SHOPS, lookupStats, notFoundMessage, ordersOfShop, parseLookupQuery, shopsOf } from './lookup'

const home = { code: '001', name: 'Shop Hà Đông' }
const customer: Customer = { id: '0909123456', name: 'Nguyễn Thị Hoà', phone: '0909123456', address: '', taxCode: '', email: '', orderCount: 0, lastOrderAt: '2026-01-01T00:00:00Z' }
const order = (id: string, createdAt: string, total: number, extra: Partial<Order> = {}) =>
  ({ id, code: id, status: 'completed', createdAt, total, lines: [{ unitQty: 2 }], ...extra }) as unknown as Order

const orders = [
  order('a', '2026-11-10T03:00:00Z', 100000),
  order('b', '2026-11-15T03:00:00Z', 300000, { branch: { code: '002', name: 'Shop Cầu Giấy', taxCode: '' } }),
  order('c', '2026-11-12T03:00:00Z', 50000, { status: 'cancelled' }),
]

describe('Tra cứu lịch sử toàn quốc', () => {
  it('ô tìm: số ≥ 3 chữ số theo đuôi số, tên ≥ 3 ký tự, còn lại báo luật', () => {
    expect(parseLookupQuery(' 9255 ')).toEqual({ kind: 'phone', q: '9255' })
    expect(parseLookupQuery('0909 123 456')).toEqual({ kind: 'phone', q: '0909123456' })
    expect(parseLookupQuery('nguyen van')).toEqual({ kind: 'name', q: 'nguyen van' })
    expect(parseLookupQuery('12').kind).toBe('invalid')
    expect(parseLookupQuery('ab').kind).toBe('invalid')
    expect(parseLookupQuery('').kind).toBe('invalid')
    expect(notFoundMessage({ kind: 'phone', q: '0000000000' })).toBe('Không có khách nào dùng SĐT 0000000000.')
    expect(notFoundMessage({ kind: 'phone', q: '925' })).toContain('chứa 925')
  })

  it('shop đã mua: đơn thiếu chi nhánh tính shop đang đứng; đơn huỷ không đếm, không cộng tiền; mới mua trước', () => {
    expect(shopsOf(orders, home)).toEqual([
      { code: '002', name: 'Shop Cầu Giấy', orders: 1, total: 300000, lastAt: '2026-11-15T03:00:00Z' },
      { code: '001', name: 'Shop Hà Đông', orders: 1, total: 100000, lastAt: '2026-11-12T03:00:00Z' },
    ])
    expect(lookupStats(orders, customer, home)).toEqual({ shopCount: 2, orderCount: 2, total: 400000, lastAt: '2026-11-15T03:00:00Z' })
    expect(lookupStats([], customer, home)).toMatchObject({ shopCount: 0, orderCount: 0, lastAt: '2026-01-01T00:00:00Z' })
  })

  it('chọn shop lọc bảng đơn; Tất cả shop giữ nguyên', () => {
    expect(ordersOfShop(orders, '002', home).map((o) => o.id)).toEqual(['b'])
    expect(ordersOfShop(orders, '001', home).map((o) => o.id)).toEqual(['a', 'c'])
    expect(ordersOfShop(orders, ALL_SHOPS, home)).toHaveLength(3)
  })
})
