// [2026-12-17 Võ Hoàng] Bấm tab ghim "Phiếu chuyển kho" khi đang nháy số → màn mở chế độ "Cần xử lý": đúng các dòng làm tab nháy, mọi ngày (đóng góp)
import { useSyncExternalStore } from 'react'

// Tab màn React khoá theo route, nên lệnh "lọc phiếu gây nháy" đi qua kho nhỏ này (cùng khuôn stockCardTarget): thanh tab đặt lệnh rồi mở
// tab; màn Phiếu chuyển kho (mới mở hay đang mở sẵn) nghe và chuyển chế độ. `seq` tăng mỗi lần bấm để bấm lại vẫn lọc lại.

let seq = 0
let pending = false
const listeners = new Set<() => void>()

export const transferFocus = {
  get: () => seq,
  set() {
    seq += 1
    pending = true
    for (const l of listeners) l()
  },
  subscribe(l: () => void) {
    listeners.add(l)
    return () => listeners.delete(l)
  },
  /** Màn nhận lệnh: true một lần cho mỗi lần bấm (màn mở sau cú bấm vẫn nhận được). */
  take(): boolean {
    const p = pending
    pending = false
    return p
  },
  /** Chỉ cho test. */
  reset: () => {
    seq = 0
    pending = false
  },
}

/** Số lần bấm tab đang nháy (0 = chưa bấm lần nào). */
export function useTransferFocus(): number {
  return useSyncExternalStore(transferFocus.subscribe, transferFocus.get, transferFocus.get)
}
