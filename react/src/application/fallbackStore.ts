import { create } from 'zustand'
import { ApiError, api } from '@/api/client'
import { submitOrder } from '@/api/orders'
import type { Order, OrderDraft } from '@/api/types'
import { BOOT } from '@/infrastructure/posBoot'
import { WP_REST } from '@/api/qrGateway'
import { posDb } from '@/core/db'

// Chế độ dự phòng (D4; docs 16 §3): tự bật khi API kế toán lỗi liên tiếp FAIL_LIMIT lần; tự tắt khi phát lại được.
// Mỗi đơn dự phòng ghi HAI nơi: hàng đợi trên máy (IndexedDB, bảng kv) và WP (`POST tgs-pos/v1/fallback-orders` →
// local_ledger tạm, hoá đơn điện tử phát hành được trong ngày). Phát lại = gửi đúng draft (cùng id, cùng key,
// offlineCreatedAt) lên `POST /pos/orders`: server luôn nhận đơn offline (thiếu tồn → cờ oversold), không tạo trùng.

export const FAIL_LIMIT = 3
const QUEUE_KEY = 'fallbackQueue'

export type QueuedOrder = { key: string; draft: OrderDraft; order: Order; wpSaved: boolean; tries: number; queuedAt: string }

/** [2026-12-01 01:50 PM Võ Hoàng] NT-BH-077: kết quả một lượt gửi bù — số đơn gửi được, còn lại, số đơn máy chủ nhận nhưng chờ quản lý duyệt (biên nhận). */
export type ReplayResult = { sent: number; left: number; pending: number; reasons: string[] }

/**
 * [2026-12-09 11:43 PM Võ Hoàng] NGHIEM-THU — NT-BH-112 (W-11): đơn dự phòng còn trên máy, chưa gửi về kế toán — số đơn + tổng
 * tiền. Máy chủ xếp đơn vào ca theo giờ NHẬN (ca đang mở lúc gửi bù), nên chốt ca khi còn đơn này thì ca thiếu đơn, két dư
 * đúng số tiền mặt của chúng (trái luật "POS không nợ, không dư") → màn Chốt ca chặn, dải dự phòng nhắc giữ máy. (đóng góp)
 */
export function pendingFallback(queue: QueuedOrder[]): { count: number; total: number } {
  return { count: queue.length, total: queue.reduce((t, q) => t + (Number(q.order?.total) || 0), 0) }
}

/** NT-BH-112: lý do chốt ca khi còn đơn dự phòng — ghép số đơn / tổng tiền vào ghi chú ca (máy chủ nhận tối đa 500 ký tự). */
export function fallbackCloseNote(p: { count: number; total: number }, reason: string, money: (n: number) => string): string {
  return `Còn ${p.count} đơn mất mạng chưa gửi kế toán (${money(p.total)}): ${reason.trim()}`.slice(0, 500)
}

type FallbackState = {
  active: boolean
  /** NT-BH-077 (L6): gửi bù bị 401 mà không xin lại được phiên → dải báo "tải lại trang (F5)". */
  authExpired: boolean
  manual: boolean
  failures: number
  queue: QueuedOrder[]
  replaying: boolean
  noteFailure: () => boolean
  noteSuccess: () => void
  setActive: (on: boolean, manual?: boolean) => void
  enqueue: (q: QueuedOrder) => Promise<void>
  replay: () => Promise<ReplayResult>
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
  authExpired: false,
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
    if (get().replaying) return { sent: 0, left: get().queue.length, pending: 0, reasons: [] }
    set({ replaying: true })
    let sent = 0
    let pending = 0
    const reasons: string[] = []
    const drop = async (id: string) => {
      sent++
      const queue = get().queue.filter((x) => x.draft.id !== id)
      set({ queue, authExpired: false })
      await persist(queue)
    }
    try {
      for (const q of [...get().queue]) {
        try {
          const r = await submitOrder(q.draft, q.key, { retryDelaysMs: [] })
          // NT-BH-077: biên nhận nghiệp vụ — máy chủ nhận đơn nhưng lệch (khuyến mại bản cũ, tính lại khác…) → chờ quản lý duyệt.
          const rv = (r.order as { offlineReview?: { outcome?: string; reasons?: { message?: string }[] } }).offlineReview
          if (rv?.outcome === 'pending_approval') {
            pending++
            reasons.push(...(rv.reasons ?? []).map((x) => x.message ?? '').filter(Boolean))
          }
          await drop(q.draft.id)
        } catch (e) {
          // NT-BH-077 (L6): hết phiên, xin vé mới không được → dừng, báo tải lại trang (không tăng số lần thử từng đơn).
          if (e instanceof ApiError && e.status === 401) {
            set({ authExpired: true })
            break
          }
          // Cùng mã đơn đã có ở kế toán (lần gửi trước khi bật dự phòng đã tới nơi; nội dung khác vì thêm giờ bán mất mạng) → coi như đã gửi.
          if (e instanceof ApiError && (e.code === 'ORDER_ID_REUSED' || e.code === 'IDEMPOTENCY_MISMATCH')) {
            const found = await api.get(`/pos/orders/${q.draft.id}`).then(() => true, () => false)
            if (found) {
              await drop(q.draft.id)
              continue
            }
          }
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
    return { sent, left, pending, reasons }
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
