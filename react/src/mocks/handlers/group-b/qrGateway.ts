import { HttpResponse, http } from 'msw'
import type { QrSession } from '@/api/qrGateway'
import { qrGatewayUrl } from '@/api/qrGateway'
import type { Order } from '@/api/types'
import { type FakeQrPayment, BRANCH, db } from '../../db'
import { settleQr } from '../../qr'

// 🧪 Cổng thanh toán QR của WP (tgs_pos `TGS_POS_Qr_Gateway`) làm giả, chạy cùng fake module pos.
// Bám đúng luật bản WP: nội dung "TT QR <mã phiếu> TGS<SHOP>"; khớp giao dịch khi mô tả có ĐÚNG mã phiếu (không dính
// chữ-số hai bên) + đúng số tiền; WP báo module pos TRƯỚC, module pos nhận rồi mới đánh dấu đã trả (bấm tay cũng vậy).
// Sao kê ngân hàng giả: POST .../qr/__bank { description, amount } (test / e2e mô phỏng khách chuyển khoản).

const BANK = { bankName: 'VietinBank', accountNo: '1080 0000 0001', accountName: 'CONG TY TNHH THE GIOI SUA (GIA)' }

function wpError(status: number, code: string, message: string, details?: unknown) {
  return HttpResponse.json({ code, message, data: { status, details } }, { status })
}

function contentFor(code: string): string {
  return `TT QR ${code.replace(/[^A-Za-z0-9]/g, '').toUpperCase()} TGS${BRANCH.code.toUpperCase()}`
}

function hasToken(description: string, token: string): boolean {
  const t = token.replace(/[^A-Za-z0-9]/g, '').toUpperCase()
  return t !== '' && new RegExp(`(?<![A-Z0-9])${t}(?![A-Z0-9])`).test(description.toUpperCase())
}

function sessionOf(p: FakeQrPayment, extra: Partial<QrSession> = {}): QrSession {
  const expired = p.status === 'pending' && Date.parse(p.expiresAt) <= Date.now()
  const status: QrSession['status'] = p.status === 'paid' ? 'paid' : p.status === 'cancelled' ? 'cancelled' : expired ? 'expired' : 'waiting'
  return {
    orderId: p.orderId,
    paymentId: p.id,
    status,
    amount: p.amount,
    content: p.content,
    imageUrl: `https://api.vietqr.io/970415/${BANK.accountNo.replace(/\s/g, '')}/${p.amount}/${encodeURIComponent(p.content)}/qr_only.jpg`,
    ...BANK,
    expiresAt: p.expiresAt,
    ...extra,
  }
}

function create(orderId: string, billCode: string, amount: number, expiresAt: string): FakeQrPayment {
  const p: FakeQrPayment = {
    id: String(db.nextQrPaymentId++),
    orderId,
    billCode,
    amount,
    content: contentFor(billCode),
    status: 'pending',
    expiresAt,
    createdAt: new Date().toISOString(),
    notified: false,
  }
  db.qrPayments.set(orderId, p)
  return p
}

/** Báo module pos; nhận thì đánh dấu đã trả. Bản WP gọi POST /pos/payments/qr/notify có ký HMAC. */
function notify(p: FakeQrPayment, manual?: { note: string; bankSaw: boolean; order: Order }): Partial<QrSession> {
  const paidAt = new Date().toISOString()
  const r = settleQr({
    orderId: p.orderId,
    paymentRef: p.id,
    amount: p.amount,
    paidAt,
    ...(manual
      ? {
          manual: {
            by: { id: db.session.user.id, name: db.session.user.name },
            at: paidAt,
            waitedSeconds: Math.round((Date.now() - Date.parse(manual.order.createdAt)) / 1000),
            bankSawPayment: manual.bankSaw,
            ...(manual.note ? { note: manual.note } : {}),
          },
        }
      : {}),
  })
  if ('error' in r) return { notify: 'rejected', message: r.message }
  p.status = 'paid'
  p.paidAt = paidAt
  p.notified = true
  return { notify: 'done' }
}

function bankMatch(p: FakeQrPayment): 'match' | 'mismatch' | null {
  const hits = db.bankTxns.filter((t) => hasToken(t.description, p.billCode))
  if (hits.some((t) => t.amount === p.amount)) return 'match'
  return hits.length ? 'mismatch' : null
}

