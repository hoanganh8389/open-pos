import { describe, expect, it } from 'vitest'
import { amountOf, amountText, pageCount, pageTotal, pageWindow, transactionDetailUrl, transactionSheetRows, vtbStatus } from './transactions'

// Màn "Quản lý giao dịch thanh toán": luật hiển thị y trang cũ (pos-vietinbank-transactions.js).

describe('giao dịch thanh toán', () => {
  it('trạng thái VietinBank: 00 = thành công, mã khác = lỗi kèm mã', () => {
    expect(vtbStatus('00')).toEqual({ label: 'Thành công', tone: 'ok' })
    expect(vtbStatus('68')).toEqual({ label: '68', tone: 'error', title: 'Mã lỗi: 68' })
    expect(vtbStatus(undefined)).toEqual({ label: '', tone: 'none' })
  })

  it('số tiền: số dương định dạng vi-VN, còn lại giữ nguyên chữ ngân hàng', () => {
    expect(amountText('1250000')).toBe((1250000).toLocaleString('vi-VN'))
    expect(amountText('abc')).toBe('abc')
    expect(amountOf('x')).toBe(0)
    expect(pageTotal([{ amount: '100000' }, { amount: 50000 }, { amount: 'loi' }])).toBe(150000)
  })

  it('phân trang như màn cũ: « ‹ [1 …] 5 trang quanh trang đang xem [… N] › »', () => {
    expect(pageCount(57, 10)).toBe(6)
    expect(pageWindow(0, 10, 50)).toEqual([])
    expect(pageWindow(0, 57, 10)).toEqual([0, 1, 2, 3, 4, 5])
    expect(pageWindow(9, 500, 10)).toEqual([0, 'gap', 7, 8, 9, 10, 11, 'gap', 49])
    expect(pageWindow(49, 500, 10)).toEqual([0, 'gap', 45, 46, 47, 48, 49])
  })

  it('link chi tiết mở giao dịch trên cổng merchant VietinBank', () => {
    expect(transactionDetailUrl('A/B 1')).toBe('https://map.vietinbank.vn/trx-mgmt/ma/transaction-management/payment-transactions/A%2FB%201')
  })

  it('Excel: tiêu đề + từng giao dịch + dòng tổng', () => {
    const rows = transactionSheetRows([{ tranTime: '25/11/2026 09:00:00', amount: '200000', transactionNumber: 'FT1', status: '00' }])
    expect(rows[0]).toHaveLength(12)
    expect(rows[1]).toEqual([1, '25/11/2026 09:00:00', 200000, 'FT1', '', '', '', '', '', '', '', 'Thành công'])
    expect(rows[2]!.slice(0, 3)).toEqual([1, 'Tổng', 200000])
  })
})
