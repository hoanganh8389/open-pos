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

export type CodePool = { branch: string; codes: string[]; expiresAt: string | null }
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
  const old = p?.branch === branch ? p.codes : []
  const all = [...old, ...codes.filter((c) => !old.includes(c))]
  const exp = [p?.branch === branch ? p.expiresAt : null, expiresAt].filter((x): x is string => Boolean(x)).sort()[0] ?? null
  return { branch, codes: all, expiresAt: exp }
}

type PoolState = {
  pool: CodePool | null
  loading: boolean
  load: (branch: string) => Promise<void>
  /** Số đầu dải (không bỏ — bỏ khi đơn đã ghi: `consume`). */
  peek: () => string | undefined
  consume: (code: string) => Promise<void>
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
  consume: async (code) => {
    const p = get().pool
    if (!p || !p.codes.includes(code)) return
    const next = { ...p, codes: p.codes.filter((c) => c !== code) }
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

/** Giữ dải số: nạp dải đã lưu khi biết cửa hàng; có mạng + ca đang mở thì xin thêm khi thiếu (mỗi 2 phút kiểm lại). */
export function useCodePoolKeeper(branch: string | undefined, shiftOpen: boolean, online: boolean, businessDate: string) {
  const { load, refill } = useCodePool()
  useEffect(() => {
    if (branch && KETOAN_MODULE) void load(branch)
  }, [branch, load])
  useEffect(() => {
    if (!branch || !shiftOpen || !online || !KETOAN_MODULE) return
    void refill(branch, businessDate)
    const t = setInterval(() => void refill(branch, businessDate), 120_000)
    return () => clearInterval(t)
  }, [branch, shiftOpen, online, businessDate, refill])
}
