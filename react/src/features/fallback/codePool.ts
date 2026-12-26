import { useEffect } from 'react'
import { create } from 'zustand'
import { uuidv7 } from '@tgs/pos-core'
import { api, KETOAN_MODULE, LOCAL_SOURCE } from '@/api/client'
import { posDb } from '@/infrastructure/posDb'

// [2026-12-01 01:20 PM Võ Hoàng] NT-BH-077 (L4) — dải số phiếu thật giữ sẵn trên máy (đóng góp):
// có mạng + ca đang mở → máy xin dải số thật (POST /pos/sequences/reserve) cho đủ POOL_SIZE, lưu IndexedDB theo cửa hàng; còn dưới
// POOL_LOW thì xin thêm. Đơn (có mạng hay dự phòng) dùng số đầu dải, xong bỏ khỏi dải → bill dự phòng in số thật, tra được sau gửi bù.
// Hết dải mới dùng mã DP… (đường cuối). Dải hết hạn (expiresAt) thì bỏ. Số đã cấp mà không dùng hiện ở báo cáo "Số bill bị thiếu".

export const POOL_SIZE = 50
export const POOL_LOW = 20
export const POOL_WARN = 10

/**
 * `spent` (G9a): số máy đã in lên bill mà website có thể chưa biết (đơn mất mạng còn ở hàng đợi). Website trả lại số "chưa dùng" của máy khi
 * xin dải → không được gộp lại các số này (in trùng số). Giữ SPENT_KEEP số gần nhất.
 */
export type CodePool = { branch: string; codes: string[]; expiresAt: string | null; spent?: string[] }
export const SPENT_KEEP = 1000
// [2026-12-24 Võ Hoàng] G5 — nguồn `local`: số do WP cấp, giữ riêng một ngăn (không lẫn số kế toán đã giữ trước khi đổi nguồn) (đóng góp)
export const kvKey = (branch: string, local = LOCAL_SOURCE) => (local ? `codePool:local:${branch}` : `codePool:${branch}`)

/** Bỏ dải đã hết hạn. */
export function livePool(p: CodePool | null, now = Date.now()): CodePool | null {
  if (!p) return null
  if (p.expiresAt && Date.parse(p.expiresAt) <= now) return { ...p, codes: [], expiresAt: null }
  return p
}

/** Số cần xin thêm (0 = đủ): còn dưới POOL_LOW thì xin cho đủ POOL_SIZE. */
export function needMore(p: CodePool | null): number {
  const n = p?.codes.length ?? 0
  return n < POOL_LOW ? POOL_SIZE - n : 0
}

/** Gộp dải mới vào dải đang giữ (bỏ trùng, giữ thứ tự cấp). Dải mới có hạn khác → lấy hạn sớm hơn của phần còn lại. */
export function mergePool(p: CodePool | null, branch: string, codes: readonly string[], expiresAt: string | null): CodePool {
  const same = p?.branch === branch
  const old = same ? p.codes : []
  // [2026-12-26 Võ Hoàng] G9a — số đã in (spent) không bao giờ quay lại dải, kể cả khi website trả lại vì chưa nhận đơn gửi bù (đóng góp)
  const spent = same ? (p.spent ?? []) : []
  const all = [...old, ...codes.filter((c) => !old.includes(c) && !spent.includes(c))]
  const exp = [same ? p.expiresAt : null, expiresAt].filter((x): x is string => Boolean(x)).sort()[0] ?? null
  return { branch, codes: all, expiresAt: exp, ...(spent.length ? { spent } : {}) }
}

type PoolState = {
  pool: CodePool | null
  loading: boolean
  load: (branch: string) => Promise<void>
  /** Số đầu dải (không bỏ — bỏ khi đơn đã ghi: `consume`). */
  peek: () => string | undefined
  /** `local` (G9a): ghi số vào `spent` (mặc định theo nguồn của shop). */
  consume: (code: string, local?: boolean) => Promise<void>
  refill: (branch: string, businessDate: string) => Promise<void>
}

async function save(p: CodePool) {
  try {
    await posDb.kv.put({ key: kvKey(p.branch), value: p })
  } catch {
    /* nuot-loi: không có IndexedDB — dải chỉ trong bộ nhớ */
  }
}

export const useCodePool = create<PoolState>((set, get) => ({
  pool: null,
  loading: false,
  load: async (branch) => {
    try {
      const row = await posDb.kv.get(kvKey(branch))
      set({ pool: livePool((row?.value as CodePool | undefined) ?? { branch, codes: [], expiresAt: null }) })
    } catch {
      set({ pool: { branch, codes: [], expiresAt: null } }) // nuot-loi: không có IndexedDB
    }
  },
  peek: () => livePool(get().pool)?.codes[0],
  consume: async (code, local = LOCAL_SOURCE) => {
    const p = get().pool
    if (!p || !p.codes.includes(code)) return
    // Shop nguồn ketoan giữ nguyên như cũ (không ghi spent).
    const next = { ...p, codes: p.codes.filter((c) => c !== code), ...(local ? { spent: [...(p.spent ?? []).filter((c) => c !== code), code].slice(-SPENT_KEEP) } : {}) }
    set({ pool: next })
    await save(next)
  },
  refill: async (branch, businessDate) => {
    if (get().loading) return
    const cur = livePool(get().pool?.branch === branch ? get().pool : null)
    const count = needMore(cur)
    if (!count) return
    set({ loading: true })
    try {
      const { data } = await api.post<{ codes: string[]; expiresAt: string }>('/pos/sequences/reserve', { kind: 'sale', count, businessDate }, { idempotencyKey: uuidv7() })
      const next = mergePool(livePool(get().pool), branch, data.codes, data.expiresAt ?? null)
      set({ pool: next })
      await save(next)
    } catch {
      /* nuot-loi: mất mạng / máy chủ chưa cấp — lần sau xin lại; dải đang giữ vẫn dùng */
    } finally {
      set({ loading: false })
    }
  },
}))

/**
 * Giữ dải số: nạp dải đã lưu khi biết cửa hàng; có mạng + ca đang mở thì xin thêm khi thiếu (mỗi 2 phút kiểm lại).
 * [2026-12-26 Võ Hoàng] G9a — shop nguồn `local`: dải do website cấp (200 số / máy, 7 ngày) giữ trên máy kể cả khi không nối kế toán;
 * trình duyệt báo có mạng lại thì xin ngay (đóng góp)
 */
export function useCodePoolKeeper(branch: string | undefined, shiftOpen: boolean, online: boolean, businessDate: string, local = LOCAL_SOURCE) {
  const { load, refill } = useCodePool()
  const enabled = KETOAN_MODULE || local
  useEffect(() => {
    if (branch && enabled) void load(branch)
  }, [branch, load, enabled])
  useEffect(() => {
    if (!branch || !shiftOpen || !online || !enabled) return
    const run = () => void refill(branch, businessDate)
    run()
    const t = setInterval(run, 120_000)
    if (local) window.addEventListener('online', run)
    return () => {
      clearInterval(t)
      if (local) window.removeEventListener('online', run)
    }
  }, [branch, shiftOpen, online, businessDate, refill, enabled, local])
}
