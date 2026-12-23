// [2026-12-23 Nguyễn Văn Thủy] G3 — test công cụ so dữ liệu WP / kế toán (đóng góp)
import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { compareCatalog, compareStock, toMarkdown, unwrap, REASONS } from './so-sanh-doc-lap.mjs'

const p = (sku, over = {}) => ({
  id: sku, sku, name: 'Sữa ' + sku, unitName: 'Hộp', price: 25000, taxRate: 8, groupCode: '', barcode: '', itemId: null, parentItemId: null,
  variant: 'normal', sendTax: true, units: [{ unit: 'Hộp', ratio: 1, price: 25000, isDefault: true }, { unit: 'Thùng', ratio: 48, price: 1200000, isDefault: false }], ...over,
})
const reasons = (r) => r.rows.map((x) => `${x.sku}:${x.field}:${x.reason}`)

test('bóc khuôn { ok, data } / { items } / mảng', () => {
  assert.deepEqual(unwrap({ ok: true, data: { items: [1] } }), [1])
  assert.deepEqual(unwrap({ items: [2] }), [2])
  assert.deepEqual(unwrap([3]), [3])
  assert.throws(() => unwrap({ x: 1 }))
})

test('trùng hết → 0 lệch', () => {
  const r = compareCatalog({ ok: true, data: { items: [p('A')] } }, { items: [p('A')] })
  assert.equal(r.rows.length, 0)
  assert.equal(r.summary.mainRows, 0)
})

test('mỗi loại lệch có lý do + giải thích, trường chính đếm riêng', () => {
  const wp = [
    p('T1', { taxRate: 8 }), p('T2', { taxRate: null }), p('T3', { taxRate: 10 }),
    p('U1', { units: [], price: 0 }), p('U2', { units: [{ unit: 'Hộp', ratio: 1, price: 26000, isDefault: true }, { unit: 'Thùng', ratio: 24, price: 1200000, isDefault: true }], price: 26000 }),
    p('ONLYWP'), p('N1', { name: 'Tên cũ' }),
  ]
  const kt = [p('T1', { taxRate: null }), p('T2'), p('T3'), p('U1'), p('U2'), p('ONLYKT'), p('N1')]
  const r = compareCatalog(wp, kt)
  const got = reasons(r)
  for (const want of ['T1:taxRate:thue-wp-cu', 'T2:taxRate:thue-chua-keo', 'T3:taxRate:thue-lech', 'U1:units:dvt-chua-keo', 'U1:price:gia-co-ban-lech',
    'U2:units[Hộp].price:gia-lech', 'U2:units[Thùng].ratio:ti-le-lech', 'U2:units[Thùng].isDefault:dvt-mac-dinh-lech', 'U2:price:gia-co-ban-lech',
    'ONLYKT:sku:thieu-o-wp', 'ONLYWP:sku:thieu-o-ketoan', 'N1:name:thong-tin-lech']) {
    assert.ok(got.includes(want), `thiếu ${want}: ${got.join(', ')}`)
  }
  for (const row of r.rows) assert.equal(typeof REASONS[row.reason][1], 'string')
  assert.equal(r.summary.mainRows, r.rows.filter((x) => x.main).length)
  assert.ok(!r.rows.find((x) => x.reason === 'thong-tin-lech').main)
  assert.match(toMarkdown(r), /thue-wp-cu .*SYNC_TAX/)
})

test('tiền tố mã thử bị bỏ khi ghép; declareTax chỉ so khi kế toán có trường', () => {
  const r = compareCatalog([p('G3T-A', { declareTax: true, name: 'Sữa A', id: 'A' })], [p('A')], { strip: 'G3T-' })
  assert.equal(r.rows.length, 0)
  const r2 = compareCatalog([p('A', { declareTax: true })], [p('A', { declareTax: false })])
  assert.deepEqual(reasons(r2), ['A:declareTax:khai-thue-wp-khong-co'])
})

test('tồn: lệch tổng, z chưa tách, thiếu mã', () => {
  const r = compareStock([{ sku: 'A', available: 7, held: 0, total: 7, z: 0 }, { sku: 'B', available: 10, total: 10, z: 0, held: 0 }],
    [{ sku: 'A', available: 5, held: 0, total: 5, z: 0 }, { sku: 'B', available: 8, total: 10, z: 2, held: 0 }, { sku: 'C', available: 1, total: 1, z: 0, held: 0 }])
  assert.deepEqual(reasons(r), ['A:total:ton-lech', 'B:available:ton-z-chua-tach', 'C:sku:thieu-o-wp'])
})

test('mẫu G3: snapshot WP (site tạm) trùng mẫu kế toán local-staging ở mọi trường chính', () => {
  const wp = JSON.parse(readFileSync(new URL('../react/src/api/inbound/__fixtures__/wp-g3/catalog-snapshot.json', import.meta.url), 'utf8'))
  const kt = JSON.parse(readFileSync(new URL('../react/src/api/inbound/__fixtures__/catalog-local-staging.json', import.meta.url), 'utf8'))
  const skus = new Set(wp.items.map((x) => x.sku.replace(/^G3T-/, '')))
  const r = compareCatalog(wp, { items: kt.items.filter((x) => skus.has(x.sku)) }, { strip: 'G3T-' })
  assert.equal(skus.size, 8) // 6 mã chép từ kế toán + CHILD, CHILDZ (chỉ ở WP → thieu-o-ketoan, không phải trường chính)
  assert.equal(r.summary.mainRows, 0, toMarkdown(r))
})
