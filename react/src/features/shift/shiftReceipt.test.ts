// [2026-12-14 09:55 AM Võ Hoàng] NT-BH-123: phiếu chốt ca in dòng Chuyển tiền khi trong ca có phiếu chuyển tiền (đóng góp)
import { describe, expect, it } from 'vitest'
import type { ShiftReport } from '@/api/types'
import { buildShiftReceipt } from './shiftReceipt'

const base = {
  id: 's1', cashier: 'Lan', openedAt: '2026-12-14T01:00:00Z', closedAt: '2026-12-14T10:00:00Z', orderCount: 2, total: 1_400_000, byPayment: [],
  returnCount: 0, cashRefunds: 0, openingCash: 5_000_000, cashSales: 1_400_000, expectedCash: 1_400_000, countedCash: 1_400_000, difference: 0, forced: false,
} as unknown as ShiftReport

describe('NT-BH-123 — phiếu chốt ca', () => {
  it('có phiếu nộp tiền trong ca → dòng "Chuyển tiền (1 phiếu)" −5.000.000 trước Két phải có', () => {
    const m = buildShiftReceipt({ ...base, cashTransferOut: 5_000_000, cashTransferIn: 0, cashTransfers: [{ docNo: 'CT1', amount: -5_000_000 }] }, { store: { name: 'CN01' } })
    const labels = m.payment.map((p) => p.label)
    expect(labels).toEqual(['Tiền đầu ca', 'Tiền mặt bán', 'Chuyển tiền (1 phiếu)', 'Két phải có', 'Đếm được', 'Chênh lệch'])
    expect(m.payment[2]!.value).toContain('5.000.000')
  })
  it('không có phiếu chuyển tiền (hoặc kế toán bản cũ) → không có dòng Chuyển tiền', () => {
    expect(buildShiftReceipt(base, { store: { name: 'CN01' } }).payment.map((p) => p.label)).not.toContain('Chuyển tiền (0 phiếu)')
  })
})

// [2026-12-23 10:58 PM Võ Hoàng] NGHIEM-THU — chốt 23/12 mục 6: phiếu in bảng đếm két + việc chuyển ca sau (đóng góp)
describe('chốt 23/12 mục 6 — phiếu chốt ca', () => {
  const counted = { cashCount: [{ denom: 100_000, qty: 4 }], cashOther: 0, warnings: [{ kind: 'held_tabs_local', count: 1, message: 'Còn 1 hoá đơn đang giữ trên máy này (chưa thanh toán)' }] }
  it('kế toán trả cashCount → in theo kế toán; mục Việc chuyển ca sau gộp cảnh báo máy chủ + máy bán', () => {
    const m = buildShiftReceipt(
      { ...base, cashCount: [{ denom: 500_000, qty: 2 }], cashOther: 5_000, warnings: [{ kind: 'online_open', count: 1, message: 'Còn 1 đơn online chưa xử lý' }] },
      { store: { name: 'CN01' }, counted },
    )
    const labels = m.loyalty.map((r) => r.label)
    expect(labels).toEqual(['Đếm két theo mệnh giá', '500.000 × 2', 'Tiền lẻ khác', 'Việc chuyển ca sau', '• Còn 1 đơn online chưa xử lý', '• Còn 1 hoá đơn đang giữ trên máy này (chưa thanh toán)'])
    expect(m.loyalty[1]!.value).toContain('1.000.000')
  })
  it('kế toán bản cũ (không trả cashCount) → in số vừa đếm trên máy', () => {
    const m = buildShiftReceipt(base, { store: { name: 'CN01' }, counted: { ...counted, warnings: [] } })
    expect(m.loyalty.map((r) => r.label)).toEqual(['Đếm két theo mệnh giá', '100.000 × 4'])
  })
})
