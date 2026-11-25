// [2026-11-25 Võ Hoàng] Sổ chăm sóc khách hàng (thay pos-cskh-log.php): định dạng, lọc cột, Excel (đóng góp)
import type { CskhRow } from '@/api/types'
import type { FilterColumn } from '@/shared/table/columnFilter'
import { viDate } from './policyRows'

/** "2026-11-20 09:05:00" → "20/11/2026 09:05". */
export function viDateTime(s: string): string {
  const d = viDate(s)
  const t = /\d{2}:\d{2}/.exec(s.slice(10))?.[0]
  return d ? `${d}${t ? ` ${t}` : ''}` : s
}

/** Ngày sinh: ngày đầy đủ → dd/mm/yyyy, rỗng / 0000-00-00 → trống. */
export const birthday = (s: string) => (!s || s.startsWith('0000') ? '' : viDate(s) || s)

export const CSKH_FILTER_COLUMNS: FilterColumn<CskhRow>[] = [
  { key: 'pbh', value: (r) => r.pbh },
  { key: 'ngay', value: (r) => viDateTime(r.ngay) },
  { key: 'sku', value: (r) => r.sku },
  { key: 'ten', value: (r) => r.ten },
  { key: 'kh_ten', value: (r) => r.kh_ten },
  { key: 'kh_dt', value: (r) => r.kh_dt, kind: 'number' },
  { key: 'kh_dchi', value: (r) => r.kh_dchi },
  { key: 'ghi_chu', value: (r) => r.ghi_chu },
]

/** Số khách khác nhau (theo SĐT, không có thì theo tên) — trang cũ đếm "khách hàng". */
export function customerCount(rows: readonly CskhRow[]): number {
  return new Set(rows.map((r) => r.kh_dt || r.kh_ten).filter(Boolean)).size
}

export const totalQty = (rows: readonly CskhRow[]) => rows.reduce((s, r) => s + (Number(r.qty) || 0), 0)

export function cskhSheetRows(rows: readonly CskhRow[]): (string | number)[][] {
  return [
    ['STT', 'Phiếu bán hàng', 'Ngày', 'Mã hàng', 'Tên hàng', 'Số lượng', 'ĐVT CB', 'Tên khách hàng', 'Điện thoại', 'Địa chỉ', 'Ngày sinh', 'Ghi chú'],
    ...rows.map((r, i) => [i + 1, r.pbh, viDateTime(r.ngay), r.sku, r.ten, Number(r.qty) || 0, r.dvt, r.kh_ten, r.kh_dt, r.kh_dchi, birthday(r.kh_ns), r.ghi_chu]),
  ]
}
