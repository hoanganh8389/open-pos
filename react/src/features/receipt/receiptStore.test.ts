// [2026-12-14 Võ Hoàng] NGHIEM-THU — NT-BH-113 trên main: logo + website BH17 chỉ in khi đã điền; trống = bill TGS như cũ (đóng góp)
import { describe, expect, it } from 'vitest'
import type { Order } from '@/api/types'
import { buildReceipt, renderReceiptHtml } from '@/features/receipt/receipt'
import { receiptStore } from './receiptStore'

const branch = { code: 'CN02', name: 'Chi nhánh 02', taxCode: '', address: '12 Lê Lợi' }
const order: Order = {
  id: '01a22f84-64e9-7eae-8a14-c8c1795daf18', code: 'HD1', status: 'completed', businessDate: '2026-12-14', createdAt: new Date(2026, 11, 14, 10, 0, 0).toISOString(),
  customer: { id: '', name: '', phone: '' },
  lines: [{ lineId: 'l1', productId: '1', sku: 'SUA', unitName: 'Hộp', unitQty: 1, clientUnitPrice: 100000, name: 'Sữa', unitRatio: 1, unitPrice: 100000, taxRate: 8, amount: 92593, taxAmount: 7407, promoDiscount: 0, promotions: [] }],
  subtotal: 92593, taxTotal: 7407, total: 100000, payment: { mode: 'cash', cashGiven: 100000, change: 0 },
  flags: { oversold: false, promoMismatch: false }, promotions: [], mirror: { status: 'pending' },
}
const ctx = (store: ReturnType<typeof receiptStore>) => ({ store, cashier: 'A', einvoiceLookupUrl: 'https://shop.example.vn/hoa-don/' })

describe('bill: logo + website BH17 (NT-BH-113)', () => {
  it('BH17 trống / không có receipt (TGS): như cũ — không logo, hotline + website mặc định, còn QR hoá đơn, còn dòng Hotline cuối bill', () => {
    for (const boot of [{ branch }, { branch, receipt: { logoUrl: '', website: ' ' } }]) {
      const s = receiptStore(boot)
      expect(s).toEqual({ name: 'Chi nhánh 02', address: '12 Lê Lợi' })
      const m = buildReceipt(order, ctx(s))
      expect(m.store.logoUrl).toBeUndefined()
      expect(m.store.lines[0]).toBe('1900 636605  |  thegioisua.com')
      expect(m.einvoiceQr).toBeDefined()
      expect(m.footer.flat()).toContain('Hotline: 1900 636605')
      expect(m.summary.map((r) => r.label)).toContain('Trong đó thuế GTGT')
      expect(renderReceiptHtml(m)).not.toContain('r-logo')
    }
  })

  it('BH17 đã điền: in logo đầu bill + website BH17; QR hoá đơn vẫn giữ', () => {
    const s = receiptStore({ branch, receipt: { logoUrl: 'https://cdn.x/logo.png', website: 'fb.com/shop' } })
    const m = buildReceipt(order, ctx(s))
    expect(m.store.logoUrl).toBe('https://cdn.x/logo.png')
    expect(m.store.lines[0]).toBe('1900 636605  |  fb.com/shop')
    expect(m.einvoiceQr).toBeDefined()
    expect(renderReceiptHtml(m)).toContain('<img class="r-logo" src="https://cdn.x/logo.png"')
  })
})
