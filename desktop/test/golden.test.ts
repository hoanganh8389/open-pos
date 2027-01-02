// [2027-01-02 Võ Hoàng] G11 — ghi đơn ở máy khớp pos-core và PHP trên bộ giỏ mẫu đóng băng (tests/golden-carts/gio-mau.json: TS == PHP) (đóng góp)
import { readFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'
import { afterAll, beforeAll, describe, expect, it } from 'vitest'
import type { RuleItem } from '@tgs/pos-core'
import { setShopSettings, type Product } from '../src/server/master'
import { harness, type Harness } from './helpers'

// Bộ giỏ mẫu G5: ~1.600 giỏ, kết quả đóng băng do luật TS tính, PHP (tests/test-gio-mau.php) phải ra đúng như vậy (GATE-8).
// Ở đây gửi CHÍNH các giỏ đó qua POST /pos/orders của máy: giỏ đúng → 201 với đúng tổng / thuế / thối / tiền từng dòng; giỏ sai →
// 422 với đúng mã lỗi đầu tiên (PHP trả mã đầu tiên). Giỏ đúng mà mang quà / giảm theo chương trình → 422 PROMO_CHANGED (máy chưa có
// chương trình nào — WP cũng vậy khi bảng KM rỗng). Chỉ chọn giỏ mà cài đặt shop diễn tả được (một mã tiền mặt TM, không QR).
type Cart = { id: string; ctx: { allowManual: boolean; cashMethods: string[]; payMethods?: string[]; qrMethods?: string[]; minTotal: number; allowDebt?: boolean }; draft: Record<string, any>; expected: any }
const FILE = fileURLToPath(new URL('../../tests/golden-carts/gio-mau.json', import.meta.url))
const golden = JSON.parse(readFileSync(FILE, 'utf8')) as { catalog: Record<string, RuleItem>; carts: Cart[] }

const products: Product[] = Object.values(golden.catalog).filter((i) => i.sellable).map((i) => ({
  id: i.sku, sku: i.sku, name: i.sku, unitName: i.units[0]?.unit ?? '', price: 0, taxRate: i.taxRate, units: i.units.map((u) => ({ unit: u.unit, ratio: u.ratio, price: u.price })),
}))
const sellable = new Set(products.map((p) => p.sku))
const program = (l: Record<string, any>) => (l.isGift === true && l.policyRef && !String(l.giftKey ?? '').startsWith('tay:')) || (!l.isGift && l.manualDiscount === undefined && Number(l.promoDiscount ?? 0) > 0)
const wellFormed = (d: Record<string, any>) => Array.isArray(d.lines) && d.payment && typeof d.payment === 'object' && !Array.isArray(d.payment)
  && d.lines.every((l: any) => l && typeof l === 'object' && typeof l.lineId === 'string' && typeof l.sku === 'string' && typeof l.unitName === 'string')

const picked = golden.carts.filter((c) => c.ctx.cashMethods.length === 1 && c.ctx.cashMethods[0] === 'TM' && !c.ctx.qrMethods?.length
  && wellFormed(c.draft) && c.draft.lines.every((l: any) => sellable.has(l.sku)))

let h: Harness
beforeAll(async () => {
  h = await harness({ products, stock: 1e9 })
})
afterAll(async () => {
  await h.srv.close()
})

describe('giỏ mẫu G5 qua POST /pos/orders của máy', () => {
  it('đủ giỏ để có ý nghĩa: cả giỏ đúng lẫn giỏ sai', () => {
    expect(picked.length).toBeGreaterThan(800)
    expect(picked.filter((c) => c.expected.ok && !c.draft.lines.some(program)).length).toBeGreaterThan(100)
  })

  it('mọi giỏ chọn: máy ra đúng kết quả đóng băng (TS == PHP)', async () => {
    const bad: string[] = []
    let i = 0
    for (const c of picked) {
      i++
      setShopSettings(h.db, {
        manualPromo: c.ctx.allowManual,
        minTotal: c.ctx.minTotal,
        requireOpenShift: false,
        paymentMethods: [{ code: 'TM', name: 'Tiền mặt', kind: 'cash' }, ...(c.ctx.payMethods ?? []).map((m) => ({ code: m, name: m, kind: 'transfer' }))],
        features: { sellOnCredit: !!c.ctx.allowDebt, giftZ: true },
      })
      const id = `00000000-0000-4000-8000-${String(i).padStart(12, '0')}`
      const draft = { ...c.draft, id, businessDate: '2027-01-02', ...(c.draft.debtorReady ? { customer: { name: 'Khách nợ', phone: '0912345678' } } : {}) }
      delete (draft as Record<string, unknown>).debtorReady
      const r = await h.call('POST', '/pos/orders', draft)
      const e = c.expected
      if (!e.ok) {
        if (r.status !== 422 || r.body.error?.code !== e.issues[0].code) bad.push(`${c.id}: cần ${e.issues[0].code}, máy ${r.status} ${r.body.error?.code}`)
        continue
      }
      if (c.draft.lines.some(program)) {
        if (r.status !== 422 || r.body.error?.code !== 'PROMO_CHANGED') bad.push(`${c.id}: cần PROMO_CHANGED, máy ${r.status} ${r.body.error?.code}`)
        continue
      }
      const o = r.body.data?.order
      const lineOk = o && e.lines.every((x: any) => {
        const l = o.lines.find((y: any) => y.lineId === x.lineId)
        return l && l.amount === x.net && l.taxAmount === x.tax && l.unitPrice === x.unitPrice && l.unitRatio === x.unitRatio
      })
      const change = o?.payment?.mode === 'cash' ? o.payment.change : 0
      if (r.status !== 201 || !lineOk || o.total !== e.total || o.subtotal !== e.subtotal || o.taxTotal !== e.taxTotal || change !== e.change || (o.debt?.amount ?? 0) !== e.debt) {
        bad.push(`${c.id}: máy ${r.status} ${JSON.stringify(r.body.error ?? { total: o?.total })}`)
      }
    }
    expect(bad).toEqual([])
  }, 120_000)
})