export const qrGatewayHandlers = [
  // Cổng QR dùng được (đặt trước '/:orderId' để không bị nhận nhầm là mã đơn).
  http.get(qrGatewayUrl('/ready'), () => HttpResponse.json({ ready: true })),
  // [2026-12-24 04:40 PM Võ Hoàng] NGHIEM-THU — NT-BH-137: QR trên bill đơn ship ghi nợ (bản WP dựng bằng TTCK_Banks::vietqr_payload) (đóng góp)
  http.get(qrGatewayUrl('/bill'), ({ request }) => {
    const u = new URL(request.url)
    const code = (u.searchParams.get('code') ?? '').replace(/[^A-Za-z0-9-]/g, '').toUpperCase()
    const amount = Number(u.searchParams.get('amount') ?? 0)
    if (!code || !(amount > 0)) return wpError(422, 'invalid', 'Thiếu mã đơn hoặc số tiền.')
    const content = `TT ${code}`
    return HttpResponse.json({ payload: `000201010212FAKE${amount}${content.replace(/ /g, '')}6304ABCD`, content, amount, ...BANK })
  }),
  http.post(qrGatewayUrl('/__bank'), async ({ request }) => {
    const b = (await request.json()) as { description: string; amount: number }
    db.bankTxns.unshift({ id: `FT${Date.now()}`, description: b.description, amount: b.amount, time: new Date().toISOString() })
    return HttpResponse.json({ ok: true })
  }),

  http.post(qrGatewayUrl(), async ({ request }) => {
    const b = (await request.json()) as { orderId: string; code: string; amount: number; expiresAt: string }
    const order = db.orders.get(b.orderId)
    if (!order?.qr || order.status !== 'awaiting_payment') return wpError(409, 'not_waiting', 'Đơn không chờ chuyển khoản')
    if (b.amount !== order.qr.amount) return wpError(422, 'amount', 'Số tiền QR khác phần QR của đơn')
    const cur = db.qrPayments.get(b.orderId)
    // Mở lại hộp QR: còn mã cùng hạn thì dùng lại, không sinh mã mới.
    if (cur?.status === 'pending' && cur.expiresAt === b.expiresAt) return HttpResponse.json(sessionOf(cur))
    if (cur?.status === 'pending') cur.status = 'cancelled'
    return HttpResponse.json(sessionOf(create(b.orderId, b.code, b.amount, b.expiresAt)))
  }),

  http.get(qrGatewayUrl('/:orderId'), ({ params }) => {
    const p = db.qrPayments.get(String(params.orderId))
    if (!p) return wpError(404, 'not_found', 'Chưa có mã QR cho đơn này')
    if (p.status === 'paid' && !p.notified) return HttpResponse.json(sessionOf(p, notify(p)))
    if (p.status !== 'pending') return HttpResponse.json(sessionOf(p))
    // Ngân hàng báo có đúng mã + đúng tiền: luôn nhận, kể cả mã đã hết hạn (khách đã trả tiền).
    const m = bankMatch(p)
    if (m === 'match') return HttpResponse.json(sessionOf(p, notify(p)))
    return HttpResponse.json(sessionOf(p, m === 'mismatch' ? { status: 'amount_mismatch', message: 'Có giao dịch đúng mã phiếu nhưng sai số tiền' } : {}))
  }),

  http.post(qrGatewayUrl('/:orderId/confirm'), async ({ params, request }) => {
    const p = db.qrPayments.get(String(params.orderId))
    const order = db.orders.get(String(params.orderId))
    if (!p || !order) return wpError(404, 'not_found', 'Chưa có mã QR cho đơn này')
    if (p.status === 'paid') return HttpResponse.json(sessionOf(p))
    const { note } = (await request.json()) as { note?: string }
    const r = notify(p, { note: (note ?? '').trim(), bankSaw: bankMatch(p) === 'match', order })
    if (r.notify === 'rejected') return wpError(409, 'rejected', r.message ?? 'Module pos không nhận')
    return HttpResponse.json(sessionOf(p, r))
  }),

  http.post(qrGatewayUrl('/:orderId/regenerate'), async ({ params, request }) => {
    const p = db.qrPayments.get(String(params.orderId))
    if (!p) return wpError(404, 'not_found', 'Chưa có mã QR cho đơn này')
    if (p.status === 'paid') return wpError(409, 'already_paid', 'Đơn đã nhận tiền')
    const { expiresAt } = (await request.json()) as { expiresAt: string }
    p.status = 'cancelled'
    return HttpResponse.json(sessionOf(create(p.orderId, p.billCode, p.amount, expiresAt)))
  }),

  http.delete(qrGatewayUrl('/:orderId'), ({ params }) => {
    const p = db.qrPayments.get(String(params.orderId))
    if (!p) return wpError(404, 'not_found', 'Chưa có mã QR cho đơn này')
    if (p.status === 'pending') p.status = 'cancelled'
    return HttpResponse.json(sessionOf(p))
  }),
]
