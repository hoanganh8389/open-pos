import 'fake-indexeddb/auto'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import type { CatalogSnapshot, Product } from '@/api/types'
import { PosDb } from '@/core/db'
import { loadCatalog, readCatalog } from './catalogCache'

const p = (sku: string): Product => ({ id: sku, sku, name: sku, unitName: 'Hộp', price: 1000, taxRate: 8, groupCode: '', barcode: sku, variant: 'normal' as const, sendTax: true })
const snap = (version: string, skus: string[]): CatalogSnapshot => ({ version, cursor: version, items: skus.map(p) })
const offline = () => Promise.reject(new Error('mất mạng'))
let db: PosDb

beforeEach(() => {
  db = new PosDb(`catalog-${Math.random()}`)
})
afterEach(async () => {
  await db.delete()
})

describe('danh mục lưu trên máy', () => {
  it('lần đầu: tải từ server rồi lưu lại', async () => {
    const r = await loadCatalog(db, 'v1', () => Promise.resolve(snap('v1', ['A', 'B'])), () => 1000)
    expect(r.source).toBe('network')
    expect((await readCatalog(db))?.items).toHaveLength(2)
    expect((await readCatalog(db))?.savedAt).toBe(1000)
  })

  it('cùng phiên bản: dùng bản lưu, không gọi server', async () => {
    await loadCatalog(db, 'v1', () => Promise.resolve(snap('v1', ['A'])))
    const fetch = vi.fn(() => Promise.resolve(snap('v1', ['A'])))
    const r = await loadCatalog(db, 'v1', fetch)
    expect(r.source).toBe('cache')
    expect(fetch).not.toHaveBeenCalled()
  })

  it('cùng phiên bản: ghi lại giờ đồng bộ (lần cuối khớp máy chủ), mất mạng thì giữ giờ đó', async () => {
    await loadCatalog(db, 'v1', () => Promise.resolve(snap('v1', ['A'])), () => 1000)
    const r = await loadCatalog(db, 'v1', offline, () => 5000)
    expect(r.savedAt).toBe(5000)
    expect((await readCatalog(db))?.savedAt).toBe(5000)
    expect((await loadCatalog(db, undefined, offline, () => 9000)).savedAt).toBe(5000)
  })

  it('bản lưu trước khi có ô Gửi lên thuế: tải lại dù cùng phiên bản; mất mạng thì dùng tạm', async () => {
    const old = { ...snap('v1', ['A']), items: [{ id: 'A', sku: 'A', name: 'A', unitName: 'Hộp', price: 1000, taxRate: 8, groupCode: '', barcode: 'A' }] }
    await db.kv.put({ key: 'catalog.snapshot', value: { ...old, savedAt: 1 } })
    expect((await loadCatalog(db, 'v1', offline)).source).toBe('stale')
    const r = await loadCatalog(db, 'v1', () => Promise.resolve(snap('v1', ['A'])))
    expect(r.source).toBe('network')
    expect(r.items[0]).toMatchObject({ variant: 'normal', sendTax: true })
  })

  it('chưa biết phiên bản (bootstrap chưa có / mất mạng) mà có bản lưu: dùng luôn', async () => {
    await loadCatalog(db, 'v1', () => Promise.resolve(snap('v1', ['A'])))
    const r = await loadCatalog(db, undefined, offline)
    expect(r.source).toBe('cache')
  })

  it('phiên bản mới: tải lại và ghi đè bản lưu', async () => {
    await loadCatalog(db, 'v1', () => Promise.resolve(snap('v1', ['A'])))
    const r = await loadCatalog(db, 'v2', () => Promise.resolve(snap('v2', ['A', 'B', 'C'])))
    expect(r.source).toBe('network')
    expect((await readCatalog(db))?.version).toBe('v2')
  })

  it('phiên bản mới nhưng không tải được: dùng bản cũ, báo stale', async () => {
    await loadCatalog(db, 'v1', () => Promise.resolve(snap('v1', ['A'])))
    const r = await loadCatalog(db, 'v2', offline)
    expect(r.source).toBe('stale')
    expect(r.version).toBe('v1')
  })

  it('không có bản lưu và không tải được: báo lỗi', async () => {
    await expect(loadCatalog(db, 'v1', offline)).rejects.toThrow('mất mạng')
  })
})
