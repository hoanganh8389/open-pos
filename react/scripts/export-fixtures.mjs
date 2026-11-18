// Sinh fixture cho fake API (docs 13 §4) từ hai nguồn:
//   - Phần mềm kế toán, qua API đồng bộ danh mục GET /api/v1/catalog/feed/products (đúng đường POS thật sẽ dùng):
//     SKU, tên, ĐVT, nhóm hàng, thuế suất bán ra, cờ không bán / KCT.
//   - WP: giá niêm yết ĐÃ GỒM THUẾ (global_product_price_after_tax; POS hiện tại bán theo giá gồm thuế) + barcode từ scripts/data/wp-products.json (tách từ dump bằng extract-wp-products.mjs),
//     vì kế toán chưa có bảng giá / barcode và DB LocalWP hiện không có bảng sản phẩm.
// Tồn sinh ngẫu nhiên có seed.
//
// Chạy (cần Docker tgs-ketoan đang chạy):  node scripts/export-fixtures.mjs
// Đăng nhập: KETOAN_TOKEN, hoặc tài khoản seed đọc từ $KETOAN_DIR/.env (mặc định D:/tgs-ketoan-main/tgs-ketoan-main).
import { execFileSync } from 'node:child_process'
import { readFileSync, writeFileSync } from 'node:fs'

const KETOAN_URL = process.env.KETOAN_URL ?? 'http://localhost:8088'
const KETOAN_DIR = process.env.KETOAN_DIR ?? 'D:/tgs-ketoan-main/tgs-ketoan-main'
const GIFTS = 100

