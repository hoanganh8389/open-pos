// [2027-01-02 Võ Hoàng] G11 — dữ liệu chủ tại máy: cài đặt shop, danh mục, tồn, chương trình KM (nạp từ JSON mẫu hoặc kéo từ WP) (đóng góp)
/**
 * DỮ LIỆU CHỦ Ở MÁY. Nguồn: tệp JSON mẫu (react/src/api/inbound/__fixtures__/catalog-local-staging.json) hoặc kéo từ WP khi có mạng
 * (wpSync.ts: GET /tgs-pos/v1/pos/bootstrap, /catalog/snapshot, /stock, /promotions). Khuôn giữ nguyên như WP trả, nên
 * GET của máy trả lại đúng khuôn đó cho React.
 */
import type { LocalPolicyDef, RuleItem } from '@tgs/pos-core'
import { type Db, getSetting, setSetting, tx } from './db'

/** Mặt hàng (khuôn Product của danh mục G3 — GET /pos/catalog/snapshot). */
export type Product = {
  id: string
  sku: string
  name: string
  unitName: string
  price: number
  taxRate: number | null
  groupCode?: string
  barcode?: string
  itemId?: string | null
  parentItemId?: string | null
  variant?: string
  sendTax?: boolean
  declareTax?: boolean
  units: { unit: string; ratio: number; price: number | null; isDefault?: boolean }[]
}

export type PaymentMethod = { code: string; name: string; kind: string; accountingCode?: string }

/** Phần bootstrap của shop (kéo từ WP / mặc định) — khuôn như GET /pos/bootstrap của WP. */
export type ShopSettings = {
  branch: { code: string; name: string; taxCode: string; address: string }
  menu: string[]
  paymentMethods: PaymentMethod[]
  exportReasons: { code: string; name: string }[]
  saleSources: { code: string; name: string; kind: string }[]
  minTotal: number
  returnPolicy: { days: number; crossShop: string }
  requireOpenShift: boolean
  warehouses: { sale: string; gift: string | null; giftIssue: string | null }
  codeFormat: 'shop' | 'legacy'
  manualPromo: boolean
  features: Record<string, boolean>
  receipt: { logoUrl: string; website: string }
}

export type Cashier = { id: string; name: string }

export const DEFAULT_SHOP: ShopSettings = {
  branch: { code: 'MAY01', name: 'Cửa hàng (máy tính)', taxCode: '', address: '' },
  menu: ['sale', 'orders', 'shift', 'overview'],
  paymentMethods: [{ code: 'TM', name: 'Tiền mặt', kind: 'cash', accountingCode: 'TM' }],
  exportReasons: [{ code: 'XBA', name: 'Xuất bán' }],
  saleSources: [{ code: 'Gần shop', name: 'Gần shop', kind: 'offline' }],
  minTotal: 0,
  returnPolicy: { days: 3, crossShop: 'same_tax_code' },
  requireOpenShift: true,
  warehouses: { sale: '', gift: null, giftIssue: null },
  codeFormat: 'shop',
  manualPromo: false,
  features: { customerEdit: false, stockOthers: false, sellOnCredit: false, onlineOrders: false, invoiceHold: false, shipCollect: false, giftZ: true },
  receipt: { logoUrl: '', website: '' },
}

export function shopSettings(db: Db): ShopSettings {
  return { ...DEFAULT_SHOP, ...getSetting<Partial<ShopSettings>>(db, 'shop', {}) }
}

export function setShopSettings(db: Db, patch: Partial<ShopSettings>): void {
  setSetting(db, 'shop', { ...shopSettings(db), ...patch })
}

export function cashier(db: Db): Cashier {
  return getSetting<Cashier>(db, 'cashier', { id: 'may:1', name: 'Thu ngân máy' })
}

/** Hình thức tiền mặt (mã + tên) — như TGS_POS_Local_Shift::cash_method. */
export function cashMethod(db: Db): { code: string; name: string } {
  const m = shopSettings(db).paymentMethods.find((p) => p.kind === 'cash')
  return m ? { code: m.code, name: m.name } : { code: 'TM', name: 'Tiền mặt' }
}

/** Mã hình thức theo loại (như TGS_POS_Local_Orders::methods_of_kind). */
export function methodsOfKind(db: Db, kinds: string[]): string[] {
  return shopSettings(db).paymentMethods.filter((m) => kinds.includes(m.kind)).map((m) => m.code)
}

/** Tên hình thức theo mã (bản sao sổ, byPayment). */
export function paymentNames(db: Db): Record<string, string> {
  const cash = cashMethod(db)
  const out: Record<string, string> = { cash: cash.name, [cash.code]: cash.name }
  for (const m of shopSettings(db).paymentMethods) out[m.code] = m.name
  return out
}

/* ------------------------------------------------------------------ */
/* Danh mục                                                            */
/* ------------------------------------------------------------------ */

/** Thay toàn bộ danh mục (nạp JSON / kéo WP) — một giao dịch; ghi phiên bản danh mục. */
export function replaceCatalog(db: Db, items: Product[], version: string): void {
  tx(db, () => {
    db.exec('DELETE FROM catalog_items')
    const ins = db.prepare('INSERT OR REPLACE INTO catalog_items (sku, name, barcode, json) VALUES (?, ?, ?, ?)')
    for (const p of items) ins.run(String(p.sku), String(p.name ?? ''), String(p.barcode ?? ''), JSON.stringify(p))
    setSetting(db, 'catalogVersion', version)
  })
}

