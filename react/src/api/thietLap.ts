// [2026-11-25 Võ Hoàng] API WP của 3 màn Thiết lập: đăng ký max hàng có sẵn, đăng ký max hàng mới, sắp xếp kệ kiểm kho (đóng góp)
import type { components } from './schema'
import { wpRest } from './wpRest'

// REST tgs_pos (namespace tgs-pos/v1, TGS_POS_Thiet_Lap_Rest), kiểu sinh từ openapi/pos.yaml (`npm run gen:api`). Mọi đường (trừ
// /stock-max/context) chạy đúng handler AJAX cũ (tgs_pos_smr_* / tgs_pos_shelf_layout_*) qua cầu AJAX — dữ liệu, câu lỗi y trang cũ.
// Không có chứng từ kế toán: phiếu max ở bảng wp_global_stock_max_*, áp dụng ghi wp_global_sku_stock_config; kệ là option của shop.

type S = components['schemas']
export type SmrContext = S['SmrContext']
export type ExRow = S['SmrExRow']
export type ExList = S['SmrExList']
export type ExProduct = S['SmrExProduct']
export type ExProducts = S['SmrExProducts']
export type SellSpeed = S['SmrSellSpeed']
export type SellSpeedItem = S['SmrSellSpeedItem']
export type SellSpeedDetail = S['SmrSellSpeedDetail']
export type ExItem = S['SmrExItem']
export type SmrLog = S['SmrLog']
export type ExDetail = S['SmrExDetail']
export type ExDraft = S['SmrExDraft']
export type ExDraftItem = S['SmrExDraftItem']
export type ExReview = S['SmrExReview']
export type SmrCreated = S['SmrCreated']
export type SmrApplied = S['SmrApplied']
export type NwRow = S['SmrNwRow']
export type NwList = S['SmrNwList']
export type SmrShop = S['SmrShop']
export type SmrShops = S['SmrShops']
export type GlobalProduct = S['SmrGlobalProduct']
export type GlobalProducts = S['SmrGlobalProducts']
export type NwItem = S['SmrNwItem']
export type NwShop = S['SmrNwShop']
export type NwValue = S['SmrNwValue']
export type NwDetail = S['SmrNwDetail']
export type NwDraft = S['SmrNwDraft']
export type NwProduct = S['SmrNwProduct']
export type NwCell = S['SmrNwCell']
export type NwItemSku = S['SmrNwItemSku']
export type NwItemName = S['SmrNwItemName']
export type Shelf = S['Shelf']
export type ShelfLayout = S['ShelfLayout']
export type ShelfSources = S['ShelfSources']
export type ShelfSource = S['ShelfSource']

export type ListQuery = { status: string; search: string }
export type SmrStatus = 'approved' | 'cancelled'

export const thietLap = {
  context: (signal?: AbortSignal) => wpRest.get<SmrContext>('/stock-max/context', undefined, signal),

  exList: (q: ListQuery, signal?: AbortSignal) => wpRest.get<ExList>('/stock-max/existing', q, signal),
  exProducts: (q: { search: string; all: boolean }, signal?: AbortSignal) =>
    wpRest.get<ExProducts>('/stock-max/existing/products', { search: q.search, all: q.all ? 1 : 0 }, signal),
  sellSpeed: (skus: string[]) => wpRest.post<SellSpeed>('/stock-max/sell-speed', { skus }),
  sellSpeedDetail: (sku: string, signal?: AbortSignal) => wpRest.get<SellSpeedDetail>('/stock-max/sell-speed/detail', { sku }, signal),
  exCreate: (d: ExDraft) => wpRest.post<SmrCreated>('/stock-max/existing', d),
  exGet: (id: number, signal?: AbortSignal) => wpRest.get<ExDetail>(`/stock-max/existing/${id}`, undefined, signal),
  exSave: (id: number, d: ExDraft) => wpRest.post<{ saved?: boolean }>(`/stock-max/existing/${id}/save`, d),
  exReview: (id: number, d: ExReview) => wpRest.post<{ saved?: boolean }>(`/stock-max/existing/${id}/review`, d),
  exStatus: (id: number, status: SmrStatus) => wpRest.post<{ saved?: boolean }>(`/stock-max/existing/${id}/status`, { status }),
  exApply: (id: number) => wpRest.post<SmrApplied>(`/stock-max/existing/${id}/apply`, {}),

  nwList: (q: ListQuery, signal?: AbortSignal) => wpRest.get<NwList>('/stock-max/new', q, signal),
  nwShops: (signal?: AbortSignal) => wpRest.get<SmrShops>('/stock-max/new/shops', undefined, signal),
  nwGlobalProducts: (keyword: string, signal?: AbortSignal) => wpRest.get<GlobalProducts>('/stock-max/new/global-products', { keyword }, signal),
  nwCreate: (d: NwDraft) => wpRest.post<SmrCreated>('/stock-max/new', d),
  nwGet: (id: number, signal?: AbortSignal) => wpRest.get<NwDetail>(`/stock-max/new/${id}`, undefined, signal),
  nwCell: (id: number, c: NwCell) => wpRest.post<{ saved?: boolean }>(`/stock-max/new/${id}/cell`, c),
  nwItemSku: (id: number, request_item_id: number, product_sku: string) =>
    wpRest.post<NwItemSku>(`/stock-max/new/${id}/item-sku`, { request_item_id, product_sku }),
  nwItemName: (id: number, request_item_id: number, product_name: string) =>
    wpRest.post<NwItemName>(`/stock-max/new/${id}/item-name`, { request_item_id, product_name }),
  nwDeleteItem: (id: number, itemId: number) => wpRest<{ deleted?: boolean }>(`/stock-max/new/${id}/items/${itemId}`, { method: 'DELETE' }),
  nwStatus: (id: number, status: SmrStatus) => wpRest.post<{ status?: string }>(`/stock-max/new/${id}/status`, { status }),
  nwApply: (id: number) => wpRest.post<SmrApplied>(`/stock-max/new/${id}/apply`, {}),

  shelfGet: (signal?: AbortSignal) => wpRest.get<ShelfLayout>('/shelf-layout', undefined, signal),
  shelfSave: (shelves: Shelf[]) => wpRest.post<ShelfLayout>('/shelf-layout', { shelves }),
  shelfSources: (signal?: AbortSignal) => wpRest.get<ShelfSources>('/shelf-layout/sources', undefined, signal),
  shelfFrom: (blogId: number) => wpRest.get<ShelfLayout>(`/shelf-layout/from/${blogId}`),
}
