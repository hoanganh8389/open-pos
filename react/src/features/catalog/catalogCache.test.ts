import 'fake-indexeddb/auto'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import type { CatalogSnapshot, Product } from '@/api/types'
import { PosDb } from '@/infrastructure/posDb'
import { ApiError } from '@/api/client'
import { invalidateStoredCatalog, loadCatalog, readCatalog } from './catalogCache'

const p = (sku: string): Product => ({ id: sku, sku, name: sku, unitName: 'Hộp', price: 1000, taxRate: 8, groupCode: '', barcode: sku, variant: 'normal' as const, sendTax: true })
const snap = (version: string, skus: string[]): CatalogSnapshot => ({ version, cursor: version, items: skus.map(p) })
const offline = () => Promise.reject(new Error('mất mạng'))
const scope = JSON.stringify([12, 'SHOP-A'])
let db: PosDb

beforeEach(() => {
  db = new PosDb(`catalog-${Math.random()}`)
})
afterEach(async () => {
  await db.delete()
})

describe('danh mục lưu trên máy', () => {
  it('lần đầu: tải từ server rồi lưu lại', async () => {
    const r = await loadCatalog(db, scope, 'v1', () => Promise.resolve(snap('v1', ['A', 'B'])), () => 1000)
    expect(r.source).toBe('network')
    expect((await readCatalog(db, scope))?.items).toHaveLength(2)
    expect((await readCatalog(db, scope))?.savedAt).toBe(1000)
  })

  it('cùng phiên bản: dùng bản lưu, không gọi server', async () => {
    await loadCatalog(db, scope, 'v1', () => Promise.resolve(snap('v1', ['A'])))
    const fetch = vi.fn(() => Promise.resolve(snap('v1', ['A'])))
    const r = await loadCatalog(db, scope, 'v1', fetch)
    expect(r.source).toBe('cache')
    expect(fetch).not.toHaveBeenCalled()
  })

  it('cùng phiên bản: ghi lại giờ đồng bộ (lần cuối khớp máy chủ), mất mạng thì giữ giờ đó', async () => {
    await loadCatalog(db, scope, 'v1', () => Promise.resolve(snap('v1', ['A'])), () => 1000)
    const r = await loadCatalog(db, scope, 'v1', offline, () => 5000)
    expect(r.savedAt).toBe(5000)
    expect((await readCatalog(db, scope))?.savedAt).toBe(5000)
    expect((await loadCatalog(db, scope, undefined, offline, () => 9000)).savedAt).toBe(5000)
  })

  it('bản lưu trước khi có ô Gửi lên thuế: tải lại dù cùng phiên bản; mất mạng thì dùng tạm', async () => {
    const old = { ...snap('v1', ['A']), items: [{ id: 'A', sku: 'A', name: 'A', unitName: 'Hộp', price: 1000, taxRate: 8, groupCode: '', barcode: 'A' }] }
    await db.kv.put({ key: 'catalog.snapshot:v2:' + scope, value: { ...old, savedAt: 1 } })
    expect((await loadCatalog(db, scope, 'v1', offline)).source).toBe('stale')
    const r = await loadCatalog(db, scope, 'v1', () => Promise.resolve(snap('v1', ['A'])))
    expect(r.source).toBe('network')
    expect(r.items[0]).toMatchObject({ variant: 'normal', sendTax: true })
  })

  it('chưa biết phiên bản (bootstrap chưa có / mất mạng) mà có bản lưu: dùng luôn', async () => {
    await loadCatalog(db, scope, 'v1', () => Promise.resolve(snap('v1', ['A'])))
    const r = await loadCatalog(db, scope, undefined, offline)
    expect(r.source).toBe('cache')
  })

  it('phiên bản mới: tải lại và ghi đè bản lưu', async () => {
    await loadCatalog(db, scope, 'v1', () => Promise.resolve(snap('v1', ['A'])))
    const r = await loadCatalog(db, scope, 'v2', () => Promise.resolve(snap('v2', ['A', 'B', 'C'])))
    expect(r.source).toBe('network')
    expect((await readCatalog(db, scope))?.version).toBe('v2')
  })

  it('phiên bản mới nhưng không tải được: dùng bản cũ, báo stale', async () => {
    await loadCatalog(db, scope, 'v1', () => Promise.resolve(snap('v1', ['A'])))
    const r = await loadCatalog(db, scope, 'v2', offline)
    expect(r.source).toBe('stale')
    expect(r.version).toBe('v1')
  })

  it('không có bản lưu và không tải được: báo lỗi', async () => {
    await expect(loadCatalog(db, scope, 'v1', offline)).rejects.toThrow('mất mạng')
  })

  it('never uses another branch price or an unscoped legacy snapshot', async () => {
    const other = JSON.stringify([12, 'SHOP-B'])
    const price = (value: number): CatalogSnapshot => ({ ...snap('v1', ['A']), items: [{ ...p('A'), price: value }] })
    await db.kv.put({ key: 'catalog.snapshot', value: { ...price(999), savedAt: 1 } })
    await expect(loadCatalog(db, other, 'v1', offline)).rejects.toThrow()
    await loadCatalog(db, scope, 'v1', async () => price(1000))
    await loadCatalog(db, other, 'v1', async () => price(2400))
    await invalidateStoredCatalog(db, scope)
    expect((await loadCatalog(db, other, 'v1', offline)).items[0]?.price).toBe(2400)
    expect((await loadCatalog(db, scope, 'v1', offline)).source).toBe('stale')
    expect((await readCatalog(db, scope))?.items[0]?.price).toBe(1000)
  })

  it('does not replace a cached price after the request was cancelled', async () => {
    await loadCatalog(db, scope, 'v1', async () => snap('v1', ['A']))
    const controller = new AbortController()
    await expect(loadCatalog(db, scope, 'v2', async () => {
      controller.abort()
      return snap('v2', ['B'])
    }, Date.now, controller.signal)).rejects.toThrow()
    expect((await readCatalog(db, scope))?.version).toBe('v1')
  })

  // [2026-12-23] G1: kế toán gửi danh mục sai → giữ bản tốt gần nhất, không ghi IndexedDB, báo lý do cho màn bán.
  it('G1: bản mới bị lớp kiểm từ chối → dùng bản lưu (stale + mã), không ghi đè', async () => {
    await loadCatalog(db, scope, 'v1', () => Promise.resolve(snap('v1', ['A', 'B'])), () => 1000)
    const bad = () => Promise.reject(new ApiError(502, { code: 'POS-API-IMPLAUSIBLE', message: '' }, 'trace-1'))
    const r = await loadCatalog(db, scope, 'v2', bad, () => 5000)
    expect(r).toMatchObject({ source: 'stale', rejected: 'POS-API-IMPLAUSIBLE', version: 'v1', savedAt: 1000 })
    expect(await readCatalog(db, scope)).toMatchObject({ version: 'v1', savedAt: 1000 })
    expect((await readCatalog(db, scope))?.items).toHaveLength(2)
  })

  it('G1: mất mạng thường không gắn mã từ chối', async () => {
    await loadCatalog(db, scope, 'v1', () => Promise.resolve(snap('v1', ['A'])))
    expect((await loadCatalog(db, scope, 'v2', offline)).rejected).toBeUndefined()
  })

  it('G1: đang có hàng mà kế toán trả danh mục rỗng → giữ bản lưu, không ghi đè', async () => {
    await loadCatalog(db, scope, 'v1', () => Promise.resolve(snap('v1', ['A'])), () => 1000)
    const r = await loadCatalog(db, scope, 'v2', () => Promise.resolve(snap('v2', [])), () => 5000)
    expect(r).toMatchObject({ source: 'stale', rejected: 'POS-API-IMPLAUSIBLE', version: 'v1' })
    expect((await readCatalog(db, scope))?.items).toHaveLength(1)
  })

  it('G1: máy chưa có bản lưu thì danh mục rỗng vẫn nhận (shop mới)', async () => {
    const r = await loadCatalog(db, scope, 'v1', () => Promise.resolve(snap('v1', [])))
    expect(r.source).toBe('network')
  })
})
