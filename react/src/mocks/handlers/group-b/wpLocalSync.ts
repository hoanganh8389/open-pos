// [2026-12-31 Võ Hoàng] Giả REST WP của màn "Hộp thư và đối soát" (shop chế độ local) (đóng góp)
import { HttpResponse, http } from 'msw'
import type { OutboxItem, ReconcileReport, StockReview } from '@/api/localSync'
import { wpRestUrl } from '@/api/wpRest'

// 🧪 Máy thật: tgs_pos REST tgs-pos/v1 (TGS_POS_Local_Outbox, TGS_POS_Local_Reconcile) — khuôn { ok: true, data }; lỗi
// { code, message, data: { status } }. Dữ liệu mẫu theo buổi diễn tập 30/12: một dòng chờ kế toán, một dòng hỏng, một dòng đã gửi;
// đối soát có offline_flag_rejected + qr_waiting + bh10_oversold; phiếu BH10 bán 10 khi tồn 3.

const ok = <T>(data: T) => HttpResponse.json({ ok: true, data })
const fail = (status: number, code: string, message: string) =>
  HttpResponse.json({ code, message, data: { status }, ok: false, error: { code, message } }, { status })

const seedOutbox = (): OutboxItem[] => [
  { id: 3, topic: 'pos.order', refId: 'ord-3', refCode: 'CN01.BW00003', status: 'pending', attempts: 0, waits: 2, nextAt: '2026-12-30T03:10:00Z',
    lastError: 'UNREACHABLE: HTTP 503', createdAt: '2026-12-30T03:00:00Z', sentAt: null },
  { id: 2, topic: 'pos.order', refId: 'ord-2', refCode: 'CN01.BW00002', status: 'dead', attempts: 8, waits: 0, nextAt: '2026-12-30T02:40:00Z',
    lastError: 'VALIDATION: dòng 1 thiếu đơn vị tính', createdAt: '2026-12-30T02:00:00Z', sentAt: null },
  { id: 1, topic: 'pos.order', refId: 'ord-1', refCode: 'CN01.BW00001', status: 'sent', attempts: 1, waits: 0, nextAt: '2026-12-30T01:00:00Z',
    lastError: null, createdAt: '2026-12-30T01:00:00Z', sentAt: '2026-12-30T01:00:05Z' },
]

const seedReviews = (): StockReview[] => [
  { reviewId: 7, code: 'BH10.0001', ledgerId: 55, sku: '100021001', productName: 'Biomil Plus 1 400g', warehouse: 'sale', sold: 10, available: 3,
    stockAfter: -7, status: 'pending', detectedAt: '2026-12-30 09:15:00', seenAt: null, seenBy: 0 },
]

const report = (date: string): ReconcileReport => ({
  date,
  checkedAt: '2026-12-30T19:00:00Z',
  ok: false,
  counts: { offline_flag_rejected: 1, qr_waiting: 1, bh10_oversold: 1, outbox_dead: 1 },
  issues: {
    outbox_dead: [{ outboxId: 2, orderId: 'ord-2', code: 'CN01.BW00002', attempts: 8, error: 'VALIDATION: dòng 1 thiếu đơn vị tính' }],
    offline_flag_rejected: [{ orderId: 'ord-9', deviceId: 'may-1', offlineAt: '2026-12-30T04:00:00Z', reason: 'heartbeat', outcome: 'rejected' }],
    qr_waiting: [{ orderId: 'ord-5', code: 'CN01.BW00005', businessDate: date, total: 216000 }],
    bh10_oversold: [{ reviewId: 7, code: 'BH10.0001', sku: '100021001', warehouse: 'sale', sold: 10, available: 3 }],
  },
})

let outbox = seedOutbox()
let reviews = seedReviews()
let last: ReconcileReport | null = report('2026-12-30')

/** Test: dựng lại dữ liệu mẫu. */
export function resetLocalSyncMock() {
  outbox = seedOutbox()
  reviews = seedReviews()
  last = report('2026-12-30')
}

const stats = () => {
  const s = { pending: 0, sending: 0, sent: 0, dead: 0, oldestPending: null as string | null }
  for (const i of outbox) s[i.status]++
  s.oldestPending = outbox.filter((i) => i.status === 'pending').map((i) => i.createdAt).sort()[0] ?? null
  return s
}

export const wpLocalSyncHandlers = [
  http.get(wpRestUrl('/local-outbox'), ({ request }) => {
    const status = new URL(request.url).searchParams.get('status')
    return ok({ stats: stats(), transport: true, items: status ? outbox.filter((i) => i.status === status) : outbox })
  }),
  http.post(wpRestUrl('/local-outbox/run'), () => {
    const waiting = outbox.filter((i) => i.status === 'pending').length
    return ok({ sent: 0, retry: 0, dead: 0, waiting, released: 0 })
  }),
  http.post(wpRestUrl('/local-outbox/:id/replay'), ({ params }) => {
    const row = outbox.find((i) => i.id === Number(params.id) && (i.status === 'dead' || i.status === 'pending'))
    if (!row) return fail(404, 'POS_OUTBOX_NOT_FOUND', 'Không có dòng chờ / hỏng với mã này.')
    Object.assign(row, { status: 'pending', attempts: 0, waits: 0, lastError: null })
    return ok({ id: row.id, status: 'pending' })
  }),
  http.get(wpRestUrl('/local-reconcile'), () =>
    ok({ last, history: last ? [{ date: last.date, checkedAt: last.checkedAt, ok: last.ok }] : [] })),
  http.post(wpRestUrl('/local-reconcile/run'), async ({ request }) => {
    const body = (await request.json().catch(() => ({}))) as { date?: string }
    last = report(body.date || '2026-12-30')
    return ok(last)
  }),
  http.get(wpRestUrl('/local-reconcile/reviews'), ({ request }) => {
    const status = new URL(request.url).searchParams.get('status') ?? 'pending'
    return ok({ items: status === 'all' ? reviews : reviews.filter((r) => r.status === status), available: true })
  }),
  http.post(wpRestUrl('/local-reconcile/reviews/:id/seen'), ({ params }) => {
    const row = reviews.find((r) => r.reviewId === Number(params.id) && r.status === 'pending')
    if (!row) return fail(404, 'POS_REVIEW_NOT_FOUND', 'Không có dòng chờ xem với mã này (hoặc đã xem).')
    Object.assign(row, { status: 'seen', seenAt: '2026-12-30 10:00:00', seenBy: 1 })
    return ok({ id: row.reviewId, status: 'seen' })
  }),
]
