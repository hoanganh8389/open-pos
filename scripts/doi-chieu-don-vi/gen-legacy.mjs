// Đối chiếu ĐVT với JS của POS cũ (tgs_pos/assets/js/pos-cart.js + pos-cart-verify.js): nạp nguyên file, gọi chính
// các hàm normalizeSaleUnitConfigs / getSaleUnitConfig / getPreferredSaleUnitConfig / _verifyPickSellableUnit trên
// danh sách ĐVT sinh ngẫu nhiên (có seed), ghi kết quả ra legacy-units.json cho packages/pos-core/src/units.legacy.test.ts.
//
//   node scripts/doi-chieu-don-vi/gen-legacy.mjs
import fs from 'node:fs'
import vm from 'node:vm'

const JS = new URL('../../../tgs_pos/assets/js/', import.meta.url)
const sandbox = { window: {}, console }
vm.createContext(sandbox)
for (const f of ['pos-cart.js', 'pos-cart-verify.js']) vm.runInContext(fs.readFileSync(new URL(f, JS), 'utf8'), sandbox, { filename: f })
const legacy = { ...sandbox.window.posCartMethods, ...sandbox.window.posCartVerifyMethods }

let seed = 7
const rand = () => ((seed = (seed * 1103515245 + 12345) % 2147483648) / 2147483648)
const pick = (a) => a[Math.floor(rand() * a.length)]
const NAMES = ['Lon', 'lon', 'Hộp', 'Lốc_4', 'Thùng_24', 'Vỉ_4', 'Gói', 'mì', 'Kg', ' Hộp ', 'Cái']
const RATIOS = [1, 1, 2, 3, 4, 4, 6, 12, 24, 48, 0.25, 0, -1]
const PRICES = [null, null, 0, 6500, 26000, 33333, 333333, 490000, 45000]

const cases = []
for (let i = 0; i < 600; i++) {
  const n = 1 + Math.floor(rand() * 5)
  const rows = []
  let defaultSet = false
  for (let k = 0; k < n; k++) {
    const isDefault = !defaultSet && rand() < 0.3
    defaultSet ||= isDefault
    rows.push({ unit: pick(NAMES), ratio: pick(RATIOS), unit_price: pick(PRICES), is_default_unit: isDefault ? 1 : 0 })
  }
  const lookupName = rand() < 0.15 ? '' : pick(NAMES)
  const lookupRatio = pick([1, 4, 24, 3])
  const available = pick([0, 1, 3, 4, 8, 23, 24, 100])

  const normalized = legacy.normalizeSaleUnitConfigs(rows, 'ĐVCB')
  const real = normalized.filter((c) => !c._synthetic)
  const found = legacy.getSaleUnitConfig(real, lookupName, lookupRatio)
  const preferred = legacy.getPreferredSaleUnitConfig(rows, 'ĐVCB')
  const sellable = legacy._verifyPickSellableUnit(real, available)
  const brief = (c) => (c ? { unit: c.unit, ratio: c.ratio, price: c.unit_price ?? null, synthetic: c._synthetic === true } : null)
  cases.push({
    id: i + 1,
    rows: rows.map((r) => ({ unit: r.unit, ratio: r.ratio, price: r.unit_price, isDefault: r.is_default_unit === 1 })),
    lookup: { unit: lookupName, ratio: lookupRatio },
    available,
    expect: { units: real.map(brief), found: brief(found), preferred: brief(preferred), sellable: brief(sellable) },
  })
}
fs.writeFileSync(new URL('./legacy-units.json', import.meta.url), JSON.stringify(cases))
console.log(`Đã ghi ${cases.length} trường hợp`)
