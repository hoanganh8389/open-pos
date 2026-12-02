import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { request, type Query } from '../client'
import { dailyInRange, monthsOf } from '@/features/reports/salesFacts'
import type { CategorySalesRow, CollectionRow, DailySalesRow, ItemGroup, ReportMeta, SalesLineRow, SalesSummaryRow } from '../types'

// [2026-11-26 Võ Hoàng] NGHIEM-THU — NT-BH-043: 5 báo cáo bán hàng đọc số đã gom ở máy chủ (module pos của kế toán) (đóng góp)
// Nguồn số của Báo cáo bán hàng, Tổng hợp bán hàng, Thu tiền bán hàng, Theo danh mục, Doanh số theo ngày: action đọc của module `pos`
// (pos.report.sales-lines / sales-summary / collections / by-category / daily). Máy chủ gom, chia trang (500 dòng / trang) và tính
// tổng của CẢ khoảng lọc ở meta.sums — máy bán không tải hết đơn, không còn trần 5.000 đơn. Chi nhánh: client.ts gửi `branch` = chi
// nhánh đang mở; xem chi nhánh khác cần pos:report (máy chủ trả 403). Cột giá vốn chỉ có khi người xem có pos:report (meta.cost).

/** Số dòng mỗi trang (máy chủ nhận tối đa 500). */
export const REPORT_PAGE_SIZE = 500
/** Xuất Excel lấy theo lô tới 20.000 dòng (phiếu NT-BH-043 Q7); quá thì báo thu hẹp khoảng ngày. */
export const REPORT_EXPORT_MAX = 20_000

export type ReportKind = 'sale' | 'return' | 'all'
export type ReportPage<T> = { items: T[]; meta: ReportMeta }

const clean = (q: Query): Query => Object.fromEntries(Object.entries(q).filter(([, v]) => v !== undefined && v !== ''))

async function fetchPage<T>(path: string, q: Query, signal?: AbortSignal): Promise<ReportPage<T>> {
  const r = await request<T[]>(path, { query: q, signal })
  return { items: r.data, meta: (r.meta ?? {}) as ReportMeta }
}

function useReport<T>(path: string, query: Query, enabled: boolean, select?: (p: ReportPage<T>) => ReportPage<T>) {
  const q = clean(query)
  return useQuery({
    queryKey: ['reports', path, q],
    queryFn: async ({ signal }) => {
      const p = await fetchPage<T>(path, q, signal)
      return select ? select(p) : p
    },
    placeholderData: keepPreviousData,
    enabled,
  })
}

/**
 * Tải mọi trang của một báo cáo cho Xuất Excel (500 dòng / lần). Quá `max` dòng thì không tải, trả `tooMany` để màn báo thu hẹp
 * khoảng ngày (không xuất thiếu dòng).
 */
export async function fetchReportAll<T>(path: string, query: Query, max = REPORT_EXPORT_MAX): Promise<{ items: T[]; total: number; tooMany: boolean }> {
  const q = clean({ ...query, pageSize: REPORT_PAGE_SIZE })
  const first = await fetchPage<T>(path, { ...q, page: 1 })
  const total = first.meta.total ?? first.items.length
  if (total > max) return { items: [], total, tooMany: true }
  const items = [...first.items]
  for (let page = 2; items.length < total; page++) {
    const r = await fetchPage<T>(path, { ...q, page })
    if (!r.items.length) break
    items.push(...r.items)
  }
  return { items, total, tooMany: false }
}

export type LinesFilter = { from: string; to: string; kind: ReportKind; q?: string; groups?: string; page: number }
export type SummaryFilter = { from: string; to: string; kind: ReportKind; q?: string; page: number }
export type CollectionsFilter = { from: string; to: string; method?: string; page: number }
export type CategoryFilter = { from: string; to: string; groups?: string; view?: 'all' | 'qty' | 'revenue' }

export const REPORT_PATHS = {
  lines: '/pos/reports/sales-lines',
  summary: '/pos/reports/sales-summary',
  collections: '/pos/reports/collections',
  category: '/pos/reports/by-category',
  daily: '/pos/reports/daily',
} as const

/** Báo cáo bán hàng (dòng hàng) — `enabled = false` khi khoảng ngày sai (màn báo ở ô ngày, không gọi). */
export const useSalesLines = (f: LinesFilter, enabled = true) =>
  useReport<SalesLineRow>(REPORT_PATHS.lines, { ...f, pageSize: REPORT_PAGE_SIZE }, enabled)

export const useSalesSummary = (f: SummaryFilter, enabled = true) =>
  useReport<SalesSummaryRow>(REPORT_PATHS.summary, { ...f, pageSize: REPORT_PAGE_SIZE }, enabled)

export const useCollections = (f: CollectionsFilter, enabled = true) =>
  useReport<CollectionRow>(REPORT_PATHS.collections, { ...f, pageSize: REPORT_PAGE_SIZE }, enabled)

/** Theo danh mục: không chia trang (số dòng = số mã hàng); meta.groups = cây nhóm hàng cho bộ chọn. */
export const useCategorySales = (f: CategoryFilter, enabled = true) => useReport<CategorySalesRow>(REPORT_PATHS.category, f, enabled)

export type DailyRangeFilter = { from: string; to: string; groups?: string }

/**
 * Doanh số theo ngày của khoảng Từ – Đến: máy chủ (pos.report.daily) chỉ nhận year / month, nên gọi từng tháng mà khoảng đi qua
 * (≤ 4 tháng với trần 92 ngày) rồi ghép: giữ ngày trong khoảng, tỉ trọng tính lại trên cả khoảng, meta.sums = tổng cả khoảng.
 * Không đổi API máy chủ.
 */
export function useDailySalesRange(f: DailyRangeFilter, enabled = true) {
  const q = clean(f)
  return useQuery({
    queryKey: ['reports', REPORT_PATHS.daily, 'range', q],
    queryFn: async ({ signal }): Promise<ReportPage<DailySalesRow>> => {
      const pages = await Promise.all(monthsOf(f.from, f.to).map((m) => fetchPage<DailySalesRow>(REPORT_PATHS.daily, clean({ ...m, groups: f.groups }), signal)))
      const r = dailyInRange(pages.flatMap((p) => p.items), f.from, f.to)
      return { items: r.items, meta: { ...pages[0]?.meta, from: f.from, to: f.to, total: r.items.length, sums: r.sums } }
    },
    placeholderData: keepPreviousData,
    enabled,
  })
}

/**
 * Cây nhóm hàng cho bộ chọn danh mục. Module pos chưa có đường riêng cho nhóm hàng: đọc meta.groups của Theo danh mục một ngày
 * (`day`), giữ 10 phút.
 */
export function useItemGroups(day: string) {
  return useQuery({
    queryKey: ['reports', 'item-groups'],
    queryFn: async ({ signal }): Promise<ItemGroup[]> => (await fetchPage<CategorySalesRow>(REPORT_PATHS.category, { from: day, to: day }, signal)).meta.groups ?? [],
    staleTime: 10 * 60_000,
  })
}
