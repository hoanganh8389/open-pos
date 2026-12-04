// [2026-11-25 Võ Hoàng] API phiếu đăng ký tồn max MH17 của kế toán cho 2 màn Đăng ký max trên POS React (đóng góp)
import { uuidv7 } from '@tgs/pos-core'
import { CORE_BASE, request } from './client'

// Shop chạy POS React gửi phiếu đăng ký max thẳng vào open-ketoan MH17 ("Phiếu đăng ký tồn max (shop)") — một nơi sự thật; kế toán /
// mua hàng duyệt ở MH17 (duyệt = ghi Tồn max MH16). Máy bán chỉ: lập, sửa nháp, gửi duyệt, huỷ nháp của mình, xem trạng thái.
// Đường Core (apps/api/src/phan-he/mua-hang/ton-max-routes.ts), khuôn { ok, data }; quyền mua-hang:dang-ky-max-{xem,lap,sua,huy} do vé
// đăng nhập POS mang (TGS_POS_React_Shell::default_perms). Không gửi `duyet` — máy bán không duyệt.

export type MaxRequestKind = 'existing' | 'new_item'
export type MaxRequestStatus = 'draft' | 'submitted' | 'approved' | 'cancelled'

export type MaxRequestItem = {
  key: string
  sku: string
  name: string
  unit?: string
  pack?: number
  nccSku?: string
  partnerCode?: string
  currentMax?: number
  suggestedMax?: number
  avgPerDay?: number
  windowDays?: number
  proposedMax?: number
  /** Phiếu hàng mới: max theo từng shop (mã chi nhánh → max). */
  maxByShop?: Record<string, number>
  // [2026-12-04 kiennt] NT-MH-049 — tồn min: kế toán ghi min hiện tại; min đề nghị trống = giữ min đang có (đóng góp)
  currentMin?: number
  proposedMin?: number
  /** Phiếu hàng mới: min theo từng shop. */
  minByShop?: Record<string, number>
  note?: string
  applied?: boolean
}

export type MaxRequest = {
  id: string
  code: string
  kind: MaxRequestKind
  branchCode: string
  branchName: string
  parentCode: string
  status: MaxRequestStatus
  title: string
  note: string
  source: string
  items: MaxRequestItem[]
  itemCount: number
  unlinked: number
  pendingApply: number
  createdBy: string
  approvedBy: string
  approvedAt: string | null
  createdAt: string
  updatedAt: string
}

/** Thân POST / PUT (maxRequestSchema của Core). */
export type MaxRequestInput = {
  kind: MaxRequestKind
  branchCode: string
  title: string
  note: string
  items: MaxRequestItem[]
  submit: boolean
  source: 'pos'
}

/** Dòng gợi ý của shop (GET /stock/max-requests/suggest): bán / ngày, max gợi ý, max hiện tại. */
export type MaxSuggestRow = {
  key: string
  sku: string
  name: string
  unit: string
  pack?: number
  currentMax: number
  /** Min đang có (kế toán NT-MH-049; bản cũ không trả). */
  currentMin?: number
  suggestedMax: number
  avgPerDay: number
  windowDays: number
  proposedMax: number
  ton?: number
  shopMaxSum?: number
}


export type MaxListQuery = { branchCode?: string; kind?: MaxRequestKind; status?: string }

const core = { base: CORE_BASE }

export const maxRequests = {
  list: async (q: MaxListQuery, signal?: AbortSignal) =>
    (await request<MaxRequest[]>('/stock/max-requests', { ...core, signal, query: { branchCode: q.branchCode || undefined, kind: q.kind, status: q.status || undefined } })).data,
  get: async (id: string, signal?: AbortSignal) => (await request<MaxRequest>(`/stock/max-requests/${encodeURIComponent(id)}`, { ...core, signal })).data,
  suggest: async (branchCode: string, signal?: AbortSignal) =>
    (await request<MaxSuggestRow[]>('/stock/max-requests/suggest', { ...core, signal, query: { branchCode } })).data,
  /** Phân cấp chi nhánh (MH15) — tìm chi nhánh cha của shop cho phiếu hàng mới. Core gác bằng documents:read: phiên thu ngân có thể bị 403. */
  /** Lập phiếu (Core đòi Idempotency-Key). */
  create: async (body: MaxRequestInput) =>
    (await request<MaxRequest>('/stock/max-requests', { ...core, method: 'POST', body, idempotencyKey: uuidv7() })).data,
  update: async (id: string, body: MaxRequestInput) =>
    (await request<MaxRequest>(`/stock/max-requests/${encodeURIComponent(id)}`, { ...core, method: 'PUT', body })).data,
  cancel: async (id: string) => (await request<MaxRequest>(`/stock/max-requests/${encodeURIComponent(id)}/cancel`, { ...core, method: 'POST', body: {} })).data,
}
