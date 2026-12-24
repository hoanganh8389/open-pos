import type { CashCountLine } from '@/api/types'
import { ApiError } from '@/api/client'

// [2026-12-23 10:58 PM Võ Hoàng] NGHIEM-THU — chốt 23/12 mục 6 (6c-A): mệnh giá đếm két lúc chốt ca + tính tổng / dòng gửi máy chủ (đóng góp)

export const DENOMS = [500_000, 200_000, 100_000, 50_000, 20_000, 10_000, 5_000, 2_000, 1_000] as const
export const denomLabel = (n: number) => n.toLocaleString('vi-VN')

/** Bảng đếm két → dòng gửi máy chủ (chỉ dòng có số tờ > 0), tiền lẻ khác, tổng; `filled` = đã nhập ít nhất một ô (két trống ghi 0). */
export function cashCountOf(qty: Partial<Record<number, number>>, other: number | undefined) {
  const cashCount: CashCountLine[] = DENOMS.filter((d) => (qty[d] ?? 0) > 0).map((d) => ({ denom: d, qty: qty[d]! }))
  const cashOther = other ?? 0
  const total = cashCount.reduce((sum, l) => sum + l.denom * l.qty, 0) + cashOther
  const filled = other !== undefined || DENOMS.some((d) => qty[d] !== undefined)
  return { cashCount, cashOther, total, filled }
}

// [2026-12-24 Võ Hoàng] Chốt ca: kế toán trả 400 VALIDATION_ERROR, details.field = 'cashCount' (bản đầu có reason POS_CASH_COUNT_MISMATCH,
// client đổi thành CASH_COUNT_MISMATCH — vẫn nhận cả hai) khi Σ mệnh giá × số tờ + tiền lẻ ≠ tiền đếm được → hiện câu máy chủ (nêu hai số), không có thì câu "đếm lại". (đóng góp)
/** Câu báo lỗi chốt ca cho thu ngân. */
export function shiftCloseError(e: unknown): string {
  if (e instanceof ApiError) {
    const field = (e.details as { field?: unknown } | null | undefined)?.field
    if (e.code === 'CASH_COUNT_MISMATCH' || (e.code === 'VALIDATION_ERROR' && field === 'cashCount')) return e.serverMessage.trim() || 'Tiền đếm theo mệnh giá không khớp tiền đếm được — đếm lại két.'
    return e.message
  }
  return 'Không chốt được ca, thử lại.'
}