export function catalogVersion(db: Db): string {
  return getSetting(db, 'catalogVersion', 'desktop-empty')
}

export function allProducts(db: Db): Product[] {
  return (db.prepare('SELECT json FROM catalog_items ORDER BY sku').all() as { json: string }[]).map((r) => JSON.parse(r.json) as Product)
}

export function productsBySku(db: Db, skus: string[]): Record<string, Product> {
  const out: Record<string, Product> = {}
  const q = db.prepare('SELECT json FROM catalog_items WHERE sku = ?')
  for (const s of new Set(skus)) {
    const r = q.get(s) as { json: string } | undefined
    if (r) out[s] = JSON.parse(r.json) as Product
  }
  return out
}

/** Tìm theo mã / mã vạch / tên (không dấu, như GET /pos/catalog/search của WP — bản thử: so chuỗi con). */
export function searchProducts(db: Db, q: string, limit = 30): Product[] {
  const term = fold(q.trim())
  if (!term) return []
  return allProducts(db).filter((p) => fold(p.sku).includes(term) || fold(p.barcode ?? '') === term || fold(p.name).includes(term)).slice(0, limit)
}

/** Bỏ dấu tiếng Việt, chữ thường. */
export function fold(s: string): string {
  return s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/g, 'd').replace(/Đ/g, 'D').toLowerCase()
}

/** Product → RuleItem của luật kiểm đơn (bản TS của TGS_POS_Local_Orders::rule_item). */
export function ruleItem(p: Product): RuleItem {
  const units = (p.units ?? []).map((u) => ({ unit: String(u.unit), ratio: Number(u.ratio), price: u.price === null ? null : Math.trunc(Number(u.price)) }))
  if (!units.length && String(p.unitName ?? '') !== '') {
    units.push({ unit: String(p.unitName), ratio: 1, price: Number(p.price ?? 0) > 0 ? Math.trunc(Number(p.price)) : null })
  }
  return { sku: String(p.sku), taxRate: p.taxRate ?? null, sellable: true, units }
}

/* ------------------------------------------------------------------ */
/* Tồn                                                                 */
/* ------------------------------------------------------------------ */

export function setStock(db: Db, rows: { sku: string; available: number }[], scope = 'sale'): void {
  tx(db, () => {
    db.prepare('DELETE FROM stock WHERE scope = ?').run(scope)
    const ins = db.prepare('INSERT OR REPLACE INTO stock (sku, scope, available) VALUES (?, ?, ?)')
    for (const r of rows) ins.run(String(r.sku), scope, Number(r.available))
  })
}

/** Dòng tồn như GET /pos/stock của WP ({ sku, available, held, total, z }). Mã chưa có dòng → 0. */
export function stockRows(db: Db, skus: string[], scope = 'sale'): { sku: string; available: number; held: number; total: number; z: number }[] {
  const q = db.prepare('SELECT available FROM stock WHERE sku = ? AND scope = ?')
  return [...new Set(skus)].map((sku) => {
    const r = q.get(sku, scope) as { available: number } | undefined
    const a = r ? Number(r.available) : 0
    return { sku, available: a, held: 0, total: a, z: 0 }
  })
}

/** Trừ tồn máy sau khi ghi đơn (GỌI TRONG GIAO DỊCH). */
export function takeStock(db: Db, need: Record<string, number>, scope = 'sale'): void {
  const up = db.prepare('INSERT INTO stock (sku, scope, available) VALUES (?, ?, ?) ON CONFLICT(sku, scope) DO UPDATE SET available = available - ?')
  for (const [sku, q] of Object.entries(need)) up.run(sku, scope, -q, q)
}

/* ------------------------------------------------------------------ */
/* Chương trình khuyến mại (bản kéo từ WP GET /pos/promotions)         */
/* ------------------------------------------------------------------ */

export function replacePromoDefs(db: Db, defs: LocalPolicyDef[], version: string): void {
  tx(db, () => {
    db.exec('DELETE FROM promo_defs')
    const ins = db.prepare('INSERT OR REPLACE INTO promo_defs (policy_key, version, json) VALUES (?, ?, ?)')
    for (const d of defs) ins.run(String(d.policyKey), Number(d.version), JSON.stringify(d))
    setSetting(db, 'promotionsVersion', version)
  })
}

export function promoDefs(db: Db): LocalPolicyDef[] {
  return (db.prepare('SELECT json FROM promo_defs ORDER BY policy_key, version').all() as { json: string }[]).map((r) => JSON.parse(r.json) as LocalPolicyDef)
}

export function promotionsVersion(db: Db): string {
  return getSetting(db, 'promotionsVersion', '')
}

/** Nạp tệp danh mục mẫu ({ items, version }) — mỗi mã tồn `stockEach` (bản thử, chưa có sổ kho ở máy). */
export function seedFromCatalogFile(db: Db, json: { items: Product[]; version?: string }, stockEach = 100): void {
  replaceCatalog(db, json.items, String(json.version ?? 'desktop-seed'))
  setStock(db, json.items.map((p) => ({ sku: p.sku, available: stockEach })))
}
