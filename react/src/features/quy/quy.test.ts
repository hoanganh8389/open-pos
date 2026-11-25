import { describe, expect, it } from 'vitest'
import { defaultDescription, entryHint, entryProblem, fixRange, formatAmountInput, fundSheetRows, parseAmount, quickRange, resolveOption, transferInput, transferProblem, vnDate } from './quy'
import type { CashFundState } from './api'

// Luật của trang cũ (pos-cash-fund.php, pos-money-transfer.php) giữ nguyên ở màn React.

describe('quỹ — hàm thuần', () => {
  it('ô tiền: bỏ ký tự ngoài số, chấm nghìn', () => {
    expect(parseAmount('1.500.000đ')).toBe(1_500_000)
    expect(formatAmountInput('1500000')).toBe('1.500.000')
    expect(formatAmountInput('abc')).toBe('')
  })

  it('kiểm ghi sổ: > 0 và chia hết 1.000 (cùng câu trang cũ)', () => {
    expect(entryProblem(0)).toBe('Nhập số tiền lớn hơn 0.')
    expect(entryProblem(1500)).toBe('Tiền mặt phải chia hết cho 1.000. Số 1.500 có lẻ — kiểm tra lại.')
    expect(entryProblem(12_000)).toBe('')
    expect(entryHint('opening_cash')).toMatch(/NGÀY TRƯỚC/)
    expect(entryHint('bank_deposit')).toMatch(/Chuyển quỹ/)
    expect(entryHint('other_in')).toBe('')
  })

  it('khoảng ngày: chọn nhanh lùi từ hôm nay; từ > đến thì kéo đến theo', () => {
    expect(quickRange('today', '2026-11-25')).toEqual({ from: '2026-11-25', to: '2026-11-25' })
    expect(quickRange('7', '2026-11-25')).toEqual({ from: '2026-11-19', to: '2026-11-25' })
    expect(quickRange('30', '2026-03-01')).toEqual({ from: '2026-01-31', to: '2026-03-01' })
    expect(fixRange('2026-11-26', '2026-11-20')).toEqual({ from: '2026-11-26', to: '2026-11-26' })
    expect(vnDate('2026-11-05')).toBe('05/11/2026')
  })

  it('phiếu chuyển tiền: khớp danh mục theo mã / tên / "MÃ — TÊN" (bỏ dấu), kiểm trước khi lưu', () => {
    const branches = [
      { code: '26002', srid: '26002', name: 'Thế Giới Sữa' },
      { code: 'VP', srid: 'VP', name: 'Văn phòng' },
    ]
    expect(resolveOption(branches, 'the gioi sua')?.code).toBe('26002')
    expect(resolveOption(branches, '26002 — Thế Giới Sữa')?.code).toBe('26002')
    expect(resolveOption(branches, 'vp')?.code).toBe('VP')
    expect(resolveOption(branches, 'không có')).toBeNull()
    expect(transferProblem(null, branches[1]!, 1000)).toBe('Chọn chi nhánh gửi trong danh sách.')
    expect(transferProblem(branches[0]!, null, 1000)).toBe('Chọn chi nhánh nhận trong danh sách.')
    expect(transferProblem(branches[0]!, branches[0]!, 1000)).toBe('Chi nhánh gửi và nhận trùng nhau.')
    expect(transferProblem(branches[0]!, branches[1]!, 0)).toBe('Nhập số tiền hợp lệ.')
    expect(defaultDescription(branches[0]!, '2026-11-25')).toBe('26002 Thế Giới Sữa nộp tiền doanh số ngày 25/11/2026')
    const input = transferInput({ from: branches[0]!, to: branches[1]!, fromBank: null, toBank: { code: 'ICB', id: 'ICB', name: 'VietinBank' }, reason: ' CPCT ', recvReason: 'TPCT', amount: 3_500_000, date: '2026-11-25', shift: 'Sáng', description: ' Nộp ' })
    expect(input).toEqual({ from_srid: '26002', from_code: '26002', to_srid: 'VP', to_code: 'VP', from_bank_id: '', to_bank_id: 'ICB', reason_code: 'CPCT', recv_reason_code: 'TPCT', amount: '3500000', transfer_date: '2026-11-25', shift: 'Sáng', description: 'Nộp' })
  })

  it('Excel: ba phần như file .xls trang cũ, sổ theo ngày cũ → mới', () => {
    const s = {
      from: '2026-11-01', to: '2026-11-02', open_date: '2026-10-01', balance: 1000, status: { label: 'Tốt' },
      book: [
        { date: '2026-11-02', opening: 500, cash_sale: 500, manual_in: 0, cash_refund: 0, deposit: 0, manual_out: 0, closing: 1000 },
        { date: '2026-11-01', opening: 0, cash_sale: 500, manual_in: 0, cash_refund: 0, deposit: 0, manual_out: 0, closing: 500 },
      ],
      entries: [{ entry_code: 'QUY1', entry_date: '2026-11-01', type_label: 'Chi khác', direction: 2, amount: 3000, note: 'x', user_name: 'A' }],
      vouchers: [{ code: 'CT1', date: '2026-11-02', amount: 2000, note: '' }],
    } as unknown as CashFundState
    const rows = fundSheetRows(s, 'Shop A')
    expect(rows[0]).toEqual(['SỔ QUỸ TIỀN MẶT — Shop A'])
    const head = rows.findIndex((r) => r[0] === 'Ngày')
    expect(rows[head + 1]![0]).toBe('01/11/2026')
    expect(rows.find((r) => r[0] === 'QUY1')).toEqual(['QUY1', '01/11/2026', 'Chi khác', '', 3000, 'x', 'A'])
    expect(rows.find((r) => r[0] === 'CT1')).toEqual(['CT1', '02/11/2026', 2000, ''])
  })
})
