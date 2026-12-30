// [2026-12-31 Võ Hoàng] API WP của màn "Hộp thư và đối soát" (shop chế độ local): hộp thư đi gửi kế toán, đối soát đêm, hàng chờ xem
// phiếu BH10 bán quá tồn (đóng góp)
import type { components } from './schema'
import { wpRest } from './wpRest'

// REST tgs_pos (TGS_POS_Local_Outbox / TGS_POS_Local_Reconcile) — quyền: quản trị shop (manage_options) hoặc quản trị mạng
// (TGS_POS_Local_Outbox::can_manage, máy chủ chặn 403). Khuôn của nhóm local: { ok: true, data }; lỗi { code, message, data: { status } }.

export type OutboxStatus = 'pending' | 'sending' | 'sent' | 'dead'

export type OutboxItem = {
  id: number
  topic: string
  refId: string
  refCode: string | null
  status: OutboxStatus
  attempts: number
  /** Số lần chờ kế toán (sập / khoá kỳ / quá giờ) — không tính lần thử. */
  waits?: number
  nextAt: string | null
  lastError: string | null
  createdAt: string | null
  sentAt: string | null
}

export type OutboxStats = Partial<Record<OutboxStatus, number>> & { oldestPending?: string | null }

export type OutboxPayload = { stats: OutboxStats; transport: boolean; items: OutboxItem[] }
export type OutboxRunResult = { sent: number; retry: number; dead: number; waiting: number; released: number }

export type ReconcileIssue = Record<string, unknown>
export type ReconcileReport = {
  date: string
  checkedAt: string
  ok: boolean
  counts: Record<string, unknown>
  issues: Record<string, ReconcileIssue[]>
  unusedCodes?: ReconcileIssue[]
  outbox?: OutboxStats | null
}
export type ReconcileLast = { last: ReconcileReport | null; history: { date: string; checkedAt: string; ok: boolean }[] }

/** Dòng chờ xem phiếu BH10 bán quá tồn — khuôn openapi WpStockReview (cầu nối ghi, tgs_pos đọc). */
export type StockReview = components['schemas']['WpStockReview']
export type StockReviewPayload = { items: StockReview[]; available: boolean }
export type ReviewStatusFilter = 'pending' | 'seen' | 'all'

type Envelope<T> = { ok: true; data: T }
const data = <T>(p: Promise<Envelope<T>>) => p.then((r) => r.data)

export const localSync = {
  outbox: (status: OutboxStatus | '', signal?: AbortSignal) =>
    data(wpRest.get<Envelope<OutboxPayload>>('/local-outbox', { status: status || undefined }, signal)),
  runOutbox: () => data(wpRest.post<Envelope<OutboxRunResult>>('/local-outbox/run', {})),
  replay: (id: number) => data(wpRest.post<Envelope<{ id: number; status: 'pending' }>>(`/local-outbox/${id}/replay`, {})),
  reconcile: (signal?: AbortSignal) => data(wpRest.get<Envelope<ReconcileLast>>('/local-reconcile', undefined, signal)),
  /** Đối soát một ngày bán (YYYY-MM-DD); trống = hôm nay theo giờ site. Cầu nối quét phiếu BH10 trước khi kiểm. */
  runReconcile: (date: string) => data(wpRest.post<Envelope<ReconcileReport>>('/local-reconcile/run', date ? { date } : {})),
  reviews: (status: ReviewStatusFilter, signal?: AbortSignal) =>
    data(wpRest.get<Envelope<StockReviewPayload>>('/local-reconcile/reviews', { status }, signal)),
  markSeen: (id: number) => data(wpRest.post<Envelope<{ id: number; status: 'seen' }>>(`/local-reconcile/reviews/${id}/seen`, {})),
}
