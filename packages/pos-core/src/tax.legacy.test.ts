import fs from 'node:fs'
import path from 'node:path'
import { describe, expect, it } from 'vitest'
import type { CartLineAmountInput } from './cart'
import { einvoiceLineAmounts, lineAmounts } from './tax'

// Spike 1 (docs 09 GĐ0): 3.000 dòng mẫu từ giá thật (scripts/spike-thue/gen-cases.mjs), số kỳ vọng do CHÍNH code PHP
// đang chạy tính ra (scripts/spike-thue/run-php.php): TGS_POS_Money (tgs_pos) cho bill + sổ sách,
// TGS_Viettel_Invoice_Flow_Service::api_line_amounts (tgs-viettel-invoice) cho hoá đơn. Sửa PHP thì chạy lại hai script.

type Case = { id: number; qty: number; unitPrice: number; discount: number; discountPercent: number | null; taxRate: number }
type Php = { id: number; paid: number; bookNet: number; bookTax: number; invUnit: number; invNet: number; invTax: number; invGross: number }

// Vitest chạy ở gốc repo (môi trường jsdom: import.meta.url không phải file://).
const dir = path.resolve('scripts/spike-thue')
const cases = JSON.parse(fs.readFileSync(path.join(dir, 'cases.json'), 'utf8')) as Case[]
const php = new Map((JSON.parse(fs.readFileSync(path.join(dir, 'php-results.json'), 'utf8')) as Php[]).map((r) => [r.id, r]))

function input(c: Case): CartLineAmountInput & { taxRate: number } {
  const manualDiscount: CartLineAmountInput['manualDiscount'] =
    c.discountPercent !== null ? { kind: 'percent', value: c.discountPercent } : c.discount ? { kind: 'amount', value: c.discount } : undefined
  return { unitPrice: c.unitPrice, qty: c.qty, taxRate: c.taxRate, manualDiscount }
}

describe('khớp từng đồng với PHP đang chạy (3.000 dòng)', () => {
  it('bill + sổ sách: khách trả, tiền hàng, tiền thuế = TGS_POS_Money', () => {
    const diff = cases.filter((c) => {
      const a = lineAmounts(input(c))
      const r = php.get(c.id)!
      return a.gross !== r.paid || a.net !== r.bookNet || a.tax !== r.bookTax
    })
    expect(diff.map((c) => c.id)).toEqual([])
  })

  it('hoá đơn: đơn giá, chưa thuế, thuế, gồm thuế = api_line_amounts', () => {
    const diff = cases.filter((c) => {
      const e = einvoiceLineAmounts(input(c))
      const r = php.get(c.id)!
      return e.unitPrice !== r.invUnit || e.net !== r.invNet || e.tax !== r.invTax || e.gross !== r.invGross
    })
    expect(diff.map((c) => c.id)).toEqual([])
  })

  it('hoá đơn lệch sổ sách tối đa 1đ tiền hàng, tổng luôn bằng số khách trả (thuế > 0)', () => {
    for (const c of cases.filter((x) => x.taxRate > 0)) {
      const a = lineAmounts(input(c))
      const e = einvoiceLineAmounts(input(c))
      expect(Math.abs(e.net - a.net)).toBeLessThanOrEqual(1)
      expect(e.gross).toBe(a.gross)
    }
  })
})
