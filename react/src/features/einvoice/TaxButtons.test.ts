// [2026-11-27 05:30 PM Võ Hoàng] Nút thuế theo trạng thái ở hộp xem lại đơn bán / phiếu hoàn (đóng góp)
import { describe, expect, it } from 'vitest'
import type { EinvoiceReturn, EinvoiceSale } from '@/api/einvoice'
import { returnTaxView, saleTaxView } from './TaxButtons'

const sale = (invoice: EinvoiceSale['invoice']): EinvoiceSale => ({ orderId: 'o', saleLedgerId: 607, zSaleLedgerId: null, mirrored: true, invoice })
const ret = (p: Partial<EinvoiceReturn>): EinvoiceReturn => ({ returnId: 'r', returnLedgerId: 616, saleLedgerId: 607, mirrored: true, saleInvoice: null, adjustment: null, ...p })
const adj = (status: string, invoiceNo = '') => ({ queueId: 3, status, invoiceNo, message: 'lý do' })

describe('saleTaxView', () => {
  it('đã lên thuế → dấu kèm số hoá đơn (không còn nút gửi)', () => {
    expect(saleTaxView(sale({ id: 40, state: 'done', invoiceNo: 'C26MAU599', issued: true }), false)).toEqual({ kind: 'done', invoiceNo: 'C26MAU599' })
  })
  it('có số mà chưa gửi CQT xong → gửi lại CQT', () => {
    expect(saleTaxView(sale({ id: 40, state: 'cqt_error', invoiceNo: 'C26MAU599', issued: true }), false).kind).toBe('cqt')
  })
  it('lỗi chưa có số → gửi lại; chưa gửi lần nào → gửi', () => {
    expect(saleTaxView(sale({ id: 41, state: 'issue_error', invoiceNo: '', issued: false }), false).kind).toBe('retry')
    expect(saleTaxView(sale(null), false).kind).toBe('send')
    expect(saleTaxView(undefined, true).kind).toBe('loading')
  })
})

describe('returnTaxView', () => {
  it('chưa chép sang website → chưa đồng bộ', () => {
    expect(returnTaxView(ret({ mirrored: false, returnLedgerId: null }), false).kind).toBe('not_synced')
  })
  it('chưa có phiếu điều chỉnh: phân biệt đơn gốc chưa xuất HĐ', () => {
    expect(returnTaxView(ret({}), false).kind).toBe('no_original')
    expect(returnTaxView(ret({ saleInvoice: { id: 40, state: 'done', invoiceNo: 'X', issued: true } }), false).kind).toBe('none')
  })
  it('theo trạng thái hàng chờ', () => {
    expect(returnTaxView(ret({ adjustment: adj('pending') }), false)).toEqual({ kind: 'send', retry: false })
    expect(returnTaxView(ret({ adjustment: adj('error') }), false)).toEqual({ kind: 'send', retry: true })
    expect(returnTaxView(ret({ adjustment: adj('blocked') }), false).kind).toBe('waiting')
    expect(returnTaxView(ret({ adjustment: adj('skipped') }), false).kind).toBe('not_required')
    expect(returnTaxView(ret({ adjustment: adj('done', 'C26MAU601') }), false)).toEqual({ kind: 'done', invoiceNo: 'C26MAU601' })
  })
})
