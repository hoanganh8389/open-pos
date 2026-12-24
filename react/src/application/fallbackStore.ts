import { create } from 'zustand'
import { ApiError, LOCAL_SOURCE, api } from '@/api/client'
import { submitOrder } from '@/api/orders'
import type { Order, OrderDraft } from '@/api/types'
import { BOOT } from '@/infrastructure/posBoot'
import { WP_REST } from '@/api/qrGateway'
import { useSession } from '@/api/session'
import { posBranchScope } from '@/infrastructure/posBranchScope'
import { posDb } from '@/infrastructure/posDb'

// Chế độ dự phòng (D4; docs 16 §3): tự bật khi API kế toán lỗi liên tiếp FAIL_LIMIT lần; tự tắt khi phát lại được.
// Mỗi đơn dự phòng ghi HAI nơi: hàng đợi trên máy (IndexedDB, bảng kv) và WP (`POST tgs-pos/v1/fallback-orders` →
// local_ledger tạm, hoá đơn điện tử phát hành được trong ngày). Phát lại = gửi đúng draft (cùng id, cùng key,
// offlineCreatedAt) lên `POST /pos/orders`: server luôn nhận đơn offline (thiếu tồn → cờ oversold), không tạo trùng.

export const FAIL_LIMIT = 3
const LEGACY_KEY = 'fallbackQueue'
const queueKey = (scope: string | null) => scope ? 'fallbackQueue:v2:' + scope : LEGACY_KEY
export const currentFallbackScope = () => posBranchScope(useSession.getState().branchCode)
let replayRunning = false

export function canMirrorFallback(scope: string | null, local = LOCAL_SOURCE): boolean {
  // [2026-12-24 Võ Hoàng] G5 — nguồn `local`: WP là nơi ghi gốc, không ghi bản dự phòng (đơn chờ ở hàng đợi máy, gửi lại vào /pos/orders WP) (đóng góp)
  if (local) return false
  return scope !== null && scope === currentFallbackScope()
    && (!BOOT?.branchCode || scope === posBranchScope(BOOT.branchCode))
}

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
  scope: string | null
  legacyCount: number
  replaying: boolean
  noteFailure: () => boolean
  noteSuccess: () => void
  setActive: (on: boolean, manual?: boolean) => void
  enqueue: (q: QueuedOrder, scope?: string | null) => Promise<void>
  markWpSaved: (id: string, scope: string | null) => Promise<void>
  replay: () => Promise<ReplayResult>
  load: () => Promise<void>
}

async function readQueue(key: string): Promise<QueuedOrder[]> {
  const row = await posDb.kv.get(key)
  return Array.isArray(row?.value) ? row.value as QueuedOrder[] : []
}

