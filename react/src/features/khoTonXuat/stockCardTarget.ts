// [2026-11-25 Võ Hoàng] Mở Thẻ kho chi tiết đã chọn sẵn mã từ Sổ kho theo mặt hàng (như drill-down ?sku= của trang cũ) (đóng góp)
import { useSyncExternalStore } from 'react'

// Tab màn React khoá theo route (không mang ?sku=), nên mã cần soi đi qua kho nhỏ này: Sổ kho đặt mã rồi mở tab Thẻ kho; Thẻ kho
// (mới mở hay đang mở sẵn) nghe kho và nạp mã đó. `seq` tăng mỗi lần bấm để bấm lại cùng mã vẫn nạp lại.

export type StockCardTarget = { sku: string; seq: number; range?: { from: string; to: string } }

let target: StockCardTarget | null = null
const listeners = new Set<() => void>()

export const stockCardTarget = {
  get: () => target,
  set(sku: string, range?: StockCardTarget['range']) {
    target = { sku, seq: (target?.seq ?? 0) + 1, range }
    for (const l of listeners) l()
  },
  subscribe(l: () => void) {
    listeners.add(l)
    return () => listeners.delete(l)
  },
  /** Chỉ cho test. */
  reset: () => {
    target = null
  },
}

export function useStockCardTarget(): StockCardTarget | null {
  return useSyncExternalStore(stockCardTarget.subscribe, stockCardTarget.get, stockCardTarget.get)
}
