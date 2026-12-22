// [2026-11-25 Võ Hoàng] Hook của 4 màn kho: báo cáo tồn kho, sổ kho theo mặt hàng, thẻ kho chi tiết, phiếu xuất điều chỉnh (đóng góp)
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { khoTonXuat, type AdjDraft, type AdjListQuery, type Range } from '../khoTonXuat'
import { ketoanCardByWarehouse } from '../khoKetoan'
import { ketoanLedgerReady } from '../soKhoKetoan'
import { expiringProducts, type HsdFilter } from '../expiringProducts'

// Khoá truy vấn bắt đầu bằng 'kho' — mở lại tab thì PageTabHost làm mới (TAB_DATA), như màn cũ tải lại khi quay về tab.

/** Báo cáo tồn kho (mọi mã). Trang cũ luôn lấy số mới khi bấm Làm mới / Kiểm tổng — không giữ cache lâu. */
export function useStockReport() {
  return useQuery({ queryKey: ['kho', 'stock-report'], queryFn: ({ signal }) => khoTonXuat.stockReport(signal), staleTime: 0, retry: false })
}

export function useLedger(r: Range) {
  return useQuery({
    queryKey: ['kho', 'ledger', r],
    queryFn: ({ signal }) => khoTonXuat.ledger(r, signal),
    enabled: !!r.from && !!r.to,
    placeholderData: keepPreviousData,
    retry: false,
  })
}

export function useStockCard(q: Range & { sku: string }) {
  return useQuery({
    queryKey: ['kho', 'stock-card', q],
    queryFn: ({ signal }) => khoTonXuat.stockCard(q, signal),
    enabled: !!q.sku && !!q.from && !!q.to,
    placeholderData: keepPreviousData,
    retry: false,
  })
}

/** [2026-12-17 Võ Hoàng] Thẻ kho: tồn đầu / cuối kỳ của mã tách theo kho (chỉ khi nối kế toán; null = không tách được) (đóng góp) */
export function useCardByWarehouse(q: Range & { sku: string }) {
  return useQuery({
    queryKey: ['kho', 'stock-card-by-kho', q],
    queryFn: ({ signal }) => ketoanCardByWarehouse(q, signal),
    enabled: ketoanLedgerReady() && !!q.sku && !!q.from && !!q.to,
    placeholderData: keepPreviousData,
    retry: false,
  })
}

export function useStockDoc(ledgerId: number | null) {
  return useQuery({
    queryKey: ['kho', 'stock-doc', ledgerId],
    queryFn: ({ signal }) => khoTonXuat.stockDoc(ledgerId!, signal),
    enabled: !!ledgerId,
    retry: false,
  })
}

/** Ô tìm mã của thẻ kho (gõ ≥ 1 ký tự). */
export function useSkuSearch(query: string) {
  return useQuery({
    queryKey: ['kho', 'sku-search', query],
    queryFn: ({ signal }) => khoTonXuat.searchSku(query, signal),
    enabled: query.trim().length > 0,
    staleTime: 30_000,
    retry: false,
  })
}

export function useAdjContext() {
  return useQuery({ queryKey: ['kho', 'adj-context'], queryFn: ({ signal }) => khoTonXuat.adjContext(signal), retry: false })
}

export function useAdjProducts(query: string) {
  return useQuery({
    queryKey: ['kho', 'adj-products', query],
    queryFn: ({ signal }) => khoTonXuat.adjProducts(query, signal),
    enabled: query.trim().length > 0,
    staleTime: 15_000,
    retry: false,
  })
}

export function useAdjList(q: AdjListQuery) {
  return useQuery({
    queryKey: ['kho', 'adj-list', q],
    queryFn: ({ signal }) => khoTonXuat.adjList(q, signal),
    placeholderData: keepPreviousData,
    retry: false,
  })
}

export function useAdjDetail(poId: number | string | null) {
  return useQuery({
    queryKey: ['kho', 'adj-detail', poId],
    queryFn: ({ signal }) => khoTonXuat.adjDetail(poId!, signal),
    enabled: !!poId,
    retry: false,
  })
}

/** Tạo phiếu xuất điều chỉnh (ghi chứng từ, trừ tồn). Xong: tải lại danh sách + mã phiếu xem trước mới (như trang cũ). */
export function useAdjCreate() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: (draft: AdjDraft) => khoTonXuat.adjCreate(draft),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['kho'] }),
  })
}

/** [2026-12-22] Theo dõi sản phẩm theo hạn dùng. Như trang cũ: luôn lấy số mới khi mở / bấm Làm mới, không giữ cache. */
export function useExpiringProducts(hsdFilter: HsdFilter) {
  return useQuery({
    queryKey: ['kho', 'expiring-products', hsdFilter],
    queryFn: ({ signal }) => expiringProducts.list(hsdFilter, signal),
    staleTime: 0,
    retry: false,
  })
}
