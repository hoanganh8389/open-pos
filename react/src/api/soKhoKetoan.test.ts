import { describe, expect, it } from 'vitest'
import { ledgerTotals } from '@/features/khoTonXuat/khoRows'
import { fromMh24, ledgerReportFromMh24, type Mh24Row } from './soKhoKetoan'

// Hai dòng lấy nguyên từ MH24 của kế toán trên máy local (chi nhánh CN02, 01/11 → 28/11/2026).
const BIOMIL: Mh24Row = {
  sku: '100021001', name: 'Biomil Plus 1 400g', unit: 'Lon', openQty: 0, inQty: 70, inReturnQty: 16, inTransferQty: 3, outTransferQty: 3,
  saleQty: 60, returnQty: 0, outAdjustQty: 0, adjustQty: 174, otherQty: 0, closeQty: 200,
}
const R1A: Mh24Row = {
  sku: 'R1A', name: 'Sữa thử R1 A', unit: 'Lon', openQty: 0, inQty: 0, inReturnQty: 0, inTransferQty: 0, outTransferQty: 0,
  saleQty: 28, returnQty: 0, outAdjustQty: 0, adjustQty: 200, otherQty: 0, closeQty: 172,
}

describe('Sổ kho theo mặt hàng đọc MH24 của kế toán', () => {
  it('đổi đủ 11 cột số sang cột của màn, giữ mã / tên / ĐVT', () => {
    expect(fromMh24(BIOMIL)).toEqual({
      sku: '100021001', ten: 'Biomil Plus 1 400g', dvt: 'Lon', ton_dau: 0, nhap: 70, nhap_lai: 16, nhap_nb: 3, xuat_nb: 3,
      xuat_ban: 60, xuat_tra: 0, xuat_dc: 0, dc_signed: 174, khac: 0, ton_cuoi: 200,
    })
  })

  it('tồn cuối = tồn đầu + nhập + nhập lại + nhập NB − xuất NB − xuất bán − xuất trả − xuất ĐC + ĐC ± + khác (như MH24)', () => {
    for (const r of [BIOMIL, R1A].map(fromMh24)) {
      const calc = r.ton_dau + r.nhap + r.nhap_lai + r.nhap_nb - r.xuat_nb - r.xuat_ban - r.xuat_tra - r.xuat_dc + r.dc_signed + r.khac
      expect(calc).toBe(r.ton_cuoi)
    }
  })

  it('báo cáo mang mã chi nhánh làm "Kho đang xem"; chân bảng cộng đúng', () => {
    const rep = ledgerReportFromMh24({ from: '2026-11-01', to: '2026-11-28', rows: [BIOMIL, R1A] }, 'CN02')
    expect(rep.shop).toBe('CN02')
    expect(rep.rows).toHaveLength(2)
    const t = ledgerTotals(rep.rows)
    expect(t.ton_cuoi).toBe(372)
    expect(t.xuat_ban).toBe(88)
  })
})
