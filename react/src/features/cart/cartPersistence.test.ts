import 'fake-indexeddb/auto'
import { afterEach, beforeEach, describe, expect, it } from 'vitest'
import { PosDb } from '@/infrastructure/posDb'
import { addProduct, closeTab, initialCart, newTab, TAB_TTL_MS, type CartProduct, type CartState, type InvoiceTab } from './cartLogic'
import { autoSave, loadCart, saveCartDiff } from './cartPersistence'

const NOW = Date.UTC(2026, 9, 30, 2, 0, 0)
const biomil: CartProduct = { id: '237', sku: '100021001', name: 'Biomil Plus 1 400g', unitName: 'Lon', price: 325000, taxRate: 8, units: [{ unit: 'Lon', ratio: 1, price: 325000, isDefault: true }] }
let db: PosDb

beforeEach(() => {
  db = new PosDb(`test-${Math.random()}`)
})
afterEach(async () => {
  await db.delete()
})

describe('lưu giỏ xuống IndexedDB', () => {
  it('máy mới chưa có gì → một tab trống', async () => {
    const s = await loadCart(db, NOW)
    expect(s.tabs).toHaveLength(1)
    expect(s.tabs[0]!.lines).toEqual([])
  })

  it('lưu rồi nạp lại ra đúng các tab, đúng tab đang mở', async () => {
    let s = addProduct(initialCart(NOW), biomil, NOW, 3)
    s = newTab(s, NOW)
    await saveCartDiff(db, null, s)
    const loaded = await loadCart(db, NOW + 1000)
    expect(loaded).toEqual(s)
  })

  it('chỉ ghi tab đổi, xoá tab đã đóng', async () => {
    const a = newTab(addProduct(initialCart(NOW), biomil, NOW), NOW)
    await saveCartDiff(db, null, a)
    const b = closeTab(a, a.tabs[0]!.id, NOW)
    await saveCartDiff(db, a, b)
    expect((await db.cartTable<InvoiceTab>().toArray()).map((t) => t.no)).toEqual([2])
  })

  it('tab quá 8 giờ bị bỏ khi nạp và xoá khỏi DB', async () => {
    const s = newTab(addProduct(initialCart(NOW), biomil, NOW), NOW + TAB_TTL_MS)
    await saveCartDiff(db, null, s)
    const loaded = await loadCart(db, NOW + TAB_TTL_MS + 1)
    expect(loaded.tabs.map((t) => t.no)).toEqual([2])
    expect(await db.cartTable().count()).toBe(1)
  })

  it('flush ghi ngay, không đợi khoảng gom (bước thanh toán không được mất)', async () => {
    const listeners: ((s: CartState) => void)[] = []
    const start = initialCart(NOW)
    const saver = autoSave(db, start, (l) => (listeners.push(l), () => {}), (e) => {
      throw e
    })
    const s = addProduct(start, biomil, NOW)
    listeners.forEach((l) => l(s))
    await saver.flush() // không chờ 300ms
    expect((await loadCart(db, NOW)).tabs[0]!.lines).toHaveLength(1)
    await saver.stop()
  })

  it('tự lưu: gom nhiều thay đổi liên tiếp, dừng thì ghi nốt', async () => {
    const listeners: ((s: CartState) => void)[] = []
    const start = initialCart(NOW)
    const { stop } = autoSave(db, start, (l) => (listeners.push(l), () => {}), (e) => {
      throw e
    })
    let s = start
    for (let i = 0; i < 5; i++) {
      s = addProduct(s, biomil, NOW + i)
      listeners.forEach((l) => l(s))
    }
    await stop()
    const loaded = await loadCart(db, NOW + 10)
    expect(loaded.tabs[0]!.lines[0]!.qty).toBe(5)
  })
})
