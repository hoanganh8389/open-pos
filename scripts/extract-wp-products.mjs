// Trích giá chưa thuế + barcode từ một bản dump MySQL của WP (bảng wp_global_product_name), chọn cột THEO TÊN.
// Chỉ lấy cột sản phẩm không nhạy cảm; KHÔNG lấy giá vốn (weighted_avg_cost), không đọc bảng nào khác.
// Kết quả: scripts/data/wp-products.json — nguồn giá / barcode cho scripts/export-fixtures.mjs.
// Chạy: node scripts/extract-wp-products.mjs <đường dẫn file .sql>   (file dump để ngoài repo)
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs'

const TABLE = 'wp_global_product_name'
const KEEP = {
  global_product_sku: 'sku',
  global_product_unit: 'unit',
  global_product_price: 'price',
  global_product_price_after_tax: 'priceAfterTax',
  global_product_tax: 'tax',
  global_product_barcode_main: 'barcode',
  global_product_special_barcode: 'specialBarcode',
  is_deleted: 'isDeleted',
}

const file = process.argv[2]
if (!file) throw new Error('Thiếu đường dẫn file dump .sql')
const sql = readFileSync(file, 'utf8')

/** Tách các bộ giá trị (…),(…) của một câu INSERT; hiểu chuỗi '…' có \' \\ và NULL. */
function parseTuples(body) {
  const rows = []
  let row = null
  let cur = ''
  let inStr = false
  let quoted = false
  for (let i = 0; i < body.length; i++) {
    const c = body[i]
    if (inStr) {
      if (c === '\\') cur += body[++i] === 'n' ? '\n' : body[i]
      else if (c === "'" && body[i + 1] === "'") (cur += "'"), i++
      else if (c === "'") inStr = false
      else cur += c
    } else if (c === "'") (inStr = true), (quoted = true), (cur = '') // bỏ khoảng trắng trước dấu nháy
    else if (c === '(' && row === null) (row = []), (cur = ''), (quoted = false)
    else if ((c === ',' || c === ')') && row !== null) {
      const v = cur.trim()
      row.push(quoted ? cur : v === 'NULL' ? null : v)
      cur = ''
      quoted = false
      if (c === ')') rows.push(row), (row = null)
    } else if (row !== null) cur += c
  }
  return rows
}

const out = new Map()
const re = new RegExp(`INSERT INTO \`${TABLE}\` \\(([^)]+)\\) VALUES\\s*([\\s\\S]*?);\\s*$`, 'gm')
let statements = 0
for (const m of sql.matchAll(re)) {
  statements++
  const cols = m[1].split(',').map((c) => c.trim().replace(/`/g, ''))
  for (const values of parseTuples(m[2])) {
    const rec = {}
    cols.forEach((c, i) => {
      if (KEEP[c]) rec[KEEP[c]] = values[i]
    })
    if (!rec.sku || rec.isDeleted === '1') continue
    out.set(rec.sku, {
      sku: rec.sku,
      unit: rec.unit ?? '',
      price: rec.price === null ? null : Math.round(Number(rec.price)),
      priceAfterTax: rec.priceAfterTax === null ? null : Math.round(Number(rec.priceAfterTax)),
      tax: rec.tax === null ? null : Number(rec.tax),
      barcode: (rec.barcode ?? '').trim(),
      specialBarcode: (rec.specialBarcode ?? '').trim(),
    })
  }
}

mkdirSync('scripts/data', { recursive: true })
const items = [...out.values()].sort((a, b) => a.sku.localeCompare(b.sku))
writeFileSync('scripts/data/wp-products.json', JSON.stringify(items) + '\n')
const n = (f) => items.filter(f).length
console.log(
  `câu INSERT: ${statements} | mã: ${items.length} | có giá: ${n((x) => x.price > 0)} | có barcode: ${n((x) => x.barcode)} | barcode đặc biệt: ${n((x) => x.specialBarcode)}`,
)
