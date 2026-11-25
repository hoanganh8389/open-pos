import { describe, expect, it } from 'vitest'
import type { EinvoiceStatusRow } from '@/api/backofficeWp'
import { ageText, canViewPdf, cleanEmails, detailActions, returnActionLabel, errorText, friendlyError, matchSummary, promoBlockMessage, rowNote, stateLabel, stateTone, taxSheetRows, taxSummary } from './taxStatus'

// Màn "Kiểm tra gửi thuế": luật hiển thị y trang cũ (assets/js/pos-viettel-tax.js).

const row = (o: Partial<EinvoiceStatusRow>): EinvoiceStatusRow => ({ row_key: 'sale:1', document_type: 'sale', invoice_state: 'unsent', ...o })

describe('kiểm tra gửi thuế', () => {
  it('nhãn + màu trạng thái', () => {
    expect(stateLabel('done')).toBe('Thành công')
    expect(stateLabel('processing')).toBe('Đang xử lý')
    expect(stateLabel('blocked')).toBe('Chờ kế toán')
    expect(stateLabel('cqt_error')).toBe('Lỗi')
    expect(stateLabel('')).toBe('Chưa rõ')
    expect(stateTone('done')).toBe('ok')
    expect(stateTone('issued')).toBe('warn')
    expect(stateTone('validate_error')).toBe('error')
    expect(stateTone('unsent')).toBe('muted')
  })

  it('câu lỗi dễ hiểu từ lỗi Viettel / mạng', () => {
    expect(friendlyError(row({ invoice_state: 'issue_error', error_message: 'cURL error 28: Operation timed out' }))).toBe('Không kết nối được Viettel. Vui lòng thử lại sau hoặc báo quản lý.')
    expect(friendlyError(row({ invoice_state: 'issue_error', error_message: 'Request timed out' }))).toBe('Viettel phản hồi quá chậm. Vui lòng thử lại sau.')
    expect(friendlyError(row({ error_message: 'BUYER_TAX_CODE invalid' }))).toBe('Thông tin mã số thuế chưa hợp lệ.')
    expect(friendlyError(row({ error_message: 'INVOICE_NOT_FOUND' }))).toBe('Dữ liệu hóa đơn chưa hợp lệ. Vui lòng kiểm tra lại.')
    expect(friendlyError(row({ invoice_state: 'cqt_error' }))).toBe('Gửi hóa đơn chưa thành công. Vui lòng kiểm tra và gửi lại.')
    expect(friendlyError(row({ invoice_state: 'blocked' }))).toBe('Cần kiểm tra trạng thái hóa đơn gốc.')
    expect(friendlyError(row({ invoice_state: 'done' }))).toBe('-')
    expect(friendlyError(row({ error_message: 'lỗi lạ' }))).toBe('lỗi lạ')
  })

  it('đơn mã Z: toàn đơn → không gửi thuế; sót vài dòng → cần xem lại (kèm mã)', () => {
    expect(errorText(row({ is_promo_only: 1 }))).toBe('Đơn mã Z — không gửi thuế')
    const leak = row({ has_promo_item: 1, promo_skus: ['A1Z', 'B2Z', 'C3Z', 'D4Z'] })
    expect(errorText(leak)).toBe('Có mã Z — cần xem lại đơn')
    expect(promoBlockMessage(leak)).toContain('(A1Z, B2Z, C3Z)')
  })

  it('ghi chú quan hệ chứng từ + nhóm tuổi sữa', () => {
    expect(rowNote(row({ document_type: 'return_adjustment', sale_code: 'BT1' }))).toBe('Điều chỉnh cho đơn bán BT1')
    expect(rowNote(row({ document_type: 'return_adjustment' }))).toBe('Điều chỉnh giảm do khách trả hàng')
    expect(rowNote(row({ promo_split_code: 'BT1Z' }))).toBe('Có bill Z xử lý nội bộ: BT1Z')
    expect(ageText(row({ contains_under24_main_item: '1' }))).toBe('Có SP dưới 24 tháng')
    expect(ageText(row({ contains_under24_main_item: 0 }))).toBe('Chỉ SP trên 24 tháng')
    expect(ageText(row({ document_type: 'return_adjustment' }))).toBe('-')
  })

  it('dải tổng hợp ba con số + bấm chip lọc nhanh', () => {
    const items = [row({ invoice_state: 'done' }), row({ invoice_state: 'issued' }), row({ invoice_state: 'unsent' }), row({ invoice_state: 'blocked' }), row({ invoice_state: 'error' })]
    expect(taxSummary(items)).toEqual({ thanhCong: 2, chuaGui: 2, thatBai: 1 })
    expect(items.filter((i) => matchSummary(i, 'ok'))).toHaveLength(2)
    expect(items.filter((i) => matchSummary(i, 'todo'))).toHaveLength(2)
    expect(items.filter((i) => matchSummary(i, 'failed'))).toHaveLength(1)
    expect(items.filter((i) => matchSummary(i, ''))).toHaveLength(5)
  })

  it('xem PDF chỉ khi hoá đơn bán đã xong và có số', () => {
    expect(canViewPdf(row({ invoice_state: 'done', invoice_no: 'C26' }))).toBe(true)
    expect(canViewPdf(row({ invoice_state: 'done' }))).toBe(false)
    expect(canViewPdf(row({ invoice_state: 'done', invoice_no: 'C26', document_type: 'return_adjustment' }))).toBe(false)
  })

  it('email đa địa chỉ: bỏ trống / trùng, báo địa chỉ sai', () => {
    expect(cleanEmails(['', ' '])).toEqual({ emails: [], error: 'Nhập ít nhất 1 email.' })
    expect(cleanEmails(['a@b.vn', ' a@b.vn ', 'x'])).toEqual({ emails: ['a@b.vn', 'x'], error: 'Email không hợp lệ: x' })
    expect(cleanEmails(['a@b.vn', 'c@d.vn'])).toEqual({ emails: ['a@b.vn', 'c@d.vn'] })
  })

  it('Excel', () => {
    const sheet = taxSheetRows([row({ local_ledger_code: 'BT1', invoice_state: 'done', invoice_no: 'C26', updated_at: '2026-11-25 09:00:00' })])
    expect(sheet[1]).toEqual([1, 'Hóa đơn bán', 'BT1', '2026-11-25 09:00:00', 'Thành công', 'C26', '', 'Chỉ SP trên 24 tháng', '-'])
  })

  it('nút của chi tiết chứng từ theo trạng thái — như x-show của trang cũ', () => {
    const on = (a: ReturnType<typeof detailActions>) => Object.entries(a).filter(([, v]) => v).map(([k]) => k).sort()
    expect(on(detailActions(row({ invoice_state: 'done', invoice_no: 'C26' })))).toEqual(['email', 'invoiceDate', 'logs', 'pdf', 'replacement'])
    expect(on(detailActions(row({ invoice_state: 'issue_error' })))).toEqual(['compensate', 'logs', 'recover', 'resend'])
    // Đã có số mà CQT lỗi: chỉ gửi lại (máy chủ tự gửi lại CQT), không tra số / đền bù.
    expect(on(detailActions(row({ invoice_state: 'cqt_error', invoice_no: 'C26' })))).toEqual(['logs', 'resend'])
    // Đơn có mã Z: không tra số / đền bù; nút Gửi lại vẫn hiện để báo "Không gửi được".
    expect(on(detailActions(row({ invoice_state: 'unsent', has_promo_item: 1 })))).toEqual(['logs', 'resend'])
    expect(on(detailActions(row({ document_type: 'return_adjustment', invoice_state: 'done', invoice_no: 'C27' })))).toEqual(['adjust', 'adjustmentPdf'])
    expect(on(detailActions(row({ document_type: 'return_adjustment', invoice_state: 'blocked' })))).toEqual(['adjust'])
    expect(['done', 'error', 'blocked', 'pending'].map((s) => returnActionLabel({ invoice_state: s }))).toEqual(['Xem chi tiết', 'Kiểm tra & gửi lại', 'Kiểm tra hóa đơn gốc', 'Xem preview'])
  })
})
