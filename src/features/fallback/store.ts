import { create } from 'zustand'
import { ApiError } from '@/api/client'
import { submitOrder } from '@/api/orders'
import type { Order, OrderDraft } from '@/api/types'
import { BOOT } from '@/app/boot'
import { WP_REST } from '@/api/qrGateway'
import { posDb } from '@/core/db'

// Chế độ dự phòng (D4; docs 16 §3): tự bật khi API kế toán lỗi liên tiếp FAIL_LIMIT lần; tự tắt khi phát lại được.
// Mỗi đơn dự phòng ghi HAI nơi: hàng đợi trên máy (IndexedDB, bảng kv) và WP (`POST tgs-pos/v1/fallback-orders` →
// local_ledger tạm, hoá đơn điện tử phát hành được trong ngày). Phát lại = gửi đúng draft (cùng id, cùng key,
// offlineCreatedAt) lên `POST /pos/orders`: server luôn nhận đơn offline (thiếu tồn → cờ oversold), không tạo trùng.

export const FAIL_LIMIT = 3
const QUEUE_KEY = 'fallbackQueue'

export type QueuedOrder = { key: string; draft: OrderDraft; order: Order; wpSaved: boolean; tries: number; queuedAt: string }

type FallbackState = {
  active: boolean
  manual: boolean
  failures: number
  queue: QueuedOrder[]
  replaying: boolean
  noteFailure: () => boolean
  noteSuccess: () => void
  setActive: (on: boolean, manual?: boolean) => void
  enqueue: (q: QueuedOrder) => Promise<void>
  replay: () => Promise<{ sent: number; left: number }>
  load: () => Promise<void>
}

async function persist(queue: QueuedOrder[]) {
  try {
    await posDb.kv.put({ key: QUEUE_KEY, value: queue })
  } catch {
    /* trình duyệt không cho IndexedDB: hàng đợi chỉ còn trong bộ nhớ + bản ở WP */
  }
}

export function fallbackUrl(): string {
  return new URL(`${WP_REST.replace(/\/?$/, '/')}tgs-pos/v1/fallback-orders`, globalThis.location?.origin ?? 'http://localhost').href
}

/** Gửi đơn dự phòng về WP. Lỗi không chặn bán (đơn vẫn ở hàng đợi máy). */
export async function saveToWp(order: Order, context: { saleSourceName?: string; paymentNames?: Record<string, string> }): Promise<boolean> {
  try {
    const res = await fetch(fallbackUrl(), {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', ...(BOOT?.wpNonce ? { 'X-WP-Nonce': BOOT.wpNonce } : {}) },
      body: JSON.stringify({ order, context }),
    })
    return res.ok
  } catch {
    return false
  }
}

export const useFallback = create<FallbackState>((set, get) => ({
  active: false,
  manual: false,
  failures: 0,
  queue: [],
  replaying: false,

  noteFailure: () => {
    const failures = get().failures + 1
    const active = get().active || failures >= FAIL_LIMIT
    set({ failures, active })
    return active
  },
  noteSuccess: () => set((s) => (s.manual ? { failures: 0 } : { failures: 0, active: s.queue.length > 0 ? s.active : false })),
  setActive: (on, manual = false) => set({ active: on, manual: on && manual, failures: 0 }),

  enqueue: async (q) => {
    const queue = [...get().queue.filter((x) => x.draft.id !== q.draft.id), q]
    set({ queue })
    await persist(queue)
  },

  replay: async () => {
    if (get().replaying) return { sent: 0, left: get().queue.length }
    set({ replaying: true })
    let sent = 0
    try {
      for (const q of [...get().queue]) {
        try {
          await submitOrder(q.draft, q.key, { retryDelaysMs: [] })
          sent++
          const queue = get().queue.filter((x) => x.draft.id !== q.draft.id)
          set({ queue })
          await persist(queue)
        } catch (e) {
          // Kế toán vẫn chết → dừng, lần sau thử lại. Bị từ chối hẳn (lỗi dữ liệu) → giữ lại để xử lý tay.
          set({ queue: get().queue.map((x) => (x.draft.id === q.draft.id ? { ...x, tries: x.tries + 1 } : x)) })
          if (!(e instanceof ApiError) || e.retryable) break
        }
      }
    } finally {
      set({ replaying: false })
    }
    const left = get().queue.length
    if (sent > 0 && left === 0 && !get().manual) set({ active: false, failures: 0 })
    return { sent, left }
  },

  load: async () => {
    try {
      const row = await posDb.kv.get(QUEUE_KEY)
      const queue = Array.isArray(row?.value) ? (row.value as QueuedOrder[]) : []
      if (queue.length) set({ queue, active: true })
    } catch {
      /* không có IndexedDB */
    }
  },
}))