async function updateQueue(scope: string | null, change: (queue: QueuedOrder[]) => QueuedOrder[]): Promise<number> {
  const key = queueKey(scope)
  return posDb.transaction('rw', posDb.kv, async () => {
    const queue = change(await readQueue(key))
    await posDb.kv.put({ key, value: queue })
    return queue.length
  })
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

export const useFallback = create<FallbackState>((set, get) => {
  const retained = new Map<string, QueuedOrder[]>()
  let loadRevision = 0

  async function update(scope: string | null, change: (queue: QueuedOrder[]) => QueuedOrder[]) {
    const previous = scope ? retained.get(scope) : undefined
    const visible = scope && get().scope === scope ? change(get().queue) : undefined
    if (scope && previous) retained.set(scope, change(previous))
    if (visible) set({ queue: visible })
    try {
      const count = await updateQueue(scope, change)
      if (!scope) set({ legacyCount: count })
    } catch {
      if (scope) retained.set(scope, visible ?? change(previous ?? []))
    }
  }

  return {
    active: false,
    authExpired: false,
    manual: false,
    failures: 0,
    queue: [],
    scope: null,
    legacyCount: 0,
    replaying: false,

    noteFailure: () => {
      const failures = get().failures + 1
      const active = get().active || failures >= FAIL_LIMIT
      set({ failures, active })
      return active
    },
    noteSuccess: () => set((s) => (s.manual ? { failures: 0 } : { failures: 0, active: s.queue.length > 0 ? s.active : false })),
    setActive: (on, manual = false) => set({ active: on, manual: on && manual, failures: 0 }),

    enqueue: (order, scope = currentFallbackScope()) => {
      if (!get().scope && scope && scope === currentFallbackScope()) set({ scope })
      return update(scope, queue => [...queue.filter(q => q.draft.id !== order.draft.id), order])
    },

    markWpSaved: (id, scope) => update(scope, queue =>
      queue.map(q => q.draft.id === id ? { ...q, wpSaved: true } : q)),

    replay: async () => {
      const scope = get().scope
      if (!scope || scope !== currentFallbackScope() || replayRunning) return { sent: 0, left: get().queue.length, pending: 0, reasons: [] }
      replayRunning = true
      set({ replaying: true })
      let sent = 0
      let pending = 0
      const reasons: string[] = []
      const remove = (id: string) => update(scope, queue => queue.filter(q => q.draft.id !== id))
      const drop = async (id: string) => {
        sent++
        if (get().scope === scope) set({ authExpired: false })
        await remove(id)
      }
      try {
        for (const q of [...get().queue]) {
          if (scope !== currentFallbackScope()) break
          if (q.draft.branchCode && posBranchScope(q.draft.branchCode) !== scope) continue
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
            if (scope !== currentFallbackScope()) break
            // NT-BH-077 (L6): hết phiên, xin vé mới không được → dừng, báo tải lại trang (không tăng số lần thử từng đơn).
            if (e instanceof ApiError && e.status === 401) {
              set({ authExpired: true })
              break
            }
            // Cùng mã đơn đã có ở kế toán (lần gửi trước khi bật dự phòng đã tới nơi; nội dung khác vì thêm giờ bán mất mạng) → coi như đã gửi.
            if (e instanceof ApiError && (e.code === 'ORDER_ID_REUSED' || e.code === 'IDEMPOTENCY_MISMATCH')) {
              const found = await api.get(`/pos/orders/${q.draft.id}`).then(() => true, () => false)
              if (scope !== currentFallbackScope()) break
              if (found) {
                await drop(q.draft.id)
                continue
              }
            }
            // Kế toán vẫn chết → dừng, lần sau thử lại. Bị từ chối hẳn (lỗi dữ liệu) → giữ lại để xử lý tay.
            await update(scope, queue => queue.map(x => x.draft.id === q.draft.id ? { ...x, tries: x.tries + 1 } : x))
            if (!(e instanceof ApiError) || e.retryable) break
          }
        }
      } finally {
        replayRunning = false
        set({ replaying: false })
      }
      const left = get().scope === scope ? get().queue.length : await readQueue(queueKey(scope)).then(q => q.length, () => 0)
      if (get().scope === scope && sent > 0 && left === 0 && !get().manual) set({ active: false, failures: 0 })
      return { sent, left, pending, reasons }
    },

    load: async () => {
      const scope = currentFallbackScope()
      const revision = ++loadRevision
      if (scope !== get().scope) {
        const switching = get().scope !== null
        set({ scope, queue: scope ? retained.get(scope) ?? [] : [], authExpired: false, ...(switching ? { active: false, manual: false, failures: 0 } : {}) })
      }
      const before = get().queue
      try {
        const [legacy, queue] = await Promise.all([
          readQueue(LEGACY_KEY),
          scope ? readQueue(queueKey(scope)) : Promise.resolve([]),
        ])
        if (revision !== loadRevision || get().scope !== scope || scope !== currentFallbackScope()) return
        set({ legacyCount: legacy.length })
        if (get().queue !== before) return get().load()
        const merged = [...new Map([...queue, ...before].map(q => [q.draft.id, q])).values()]
        if (merged.length) set({ queue: merged, active: true })
      } catch {
        // IndexedDB can be unavailable.
      }
    },
  }
})

useSession.subscribe((next, previous) => {
  if (posBranchScope(next.branchCode) !== posBranchScope(previous.branchCode)) void useFallback.getState().load()
})
