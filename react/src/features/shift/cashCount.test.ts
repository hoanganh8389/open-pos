import { describe, expect, it } from 'vitest'
import { ApiError, toApiErrorBody } from '@/api/client'
import { cashCountOf, shiftCloseError } from './cashCount'

// [2026-12-24 Võ Hoàng] Chốt 23/12 mục 6: tổng đếm két + câu lỗi khi kế toán báo lệch mệnh giá (400 VALIDATION_ERROR, POS_CASH_COUNT_MISMATCH). (đóng góp)

describe('đếm két theo mệnh giá', () => {
  it('chỉ gửi dòng có tờ, cộng tiền lẻ khác', () => {
    expect(cashCountOf({ 500_000: 2, 10_000: 0 }, 5_000)).toEqual({ cashCount: [{ denom: 500_000, qty: 2 }], cashOther: 5_000, total: 1_005_000, filled: true })
    expect(cashCountOf({}, undefined).filled).toBe(false)
  })
})

describe('shiftCloseError', () => {
  const mismatch = (message: string) =>
    new ApiError(400, toApiErrorBody({ code: 'VALIDATION_ERROR', message, details: { reason: 'POS_CASH_COUNT_MISMATCH', field: 'cashCount', counted: 100, sum: 90 } }))

  it('kế toán báo lệch mệnh giá → câu của máy chủ (nêu hai số)', () => {
    const e = mismatch('Tiền đếm theo mệnh giá (90) khác tiền đếm được (100) — đếm lại')
    expect(e.code).toBe('CASH_COUNT_MISMATCH')
    expect(shiftCloseError(e)).toBe('Tiền đếm theo mệnh giá (90) khác tiền đếm được (100) — đếm lại')
  })

  it('kế toán bản sau: VALIDATION_ERROR chỉ kèm field cashCount (không reason) → vẫn câu của máy chủ', () => {
    const e = new ApiError(400, toApiErrorBody({ code: 'VALIDATION_ERROR', message: 'Tiền đếm theo mệnh giá (90) khác tiền đếm được (100) — đếm lại', details: { field: 'cashCount', counted: 100, sum: 90 } }))
    expect(shiftCloseError(e)).toBe('Tiền đếm theo mệnh giá (90) khác tiền đếm được (100) — đếm lại')
  })

  it('máy chủ không kèm câu → câu "đếm lại két"', () => {
    expect(shiftCloseError(mismatch(''))).toBe('Tiền đếm theo mệnh giá không khớp tiền đếm được — đếm lại két.')
  })

  it('lỗi khác giữ câu của ApiError; lỗi lạ → câu chung', () => {
    expect(shiftCloseError(new ApiError(409, { code: 'CONFLICT', message: 'Ca đã chốt' }))).toBe('Ca đã chốt')
    expect(shiftCloseError(new Error('x'))).toBe('Không chốt được ca, thử lại.')
  })
})
