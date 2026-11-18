import { describe, expect, it, vi } from 'vitest'
import type { Customer } from '@/api/types'
import type { CartCustomer } from '@/features/cart/cartLogic'
import { sellNext, type SellNextDeps } from './sellNext'

const profile: Customer = { id: 'kh-1', name: 'Nguyễn Thị Hoà', phone: '0909123456', address: '', taxCode: '0101234567', email: '', orderCount: 3, birthday: '1990-01-02', memberLevel: 'VIP' }

function deps(over: Partial<SellNextDeps> = {}) {
  const set: CartCustomer[] = []
  const d = {
    lookup: vi.fn(async () => profile as Customer | null),
    locked: vi.fn(() => false),
    setCustomer: vi.fn((c: CartCustomer) => void set.push(c)),
    activateSales: vi.fn(),
    ...over,
  }
  return { d, set }
}

describe('Bán tiếp: gắn khách của đơn vào hoá đơn đang mở', () => {
  it('tra lại hồ sơ theo SĐT → gắn đủ hạng / sinh nhật / MST rồi về tab Bán hàng', async () => {
    const { d, set } = deps()
    const r = await sellNext({ id: 'kh-1', name: 'Hoà', phone: ' 0909123456 ' }, d)
    expect(d.lookup).toHaveBeenCalledWith('0909123456')
    expect(set).toEqual([{ id: 'kh-1', name: 'Nguyễn Thị Hoà', phone: '0909123456', taxCode: '0101234567', birthday: '1990-01-02', memberLevel: 'VIP' }])
    expect(d.activateSales).toHaveBeenCalledOnce()
    expect(r).toMatchObject({ ok: true, tone: 'success' })
  })

  it('không còn hồ sơ → dùng tạm tên + SĐT trên đơn (khách mới, không mã); tra lỗi mạng → vẫn gắn, báo cảnh báo', async () => {
    const a = deps({ lookup: vi.fn(async () => null) })
    expect(await sellNext({ name: 'Hoà', phone: '0909123456' }, a.d)).toMatchObject({ ok: true, tone: 'info' })
    expect(a.set).toEqual([{ name: 'Hoà', phone: '0909123456' }])
    const b = deps({ lookup: vi.fn(async () => Promise.reject(new Error('mạng'))) })
    expect(await sellNext({ id: 'kh-9', name: '', phone: '0909123456' }, b.d)).toMatchObject({ ok: true, tone: 'warning' })
    expect(b.set).toEqual([{ id: 'kh-9', name: '0909123456', phone: '0909123456' }])
    expect(b.d.activateSales).toHaveBeenCalledOnce()
  })

  it('đơn khách lẻ (không SĐT) hoặc hoá đơn đang thanh toán dở → không gắn, không chuyển tab', async () => {
    const a = deps()
    expect(await sellNext({ name: 'Khách lẻ', phone: '' }, a.d)).toMatchObject({ ok: false })
    expect(a.d.lookup).not.toHaveBeenCalled()
    const b = deps({ locked: vi.fn(() => true) })
    expect(await sellNext({ name: 'Hoà', phone: '0909123456' }, b.d)).toMatchObject({ ok: false, tone: 'error' })
    // Vào thanh toán trong lúc đang tra hồ sơ
    let n = 0
    const c = deps({ locked: vi.fn(() => n++ > 0) })
    expect(await sellNext({ name: 'Hoà', phone: '0909123456' }, c.d)).toMatchObject({ ok: false })
    for (const x of [a, b, c]) {
      expect(x.set).toEqual([])
      expect(x.d.activateSales).not.toHaveBeenCalled()
    }
  })
})
