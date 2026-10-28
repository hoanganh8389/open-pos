// Tạm thời: sinh fixture cho fake API từ dữ liệu prototype (src/data/dbProducts.json).
// Khi có scripts/export-fixtures.ts đọc MySQL Local (docs 13 §4) thì bỏ file này.
// Chạy: node scripts/fixtures-from-prototype.mjs
import { readFileSync, writeFileSync } from 'node:fs'

const PRICED = 2000
const GIFTS = 100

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
const rand = mulberry32(20261028)

const source = JSON.parse(readFileSync('src/data/dbProducts.json', 'utf8'))
const priced = source.filter((p) => p.retailPrice > 0).slice(0, PRICED)
const gifts = source.filter((p) => p.sku.endsWith('Z')).slice(0, GIFTS)

const products = [...priced, ...gifts].map((p) => ({
  id: p.id,
  sku: p.sku,
  name: p.name.trim(),
  unitName: p.unitName,
  price: p.retailPrice,
  barcode: p.sku,
  isGift: p.sku.endsWith('Z'),
}))

const stock = Object.fromEntries(
  products.map((p) => {
    const r = rand()
    const qty = r < 0.1 ? 0 : r < 0.15 ? 1 + Math.floor(rand() * 3) : Math.floor(rand() * 200)
    return [p.sku, qty]
  }),
)

writeFileSync('src/mocks/fixtures/products.json', JSON.stringify(products, null, 0) + '\n')
writeFileSync('src/mocks/fixtures/stock.json', JSON.stringify(stock, null, 0) + '\n')
console.log(`products: ${products.length}, hết hàng: ${Object.values(stock).filter((q) => q === 0).length}`)
