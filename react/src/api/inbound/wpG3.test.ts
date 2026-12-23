// [2026-12-23 Nguyễn Văn Thủy] G3 — phản hồi API đọc ở WP (tgs-pos/v1/pos/*) qua được chính lớp kiểm G1 của máy bán (đóng góp)
import { describe, expect, it } from 'vitest'
import { inspectInbound, type InboundContext } from './guard'
import bootstrap from './__fixtures__/wp-g3/bootstrap.json'
import snapshot from './__fixtures__/wp-g3/catalog-snapshot.json'
import search from './__fixtures__/wp-g3/catalog-search.json'
import stock from './__fixtures__/wp-g3/stock.json'
import customers from './__fixtures__/wp-g3/customers.json'

// Tệp mẫu = `data` mà tests/test-doc-lap-rest.php nhận từ WP tạm (site shop2, mã chi nhánh TEST02) — cùng khuôn { ok, data } của kế toán.
// WP trả cùng đường sau tiền tố (/tgs-pos/v1 + /pos/…) nên dùng đúng mẫu endpoint G1 của kế toán.
const BR = 'TEST02'
const ctx = (path: string, extra: Partial<InboundContext> = {}): InboundContext => ({ method: 'GET', path, branch: BR, ...extra })
const clone = <T>(v: T): T => JSON.parse(JSON.stringify(v)) as T

describe('G3: phản hồi WP qua khuôn G1 (inspectInbound)', () => {
  it.each([
    ['pos.bootstrap', ctx('/pos/bootstrap', { query: { branch: BR } }), bootstrap],
    ['pos.catalog.snapshot', ctx('/pos/catalog/snapshot'), snapshot],
    ['pos.catalog.search', ctx('/pos/catalog/search', { query: { q: 'Kirin 1500' } }), search],
    ['pos.stock (có tồn âm)', ctx('/pos/stock', { query: { skus: stock.map((r) => r.sku).join(',') } }), stock],
    ['pos.customers.search', ctx('/pos/customers', { query: { q: '0912' } }), customers],
  ])('%s → dùng được (null)', (_id, c, data) => {
    expect(inspectInbound(c, data)).toBeNull()
  })

  it('mẫu có đủ ca: nhiều ĐVT, Nội bộ không gửi thuế, giá trống, thuế 8 / chưa khai', () => {
    const items = snapshot.items
    expect(items).toHaveLength(8) // 6 mã chép từ kế toán + mã HSD (G3T-CHILD) và mã Z (G3T-CHILDZ) có mã cha — như kế toán, không lọc mã con
    expect(items.some((p) => p.sku === 'G3T-CHILDZ' && p.variant === 'internal')).toBe(true)
    expect(items.some((p) => p.units.length > 1)).toBe(true)
    expect(items.some((p) => p.variant === 'internal' && p.sendTax === false && p.units.length === 0)).toBe(true)
    expect(items.some((p) => p.units.some((u) => u.price === null))).toBe(true)
    expect(new Set(items.map((p) => p.taxRate))).toEqual(new Set([8, null]))
    expect(bootstrap.reservedCodes.sale).toEqual([])
  })

  it('chốt 23/12: hình thức TT từ bảng cũ (nguồn legacy), có Tiền mặt TM, bỏ ghi nợ; bootstrap theo cài đặt (bắt buộc ca → openShift null) vẫn qua G1', () => {
    expect(bootstrap.sources).toMatchObject({ payment: 'legacy', setting: 'default', catalog: 'bridge' })
    const codes = bootstrap.paymentMethods.map((m) => m.code)
    expect(codes).toContain('TM')
    expect(bootstrap.paymentMethods.every((m) => m.kind !== 'credit' && m.kind !== 'offset')).toBe(true)
    expect(bootstrap.paymentMethods.filter((m) => m.code !== 'TM').every((m) => m.code.startsWith('WP-PM-') && m.accountingCode === '')).toBe(true)
    const set = { ...clone(bootstrap), requireOpenShift: true, openShift: null, returnPolicy: { days: 5, crossShop: 'same_tax_code' }, warehouses: { sale: '', gift: 'KKM01', giftIssue: null } }
    expect(inspectInbound(ctx('/pos/bootstrap', { query: { branch: BR } }), set)).toBeNull()
  })

  it('lớp kiểm vẫn chặn khi WP trả dữ liệu hỏng (thuế 37 %, giá âm, trùng mã, chi nhánh khác, mã không hỏi)', () => {
    const bad = clone(snapshot)
    bad.items[0]!.taxRate = 37
    expect(inspectInbound(ctx('/pos/catalog/snapshot'), bad)?.code).toBe('POS-API-IMPLAUSIBLE')
    const neg = clone(snapshot)
    neg.items[0]!.price = -1
    expect(inspectInbound(ctx('/pos/catalog/snapshot'), neg)?.code).toBe('POS-API-IMPLAUSIBLE')
    const dup = clone(snapshot)
    dup.items.push(clone(dup.items[0]!))
    expect(inspectInbound(ctx('/pos/catalog/snapshot'), dup)?.issues.map((i) => i.rule)).toContain('duplicate-sku')
    expect(inspectInbound(ctx('/pos/bootstrap', { query: { branch: 'CN99' } }), bootstrap)?.issues.map((i) => i.rule)).toContain('foreign-branch')
    expect(inspectInbound(ctx('/pos/stock', { query: { skus: 'KHAC' } }), stock)?.issues.map((i) => i.rule)).toContain('sku-not-requested')
  })
})
