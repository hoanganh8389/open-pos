// [2026-12-26 Võ Hoàng] G9a — shop nguồn `local` mất mạng ở máy: khách quen tra được từ bản lưu máy (đóng góp)
import type { Customer } from '@/api/types'
import { posDb } from '@/infrastructure/posDb'

/**
 * Khách website trả về khi tra (có mạng) được nhớ trên máy theo cửa hàng, tối đa FREQUENT_KEEP người, người dùng gần nhất đứng đầu.
 * Mất mạng thì ô khách tìm trong danh sách này (SĐT / tên). Chỉ shop nguồn `local` dùng (useCustomerSearch). Website kiểm lại khách khi
 * nhận đơn gửi bù.
 */
export const FREQUENT_KEEP = 500

const key = (scope: string) => 'frequentCustomers:v1:' + scope

export function mergeFrequent(old: readonly Customer[], fresh: readonly Customer[], keep = FREQUENT_KEEP): Customer[] {
  const ids = new Set(fresh.map((c) => c.id))
  return [...fresh, ...old.filter((c) => !ids.has(c.id))].slice(0, keep)
}

/** Tìm như máy chủ: chuỗi số → SĐT chứa dãy số; chữ → tên chứa (không phân biệt hoa thường / dấu). */
export function searchFrequent(list: readonly Customer[], q: string, limit = 20): Customer[] {
  const term = q.trim()
  if (!term) return []
  const digits = term.replace(/\D/g, '')
  const plain = (s: string) => s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/gi, 'd').toLowerCase()
  const byPhone = /^[\d\s.+-]+$/.test(term)
  const needle = plain(term)
  return list.filter((c) => (byPhone ? (c.phone ?? '').replace(/\D/g, '').includes(digits) : plain(c.name ?? '').includes(needle))).slice(0, limit)
}

export async function rememberCustomers(scope: string | null, fresh: readonly Customer[]): Promise<void> {
  if (!scope || !fresh.length) return
  try {
    await posDb.transaction('rw', posDb.kv, async () => {
      const row = await posDb.kv.get(key(scope))
      const old = Array.isArray(row?.value) ? (row.value as Customer[]) : []
      await posDb.kv.put({ key: key(scope), value: mergeFrequent(old, fresh) })
    })
  } catch {
    /* nuot-loi: không có IndexedDB — không nhớ khách */
  }
}

export async function findFrequent(scope: string | null, q: string): Promise<Customer[]> {
  if (!scope) return []
  try {
    const row = await posDb.kv.get(key(scope))
    return searchFrequent(Array.isArray(row?.value) ? (row.value as Customer[]) : [], q)
  } catch {
    return [] // nuot-loi: không có IndexedDB
  }
}
