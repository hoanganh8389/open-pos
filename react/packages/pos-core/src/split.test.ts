import { describe, expect, it } from 'vitest'
import { initialSplit, setSplitAmount, splitError, splitParts, toggleSplitRow, unassigned, validateSplitParts, type SplitMethod } from './split'

// Luật của POS cũ (pos-split-payment.js): dòng cân bằng, voucher mệnh giá, tổng khớp từng đồng.

const methods: SplitMethod[] = [
  { code: 'cash', name: 'Tiền mặt', kind: 'cash' },
  { code: 'card', name: 'Quẹt thẻ VietinBank', kind: 'card' },
  { code: 'voucher', name: 'Voucher', kind: 'voucher' },
  { code: 'voucher_20k', name: 'Voucher 20K - TGS Dokma', kind: 'voucher', denomination: 20000 },
]
const TOTAL = 245000
const amounts = (rows: { amount: number; active: boolean }[]) => rows.map((r) => (r.active ? r.amount : '-'))

describe('chia tiền nhiều hình thức', () => {
  it('mở ra: cả tổng đơn nằm ở dòng cân bằng (quẹt thẻ, chưa có QR)', () => {
    expect(amounts(initialSplit(methods, TOTAL))).toEqual(['-', 245000, '-', '-'])
  })

  it('gõ tiền mặt: phần còn lại tự dồn về thẻ', () => {
    let rows = initialSplit(methods, TOTAL)
    rows = setSplitAmount(rows, 0, 100000, methods, TOTAL)
    expect(amounts(rows)).toEqual([100000, 145000, '-', '-'])
    expect(splitError(rows, methods, TOTAL)).toBeNull()
  })

  it('tick voucher 20K: điền số tờ tối đa còn vừa, thẻ nhận phần lẻ', () => {
    let rows = setSplitAmount(initialSplit(methods, TOTAL), 0, 100000, methods, TOTAL)
    rows = toggleSplitRow(rows, 1, methods, TOTAL) // bỏ thẻ → còn thiếu 145.000
    rows = toggleSplitRow(rows, 3, methods, TOTAL)
    expect(amounts(rows)).toEqual([100000, '-', '-', 140000]) // 7 tờ
    expect(splitError(rows, methods, TOTAL)).toBe('Còn thiếu 5.000đ so với tổng đơn.')
    rows = toggleSplitRow(rows, 1, methods, TOTAL)
    expect(amounts(rows)).toEqual([100000, 5000, '-', 140000])
    expect(splitParts(rows, methods)).toEqual([
      { method: 'cash', amount: 100000 },
      { method: 'card', amount: 5000 },
      { method: 'voucher_20k', amount: 140000, voucherCount: 7 },
    ])
  })

  it('voucher lẻ mệnh giá, dòng tick mà 0đ, chưa chọn gì: chặn với câu rõ ràng', () => {
    let rows = setSplitAmount(initialSplit(methods, TOTAL), 3, 45000, methods, TOTAL)
    expect(splitError(rows, methods, TOTAL)).toBe('Voucher 20K - TGS Dokma: Phải là bội số của 20.000đ — gần nhất: 40.000đ')
    rows = toggleSplitRow(initialSplit(methods, TOTAL), 2, methods, TOTAL) // voucher trơn: còn thiếu 0 → 0đ
    expect(splitError(rows, methods, TOTAL)).toBe('Voucher: Chưa nhập số tiền')
    expect(splitError(toggleSplitRow(initialSplit(methods, TOTAL), 1, methods, TOTAL), methods, TOTAL)).toBe('Chọn ít nhất một hình thức thanh toán.')
  })

  it('gõ quá tổng thì kẹp về tổng; dòng cân bằng đang gõ thì không tự sửa', () => {
    const rows = setSplitAmount(initialSplit(methods, TOTAL), 0, 999999, methods, TOTAL)
    expect(amounts(rows)).toEqual([245000, 0, '-', '-'])
    const edited = setSplitAmount(setSplitAmount(initialSplit(methods, TOTAL), 0, 50000, methods, TOTAL), 1, 100000, methods, TOTAL)
    expect(amounts(edited)).toEqual([50000, 100000, '-', '-'])
    expect(unassigned(edited, TOTAL)).toBe(95000)
  })

  it('server kiểm lại: hình thức lạ, trùng, số tờ sai, tổng lệch', () => {
    expect(validateSplitParts([{ method: 'cash', amount: 245000 }], methods, TOTAL)).toBeNull()
    expect(validateSplitParts([{ method: 'momo', amount: 245000 }], methods, TOTAL)).toBe('Hình thức "momo" không có ở chi nhánh này.')
    expect(validateSplitParts([{ method: 'cash', amount: 1000 }, { method: 'cash', amount: 244000 }], methods, TOTAL)).toBe('Hình thức "Tiền mặt" bị chọn hai lần.')
    expect(validateSplitParts([{ method: 'voucher_20k', amount: 40000, voucherCount: 3 }, { method: 'cash', amount: 205000 }], methods, TOTAL)).toBe(
      'Voucher 20K - TGS Dokma: số tờ không khớp số tiền.',
    )
    expect(validateSplitParts([{ method: 'cash', amount: 250000 }], methods, TOTAL)).toBe('Đang thừa 5.000đ so với tổng đơn.')
    expect(validateSplitParts([], methods, TOTAL)).toBe('Chọn ít nhất một hình thức thanh toán.')
  })
})