async function login() {
  if (process.env.KETOAN_TOKEN) return process.env.KETOAN_TOKEN
  const env = Object.fromEntries(
    readFileSync(`${KETOAN_DIR}/.env`, 'utf8')
      .split(/\r?\n/)
      .filter((l) => /^[A-Z_]+=/.test(l))
      .map((l) => [l.slice(0, l.indexOf('=')), l.slice(l.indexOf('=') + 1).replace(/^['"]|['"]$/g, '')]),
  )
  const res = await fetch(`${KETOAN_URL}/api/v1/auth/login`, {
    method: 'POST',
    headers: { 'content-type': 'application/json' },
    body: JSON.stringify({ tenantCode: env.SEED_TENANT_CODE, email: env.SEED_ADMIN_EMAIL, password: env.SEED_ADMIN_PASSWORD }),
  })
  const body = await res.json()
  if (!body.ok) throw new Error(`Đăng nhập kế toán lỗi ${res.status}: ${body.error?.message}`)
  return body.data.token
}

/**
 * Kéo hết luồng thay đổi mặt hàng theo con trỏ (giống cách module pos sẽ đồng bộ).
 * Trả null nếu con trỏ đứng yên: lỗi của kế toán ngày 29/10 (con trỏ cắt updated_at về mili giây trong khi
 * PG lưu micro giây → nhiều mã cùng thời điểm thì trang sau trả lại trang trước; docs 15 §5).
 */
async function feedProducts(token) {
  const items = []
  let after = ''
  for (;;) {
    const res = await fetch(`${KETOAN_URL}/api/v1/catalog/feed/products?limit=5000${after ? `&after=${encodeURIComponent(after)}` : ''}`, {
      headers: { authorization: `Bearer ${token}` },
    })
    const body = await res.json()
    if (!body.ok) throw new Error(`feed/products lỗi ${res.status}: ${body.error?.message}`)
    items.push(...body.data.items)
    if (!body.data.more) return items
    if (body.data.next === after) return null
    after = body.data.next
  }
}

/** Đọc thẳng PG kế toán (chỉ đọc), trả cùng dạng item như feed/products. Dùng khi feed lỗi. */
function productsFromDb() {
  const sql = `
    SELECT json_agg(json_build_object(
      'sku', p.sku, 'name', p.name, 'unit', p.unit, 'groupCode', p.group_code, 'barcode', p.barcode,
      'taxRate', t.rate, 'isKct', p.is_kct, 'noSale', p.no_sale, 'isActive', p.is_active,
      'variantCode', p.variant_code, 'sendToTax', p.send_to_tax, 'itemId', p.item_id) ORDER BY p.sku)
    FROM products p JOIN tenants tn ON tn.id = p.tenant_id
    LEFT JOIN tax_codes t ON t.tenant_id = p.tenant_id AND t.code = p.tax_out_code
    WHERE tn.code = 'tgs'`
  const out = execFileSync('docker', ['exec', 'ketoan-db-1', 'psql', '-U', 'ketoan', '-d', 'ketoan', '-At', '-c', sql], {
    encoding: 'utf8',
    maxBuffer: 64 * 1024 * 1024,
  })
  return JSON.parse(out).map((k) => ({ ...k, taxRate: k.taxRate === null ? null : Number(k.taxRate) }))
}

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

let source = 'feed API'
let fromFeed = await feedProducts(await login())
if (fromFeed === null) {
  console.warn('⚠ feed/products: con trỏ đứng yên (lỗi phía kế toán, docs 15 §5) → đọc thẳng DB kế toán.')
  source = 'DB (feed lỗi con trỏ)'
  fromFeed = productsFromDb()
}
const ketoan = fromFeed.filter((k) => k.isActive)
const wp = new Map(JSON.parse(readFileSync('scripts/data/wp-products.json', 'utf8')).map((p) => [p.sku, p]))

const toProduct = (k, w) => ({
  id: k.sku,
  sku: k.sku,
  name: k.name.trim(),
  unitName: k.unit,
  price: w?.priceAfterTax ?? 0,
  // KCT (không chịu thuế) khác "chưa khai": KCT → 0, chưa khai → null (bán sẽ bị chặn TAX_NOT_DECLARED).
  taxRate: k.isKct ? 0 : k.taxRate ?? null,
  groupCode: k.groupCode ?? '',
  // Barcode: kế toán (khi đã nạp) ưu tiên, rồi tới WP; không có thì dùng SKU để quét thử được.
  barcode: k.barcode || w?.barcode || k.sku,
  // Ô Biến thể / Gửi lên thuế / item_id do kế toán cấp (0092, 0093, 0070). Không đọc chữ cuối mã
  // (tgs_shop_management/docs/ma-hang-so-va-bien-the.md). Nội bộ luôn không gửi thuế.
  itemId: k.itemId ?? null,
  ...(k.parentItemId ? { parentItemId: k.parentItemId } : {}),
  variant: k.variantCode ?? 'normal',
  sendTax: (k.variantCode ?? 'normal') !== 'internal' && k.sendToTax !== false,
})

const priced = ketoan.filter((k) => !k.noSale && wp.get(k.sku)?.priceAfterTax > 0).map((k) => toProduct(k, wp.get(k.sku)))
// Hàng tặng: biến thể Nội bộ chưa có giá ở WP.
const gifts = ketoan.filter((k) => k.variantCode === 'internal' && !(wp.get(k.sku)?.priceAfterTax > 0)).slice(0, GIFTS).map((k) => toProduct(k, wp.get(k.sku)))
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

// Đối chiếu hai nguồn trên các mã có giá: ghi ra để báo bên kế toán (docs 15).
const both = ketoan.filter((k) => wp.get(k.sku)?.priceAfterTax > 0)
const taxDiff = both.filter((k) => k.taxRate !== null && wp.get(k.sku).tax !== null && Number(k.taxRate) !== wp.get(k.sku).tax)
const unitDiff = both.filter((k) => wp.get(k.sku).unit && k.unit !== wp.get(k.sku).unit)
const ketoanSkus = new Set(ketoan.map((k) => k.sku))
const wpOnly = [...wp.values()].filter((w) => w.priceAfterTax > 0 && !ketoanSkus.has(w.sku))
const report = {
  generatedAt: new Date().toISOString(),
  source,
  ketoanActive: ketoan.length,
  wpPriced: [...wp.values()].filter((w) => w.priceAfterTax > 0).length,
  fixture: { products: products.length, priced: priced.length, gifts: gifts.length, withRealBarcode: products.filter((p) => p.barcode !== p.sku).length },
  taxRateDiff: taxDiff.map((k) => ({ sku: k.sku, name: k.name, ketoan: Number(k.taxRate), wp: wp.get(k.sku).tax })),
  unitDiff: unitDiff.map((k) => ({ sku: k.sku, name: k.name, ketoan: k.unit, wp: wp.get(k.sku).unit })),
  pricedInWpButNotInKetoan: wpOnly.map((w) => w.sku),
}
writeFileSync('scripts/data/doi-chieu-ketoan-wp.json', JSON.stringify(report, null, 1) + '\n')

console.log(
  [
    `kế toán (${source}): ${ketoan.length} mã`,
    `fixture: ${products.length} (có giá ${priced.length}, quà ${gifts.length}, barcode thật ${report.fixture.withRealBarcode})`,
    `chưa khai thuế: ${products.filter((p) => p.taxRate === null).length}`,
    `lệch thuế suất KT↔WP: ${taxDiff.length}`,
    `lệch ĐVT: ${unitDiff.length}`,
    `WP có giá mà kế toán không có: ${wpOnly.length}`,
  ].join(' | '),
)
