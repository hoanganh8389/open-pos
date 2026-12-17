// [2026-11-25 Võ Hoàng] API WP của 4 màn kho: báo cáo tồn kho, sổ kho theo mặt hàng, thẻ kho chi tiết, phiếu xuất điều chỉnh (đóng góp)
import type { components } from './schema'
import type { KhoTag, ShopWarehouse } from './khoTheoKho'
import { wpRest } from './wpRest'
import { ketoanLedger, ketoanLedgerReady } from './soKhoKetoan'
import { ketoanMovedSkus, ketoanSearchSku, ketoanStockCard, ketoanStockReport } from './khoKetoan'
import { xdcContext, xdcCreate, xdcDetail, xdcList, xdcProducts, xdcReady } from './xdcKetoan'

// REST tgs_pos (namespace tgs-pos/v1, TGS_POS_Kho_Ton_Xuat_Rest), kiểu sinh từ openapi/pos.yaml (`npm run gen:api`):
//   GET  /stock-report · /stock-report/moved · /stock-ledger · /stock-card · /stock-card/doc/{id} — gọi thẳng hàm dịch vụ mà AJAX cũ gọi
//   GET  /stock-card/search · /adjustment-export/{context,products,…} · POST /adjustment-export — chạy đúng handler AJAX cũ (cầu AJAX)
// Số liệu là sổ kho của website (local_ledger đã duyệt + chuyển kho global), cùng nguồn trang cũ. Khoá snake_case như AJAX cũ.

type S = components['schemas']
// [2026-12-17 Võ Hoàng] Dòng tồn / sổ kho có thể mang mã kho (tách theo kho); báo cáo mang danh sách kho của cửa hàng (đóng góp)
export type StockRow = S['KhoStockRow'] & KhoTag
export type StockReport = Omit<S['KhoStockReport'], 'rows'> & { rows: StockRow[]; khos?: ShopWarehouse[] }
export type MovedSkus = S['KhoMovedSkus']
export type MovedItem = S['KhoMovedItem']
export type LedgerRow = S['KhoLedgerRow'] & KhoTag
export type LedgerReport = Omit<S['KhoLedgerReport'], 'rows'> & { rows: LedgerRow[]; khos?: ShopWarehouse[] }
export type StockCard = S['KhoStockCard']
export type StockCardRow = S['KhoStockCardRow']
export type StockDoc = S['KhoStockDoc']
export type SkuSearch = S['KhoSkuSearch']
export type AdjContext = S['AdjExportContext']
export type AdjProduct = S['AdjExportProduct']
export type AdjUnit = S['AdjExportUnit']
export type AdjProducts = S['AdjExportProducts']
export type AdjRow = S['AdjExportRow']
export type AdjList = S['AdjExportList']
export type AdjDetail = S['AdjExportDetail']
export type AdjDraft = S['AdjExportDraft']
export type AdjDraftItem = S['AdjExportDraftItem']
export type AdjCreated = S['AdjExportCreated']

export type Range = { from: string; to: string }
/** Lọc cột danh sách phiếu xuất điều chỉnh — máy chủ lọc (như column_filters của trang cũ). */
export type AdjListQuery = { page: number; code?: string; reason?: string; status?: string; items?: string; quantity?: string; created?: string }

export const khoTonXuat = {
  // [2026-11-28 Võ Hoàng] NT-BH-053: nối kế toán thì Báo cáo tồn kho / Kiểm đặc biệt / Thẻ kho đọc sổ kho kế toán (MH24 + danh mục bán +
  // thẻ kho module pos) — chỉ số lượng và giá bán; máy chưa nối kế toán (API giả / POS cũ) vẫn đọc sổ website (đóng góp)
  stockReport: (signal?: AbortSignal) =>
    ketoanLedgerReady() ? ketoanStockReport(signal) : wpRest.get<StockReport>('/stock-report', undefined, signal),
  movedSkus: (r: Range, signal?: AbortSignal) =>
    ketoanLedgerReady() ? ketoanMovedSkus(r, signal) : wpRest.get<MovedSkus>('/stock-report/moved', r, signal),
  // [2026-11-28 Võ Hoàng] Sổ kho theo mặt hàng: nối kế toán thì đọc MH24 của kế toán (sổ kho website thiếu nghiệp vụ lập ở kế toán);
  // máy chưa nối kế toán (API giả / POS cũ) vẫn đọc sổ website như trước (đóng góp)
  ledger: (r: Range, signal?: AbortSignal) =>
    ketoanLedgerReady() ? ketoanLedger(r, signal) : wpRest.get<LedgerReport>('/stock-ledger', r, signal),
  stockCard: async (q: Range & { sku: string }, signal?: AbortSignal) =>
    (ketoanLedgerReady() ? await ketoanStockCard(q, signal) : null) ?? wpRest.get<StockCard>('/stock-card', q, signal),
  stockDoc: (ledgerId: number, signal?: AbortSignal) => wpRest.get<StockDoc>(`/stock-card/doc/${ledgerId}`, undefined, signal),
  searchSku: (query: string, signal?: AbortSignal) =>
    ketoanLedgerReady() ? ketoanSearchSku(query, signal) : wpRest.get<SkuSearch>('/stock-card/search', { query }, signal),

  // [2026-11-28 Võ Hoàng] NT-BH-054: nối kế toán thì phiếu xuất điều chỉnh là phiếu BH06 của kế toán (xdcKetoan); chưa nối vẫn gọi website (đóng góp)
  adjContext: (signal?: AbortSignal) =>
    xdcReady() ? xdcContext(signal) : wpRest.get<AdjContext>('/adjustment-export/context', undefined, signal),
  adjProducts: (query: string, signal?: AbortSignal) =>
    xdcReady() ? xdcProducts(query, signal) : wpRest.get<AdjProducts>('/adjustment-export/products', { query, limit: 20 }, signal),
  adjList: (q: AdjListQuery, signal?: AbortSignal) => (xdcReady() ? xdcList(q, signal) : wpRest.get<AdjList>('/adjustment-export', q, signal)),
  adjDetail: (poId: number | string, signal?: AbortSignal) =>
    xdcReady() ? xdcDetail(poId, signal) : wpRest.get<AdjDetail>(`/adjustment-export/${poId}`, undefined, signal),
  adjCreate: (draft: AdjDraft) => (xdcReady() ? xdcCreate(draft) : wpRest.post<AdjCreated>('/adjustment-export', draft)),
}
