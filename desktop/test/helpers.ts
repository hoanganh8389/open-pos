// [2027-01-02 Võ Hoàng] G11 — khung test server tại máy: CSDL trong bộ nhớ, server cổng ngẫu nhiên, gọi như React (đóng góp)
import { randomUUID } from 'node:crypto'
import { startLocalServer, type AppOptions, type LocalServer } from '../src/server/app'
import { openDb, type Db } from '../src/server/db'
import { setShopSettings, replaceCatalog, setStock, type Product, type ShopSettings } from '../src/server/master'
import { addCodes } from '../src/server/sequence'

export const BR = 'CN01'
export const API = '/wp-json/tgs-pos/v1'

export type Harness = { db: Db; srv: LocalServer; call: (method: 'GET' | 'POST', path: string, body?: unknown, headers?: Record<string, string>) => Promise<{ status: number; body: any; headers: Headers }> }

export const PRODUCTS: Product[] = [
  { id: 'SP1', sku: 'SP1', name: 'Sữa bột 400g', unitName: 'Hộp', price: 108000, taxRate: 8, units: [{ unit: 'Hộp', ratio: 1, price: 108000, isDefault: true }, { unit: 'Thùng', ratio: 12, price: 1250000 }] },
  { id: 'SP2', sku: 'SP2', name: 'Bánh quy', unitName: 'Gói', price: 22000, taxRate: 10, units: [{ unit: 'Gói', ratio: 1, price: 22000, isDefault: true }] },
  { id: 'QUA1', sku: 'QUA1', name: 'Bình sữa quà tặng', unitName: 'Cái', price: 0, taxRate: 8, sendTax: false, units: [{ unit: 'Cái', ratio: 1, price: null }] },
]

/** Dải số kiểu shop CN01BT1xxxx (như WP cấp). */
export const codes = (from: number, n: number) => Array.from({ length: n }, (_, i) => `${BR}BT${String(from + i).padStart(5, '0')}`)

export async function harness(opts: Partial<AppOptions> & { shop?: Partial<ShopSettings>; products?: Product[]; stock?: number; pool?: string[] } = {}): Promise<Harness> {
  const db = openDb(':memory:')
  setShopSettings(db, { branch: { code: BR, name: 'Cửa hàng thử', taxCode: '', address: '' }, requireOpenShift: true, ...opts.shop })
  const products = opts.products ?? PRODUCTS
  replaceCatalog(db, products, 'thu-1')
  setStock(db, products.map((p) => ({ sku: p.sku, available: opts.stock ?? 100 })))
  addCodes(db, opts.pool ?? codes(10001, 200), '2099-01-01T00:00:00Z')
  const srv = await startLocalServer({ db, ...opts })
  const call: Harness['call'] = async (method, path, body, headers = {}) => {
    const res = await fetch(`${srv.origin}${path.startsWith('/') && !path.startsWith('/pos') ? path : API + path}`, {
      method,
      headers: { Accept: 'application/json', 'X-Branch': BR, 'X-Device-Id': 'MAY-THU', ...(body === undefined ? {} : { 'Content-Type': 'application/json' }), ...headers },
      body: body === undefined ? undefined : JSON.stringify(body),
    })
    const text = await res.text()
    let parsed: any = text
    try {
      parsed = JSON.parse(text)
    } catch {
      // không phải JSON
    }
    return { status: res.status, body: parsed, headers: res.headers }
  }
  return { db, srv, call }
}

/** Nháp đơn tiền mặt như máy bán gửi (OrderDraft). */
export function cashDraft(lines: { sku: string; unitName: string; unitQty: number; clientUnitPrice: number }[], cashGiven: number, extra: Record<string, unknown> = {}) {
  const total = lines.reduce((a, l) => a + l.unitQty * l.clientUnitPrice, 0)
  return {
    id: randomUUID(),
    businessDate: '2027-01-02',
    shiftId: 'x',
    exportReasonCode: 'XBA',
    lines: lines.map((l, i) => ({ lineId: `l${i + 1}`, productId: l.sku, ...l })),
    promotionSelections: [],
    payment: { mode: 'cash', cashGiven },
    clientTotal: total,
    coreVersion: '',
    promotionsVersion: '',
    ...extra,
  }
}
