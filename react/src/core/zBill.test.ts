import { describe, expect, it } from 'vitest'
import { giftTaxMessage, giftTaxOffenders } from './giftTax'
import { splitZBill } from './zBill'

// Luật tách bill Z theo ô Gửi lên thuế (TGS_POS_Order_Handler) và luật quà phải là mã không gửi thuế (TGS_POS_Gift_Tax_Guard).

const line = (sku: string, money: number, sendTax?: boolean) => ({ sku, amount: money, taxAmount: 0, ...(sendTax === undefined ? {} : { sendTax }) })

describe('splitZBill', () => {
  it('dòng 0đ không gửi thuế sang bill Z; mã nào cũng được, không đọc chữ cuối mã', () => {
    const r = splitZBill([line('100021001', 300000, true), line('11005100103', 0, false), line('100045001Z', 0, false)])
    expect(r.main.map((l) => l.sku)).toEqual(['100021001'])
    expect(r.z.map((l) => l.sku)).toEqual(['11005100103', '100045001Z'])
  })

  it('mã đuôi Z mà gửi thuế thì ở bill chính; thiếu ô (đơn cũ) coi như gửi thuế', () => {
    const r = splitZBill([line('100045001Z', 0, true), line('100021001', 0)])
    expect(r.z).toEqual([])
    expect(r.main).toHaveLength(2)
  })

  it('có dòng không gửi thuế mà thu tiền thì không tách gì cả (phiếu thu phải khớp phiếu bán)', () => {
    const r = splitZBill([line('A', 100000, true), line('B', 0, false), line('C', 5000, false)])
    expect(r.z).toEqual([])
    expect(r.main.map((l) => l.sku)).toEqual(['A', 'B', 'C'])
  })
})

describe('giftTaxOffenders', () => {
  it('chỉ dòng quà dùng mã còn gửi thuế, gộp số lượng theo mã', () => {
    const lines = [
      { sku: 'A', name: 'Sữa A', unitQty: 2, isGift: true, sendTax: true },
      { sku: 'A', name: 'Sữa A', unitQty: 1, isGift: true, sendTax: true },
      { sku: 'Q', name: 'Quà', unitQty: 1, isGift: true, sendTax: false },
      { sku: 'B', name: 'Bán', unitQty: 1, sendTax: true },
    ]
    expect(giftTaxOffenders(lines)).toEqual([{ sku: 'A', name: 'Sữa A', qty: 3 }])
    expect(giftTaxMessage(giftTaxOffenders(lines), true)).toMatch(/^Không ra được đơn: .*A \(Sữa A\)/)
    expect(giftTaxMessage(giftTaxOffenders(lines), false)).toMatch(/^Lưu ý: /)
  })
})
