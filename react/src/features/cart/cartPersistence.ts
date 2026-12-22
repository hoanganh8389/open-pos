import type { PosDb } from '@/infrastructure/posDb'
import { dropExpired, initialCart, upgradeLine, type CartState, type InvoiceTab, type StoredCartLine } from './cartLogic'

// Lưu giỏ xuống IndexedDB (thay localStorage.tgs_pos_cart_state của POS cũ, docs 07 §3):
// gom thay đổi 300ms rồi chỉ ghi tab vừa đổi, xoá tab đã đóng. Tải lại trang / mất điện không mất giỏ.

export const SAVE_DEBOUNCE_MS = 300
const ACTIVE_KEY = 'cart.activeId'

export async function loadCart(db: PosDb, now: number): Promise<CartState> {
  const [tabs, active] = await Promise.all([db.cartTable<InvoiceTab>().toArray(), db.kv.get(ACTIVE_KEY)])
  if (tabs.length === 0) return initialCart(now)
  tabs.sort((a, b) => a.no - b.no)
  for (const t of tabs) t.lines = (t.lines as StoredCartLine[]).map(upgradeLine)
  const state = dropExpired({ tabs, activeId: typeof active?.value === 'string' ? active.value : tabs[0]!.id }, now)
  const kept = new Set(state.tabs.map((t) => t.id))
  const expired = tabs.filter((t) => !kept.has(t.id)).map((t) => t.id)
  if (expired.length) await db.cartTable<InvoiceTab>().bulkDelete(expired)
  return state
}

/** So hai state, ghi tab mới / đổi (so tham chiếu: cartLogic luôn tạo object mới khi đổi), xoá tab đã mất. */
export async function saveCartDiff(db: PosDb, prev: CartState | null, next: CartState): Promise<void> {
  const prevById = new Map((prev?.tabs ?? []).map((t) => [t.id, t]))
  const changed: InvoiceTab[] = next.tabs.filter((t) => prevById.get(t.id) !== t)
  const nextIds = new Set(next.tabs.map((t) => t.id))
  const removed = [...prevById.keys()].filter((id) => !nextIds.has(id))
  const cartTabs = db.cartTable<InvoiceTab>()
  await db.transaction('rw', cartTabs, db.kv, async () => {
    if (changed.length) await cartTabs.bulkPut(changed)
    if (removed.length) await cartTabs.bulkDelete(removed)
    if (prev?.activeId !== next.activeId) await db.kv.put({ key: ACTIVE_KEY, value: next.activeId })
  })
}

export type AutoSave = {
  /** Ghi ngay phần đang chờ, không đợi khoảng gom. Dùng cho bước không được mất (thanh toán). */
  flush: () => Promise<void>
  /** Ngừng theo dõi và ghi nốt phần đang chờ. */
  stop: () => Promise<void>
}

/**
 * Theo dõi state và ghi xuống DB sau mỗi khoảng lặng.
 * `saved` là state đã nằm trong DB: lần đầu chính là state vừa nạp.
 */
export function autoSave(
  db: PosDb,
  initial: CartState,
  subscribe: (listener: (state: CartState) => void) => () => void,
  onError: (err: unknown) => void,
): AutoSave {
  let saved: CartState | null = null
  let pending: CartState = initial
  let timer: ReturnType<typeof setTimeout> | undefined
  let chain = saveCartDiff(db, null, initial).then(() => {
    saved = initial
  }, onError)

  const flush = () => {
    clearTimeout(timer)
    timer = undefined
    const next = pending
    chain = chain.then(() => saveCartDiff(db, saved, next)).then(() => {
      saved = next
    }, onError)
    return chain
  }

  const unsubscribe = subscribe((state) => {
    pending = state
    clearTimeout(timer)
    timer = setTimeout(flush, SAVE_DEBOUNCE_MS)
  })

  return {
    flush,
    stop: async () => {
      unsubscribe()
      await flush()
    },
  }
}
