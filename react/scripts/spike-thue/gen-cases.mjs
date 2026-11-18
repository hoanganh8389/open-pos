// Spike 1 (docs 09 GĐ0): sinh dòng bán mẫu từ giá thật để so pos-core với PHP đang chạy.
// Ra cases.json: { qty, unitPrice (giá niêm yết gồm thuế), discount (tiền CẢ DÒNG, gồm thuế), discountPercent, taxRate, isKct }
import fs from 'node:fs'

const products = JSON.parse(fs.readFileSync(new URL('../../src/mocks/fixtures/products.json', import.meta.url), 'utf8'))
  .filter((p) => p.price > 0 && p.taxRate !== null)

// Bộ sinh số có seed: chạy lại ra đúng bộ case cũ.
let seed = 20261102
const rand = () => ((seed = (seed * 1103515245 + 12345) % 2147483648) / 2147483648)
const pick = (arr) => arr[Math.floor(rand() * arr.length)]

const QTY = [1, 1, 1, 1, 2, 2, 3, 3, 4, 5, 6, 7, 9, 11, 12, 13, 17, 24, 36, 48, 100]
const PERCENT = [5, 7, 7.5, 10, 12, 15, 20, 33]
const cases = []
for (let i = 0; i < 3000; i++) {
  const p = pick(products)
  const qty = pick(QTY)
  const gross = p.price * qty
  const r = rand()
  let discount = 0
  let discountPercent = null
  if (r < 0.2) {
    discountPercent = pick(PERCENT)
  } else if (r < 0.4) {
    // Giảm tiền: theo đơn vị (nghìn đồng, lẻ trăm) hoặc cả dòng số lẻ
    discount = rand() < 0.5 ? Math.min(gross, qty * pick([1000, 2000, 5000, 1500, 2500, 333])) : Math.min(gross, pick([1, 7, 999, 12345, 18519]))
  }
  // Một phần dòng ép sang 0% / KCT để kiểm nhánh không có tiền thuế.
  const forced = rand()
  const taxRate = forced < 0.04 ? 0 : p.taxRate
  const isKct = forced < 0.02
  cases.push({ id: i + 1, sku: p.sku, qty, unitPrice: p.price, discount, discountPercent, taxRate, isKct })
}
fs.writeFileSync(new URL('./cases.json', import.meta.url), JSON.stringify(cases))
console.log(`Đã sinh ${cases.length} dòng`)
