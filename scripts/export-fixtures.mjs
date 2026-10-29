// Sinh fixture cho fake API (docs 13 §4) từ hai nguồn:
//   - Phần mềm kế toán (PG trong Docker `ketoan-db-1`, chỉ đọc): SKU, tên, ĐVT, nhóm hàng, thuế suất bán ra.
//   - Giá chưa thuế: `src/data/dbProducts.json` (trích cột global_product_price từ dump WP cũ),
//     vì kế toán chưa có bảng giá và DB LocalWP hiện không có bảng sản phẩm.
// Tồn sinh ngẫu nhiên có seed. Barcode chưa có ở cả hai nguồn → tạm dùng SKU.
// Chạy: node scripts/export-fixtures.mjs   (cần Docker đang chạy ketoan-db-1)
import { execFileSync } from 'node:child_process'
import { readFileSync, writeFileSync } from 'node:fs'

const TENANT_ID = 1 // tenant `tgs`; các tenant khác là dữ liệu test
const GIFTS = 100

const sql = `
  SELECT json_agg(json_build_object(
    'id', p.id::text, 'sku', p.sku, 'name', p.name, 'unit', p.unit,
    'groupCode', p.group_code, 'taxRate', t.rate, 'isKct', p.is_kct, 'noSale', p.no_sale
  ) ORDER BY p.sku)
  FROM products p
  LEFT JOIN tax_codes t ON t.tenant_id = p.tenant_id AND t.code = p.tax_out_code
  WHERE p.tenant_id = ${TENANT_ID} AND p.is_active`

const ketoan = JSON.parse(
  execFileSync('docker', ['exec', 'ketoan-db-1', 'psql', '-U', 'ketoan', '-d', 'ketoan', '-At', '-c', sql], {
    encoding: 'utf8',
    maxBuffer: 64 * 1024 * 1024,
  }),
)
const wpPrice = new Map(
  JSON.parse(readFileSync('src/data/dbProducts.json', 'utf8')).map((p) => [p.sku, p.retailPrice]),
)

// PRNG có seed để lần nào chạy cũng ra cùng một bộ tồn.
function mulberry32(seed) {
  return () => {
    seed |= 0
    seed = (seed + 0x6d2b79f5) | 0
    let t = Math.imul(seed ^ (seed >>> 15), 1 | seed)
    t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t
    return ((t ^ (t >>> 14)) >>> 0) / 4294967296
  }
}
const rand = mulberry32(20261029)

const toProduct = (k, price) => ({
  id: k.id,
  sku: k.sku,
  name: k.name.trim(),
  unitName: k.unit,
  price,
  // KCT (không chịu thuế) khác "chưa khai": KCT → 0, chưa khai → null (bán sẽ bị chặn TAX_NOT_DECLARED).
  taxRate: k.isKct ? 0 : k.taxRate === null ? null : Number(k.taxRate),
  groupCode: k.groupCode ?? '',
  barcode: k.sku,
  isGift: k.sku.endsWith('Z'),
})

const priced = ketoan.filter((k) => !k.noSale && (wpPrice.get(k.sku) ?? 0) > 0).map((k) => toProduct(k, wpPrice.get(k.sku)))
const gifts = ketoan.filter((k) => k.sku.endsWith('Z') && !(wpPrice.get(k.sku) > 0)).slice(0, GIFTS).map((k) => toProduct(k, 0))
const products = [...priced, ...gifts]

const stock = Object.fromEntries(
  products.map((p) => {
    const r = rand()
    const qty = r < 0.1 ? 0 : r < 0.15 ? 1 + Math.floor(rand() * 3) : Math.floor(rand() * 200)
    return [p.sku, qty]
  }),
)

writeFileSync('src/mocks/fixtures/products.json', JSON.stringify(products) + '\n')
writeFileSync('src/mocks/fixtures/stock.json', JSON.stringify(stock) + '\n')

const count = (f) => products.filter(f).length
console.log(
  [
    `kế toán: ${ketoan.length} mã`,
    `fixture: ${products.length} (có giá ${priced.length}, quà ${gifts.length})`,
    `chưa khai thuế: ${count((p) => p.taxRate === null)}`,
    `hết hàng: ${Object.values(stock).filter((q) => q === 0).length}`,
  ].join(' | '),
)
