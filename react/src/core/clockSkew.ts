// [2026-12-23 10:59 PM Võ Hoàng] NGHIEM-THU — chốt 23/12 mục 4: đo độ lệch giờ máy chủ kế toán so với giờ máy bán (đóng góp)
import { create } from 'zustand'

// Bối cảnh: máy chủ kế toán của một cửa hàng chậm 1 giờ → hạn mã QR (máy chủ đặt = giờ của nó + 5 phút) đã qua theo giờ thật nên hộp QR
// báo hết hạn ngay, tạo mã mới cũng vậy. POS không sửa được giờ máy chủ, chỉ:
//  1. đo độ lệch (giờ máy chủ − giờ máy bán) và cảnh báo khi quá SKEW_WARN_MS, để kỹ thuật chỉnh NTP;
//  2. tính thời gian còn lại của mã QR theo giờ máy chủ (Date.now() + độ lệch) — máy thu ngân lệch giờ cũng không làm sai đếm ngược.
// Nguồn: `serverNow` (ISO 8601) trong phản hồi bootstrap (chính xác tới mili giây) — ưu tiên; không có thì header HTTP `Date` của
// phản hồi API (chính xác tới giây; khác nguồn gốc mà máy chủ không mở header thì trình duyệt giấu → bỏ qua). Không có nguồn → không cảnh báo.

/** Lệch quá ngưỡng này (1 phút) thì cảnh báo. */
export const SKEW_WARN_MS = 60_000

export type SkewSource = 'serverNow' | 'dateHeader'

/**
 * Độ lệch (ms) = giờ máy chủ − giờ máy bán tại lúc máy chủ trả lời. Lúc máy chủ trả lời coi như giữa lúc gửi và lúc nhận (trừ nửa thời
 * gian chờ). Giờ máy chủ không đọc được → null.
 */
export function measureSkew(serverTime: string | null | undefined, sentAt: number, receivedAt: number): number | null {
  if (!serverTime) return null
  const server = Date.parse(serverTime)
  if (!Number.isFinite(server) || !Number.isFinite(sentAt) || !Number.isFinite(receivedAt)) return null
  const local = receivedAt >= sentAt ? sentAt + (receivedAt - sentAt) / 2 : receivedAt
  return Math.round(server - local)
}

/** Lệch đáng cảnh báo (cả nhanh lẫn chậm). */
export const skewWarn = (skewMs: number | null | undefined): boolean => skewMs != null && Math.abs(skewMs) > SKEW_WARN_MS

/** "chậm 60 phút" / "nhanh 2 phút" (làm tròn phút, tối thiểu 1). */
export function skewText(skewMs: number): string {
  const min = Math.max(1, Math.round(Math.abs(skewMs) / 60_000))
  return `${skewMs < 0 ? 'chậm' : 'nhanh'} ${min} phút`
}

/** Câu cảnh báo hiện ở hộp QR và màn bán. */
export const skewMessage = (skewMs: number) =>
  `Giờ máy chủ kế toán ${skewText(skewMs)} so với giờ thật — báo kỹ thuật chỉnh giờ (NTP). Mã QR có thể hết hạn sai.`

/** Số giây còn lại tới hạn, tính theo giờ máy chủ (giờ máy bán + độ lệch). Hạn không đọc được → 0. */
export function secondsLeft(expiresAt: string | number, localNow: number, skewMs: number | null | undefined): number {
  const exp = typeof expiresAt === 'number' ? expiresAt : Date.parse(expiresAt)
  if (!Number.isFinite(exp)) return 0
  return Math.max(0, Math.round((exp - (localNow + (skewMs ?? 0))) / 1000))
}

type ClockSkewState = {
  skewMs: number | null
  source: SkewSource | null
  /** Ghi một lần đo. `serverNow` luôn thắng; header `Date` chỉ dùng khi chưa có `serverNow`. */
  note: (skewMs: number | null, source: SkewSource) => void
}

export const useClockSkew = create<ClockSkewState>((set, get) => ({
  skewMs: null,
  source: null,
  note: (skewMs, source) => {
    if (skewMs === null) return
    if (source === 'dateHeader' && get().source === 'serverNow') return
    set({ skewMs, source })
  },
}))

/** Ghi độ lệch đo từ một phản hồi (gọi ở client API / bootstrap). */
export function noteServerTime(serverTime: string | null | undefined, sentAt: number, receivedAt: number, source: SkewSource): void {
  useClockSkew.getState().note(measureSkew(serverTime, sentAt, receivedAt), source)
}
