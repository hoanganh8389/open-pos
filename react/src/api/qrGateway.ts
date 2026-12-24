import { BOOT } from '@/app/boot'
import { ApiError } from './client'

// Cổng thanh toán QR ở WP (tgs_pos `TGS_POS_Qr_Gateway`, docs 10 Q2 = B): tạo VietQR theo tài khoản của shop
// (plugin thanh-toan-chuyen-khoan), kiểm tiền trên trang merchant VietinBank (mỗi shop tối đa một lần / 3 giây, dùng
// chung cho mọi máy), và chính WP báo module `pos` khi đã nhận tiền. Máy bán chỉ hỏi trạng thái, không tự báo đã trả.
// Gọi bằng cookie đăng nhập WP + nonce `wp_rest` (trang vỏ truyền qua __POS_BOOT__). Dev / test: fake trong src/mocks.

export type QrSession = {
  orderId: string
  paymentId: string
  /** waiting: chờ tiền; paid: đã nhận và module pos đã chốt đơn; amount_mismatch: có giao dịch đúng mã nhưng sai tiền. */
  status: 'waiting' | 'paid' | 'expired' | 'cancelled' | 'amount_mismatch'
  amount: number
  /** Nội dung chuyển khoản khách phải giữ nguyên: "TT QR <mã phiếu> TGS<SHOP>". */
  content: string
  imageUrl: string
  bankName: string
  accountNo: string
  accountName: string
  expiresAt: string
  /** Báo module pos: done; pending = lỗi mạng, WP tự báo lại; rejected = module pos từ chối (xem message). */
  notify?: 'done' | 'pending' | 'rejected' | 'relay'
  message?: string
}

export const WP_REST: string = BOOT?.wpRest ?? '/wp-json/'

export function qrGatewayUrl(path = ''): string {
  return new URL(`${WP_REST.replace(/\/?$/, '/')}tgs-pos/v1/qr${path}`, globalThis.location?.origin ?? 'http://localhost').href
}

async function call<T>(method: string, path: string, body?: unknown): Promise<T> {
  let res: Response
  try {
    res = await fetch(qrGatewayUrl(path), {
      method,
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', ...(BOOT?.wpNonce ? { 'X-WP-Nonce': BOOT.wpNonce } : {}) },
      ...(body === undefined ? {} : { body: JSON.stringify(body) }),
    })
  } catch {
    throw new ApiError(0, { code: 'NETWORK_ERROR', message: 'Không kết nối được cổng thanh toán' })
  }
  const json = (await res.json().catch(() => null)) as { code?: string; message?: string; data?: { status?: number; details?: unknown } } | T | null
  if (!res.ok) {
    const e = (json ?? {}) as { code?: string; message?: string; data?: { details?: unknown } }
    throw new ApiError(res.status, { code: e.code ?? 'GATEWAY_ERROR', message: e.message ?? 'Cổng thanh toán lỗi', details: e.data?.details })
  }
  return json as T
}

/** Cổng QR của shop có dùng được không (đã bật plugin, đã khai tài khoản nhận QR) — hỏi trước khi tạo đơn chờ chuyển khoản. */
export type QrReady = { ready: boolean; message?: string }

// [2026-12-24 04:40 PM Võ Hoàng] NGHIEM-THU — NT-BH-137: QR chuyển khoản in trên bill đơn ship ghi nợ — website dựng chuỗi VietQR (TTCK_Banks::vietqr_payload), máy vẽ bằng qrSvg (đóng góp)
/** QR in trên bill đơn ship ghi nợ: chuỗi VietQR (EMVCo) không hạn, số tiền = số còn nợ của đơn, nội dung "TT <mã đơn>". */
export type BillQr = { payload: string; content: string; amount: number; bankName: string; accountNo: string; accountName: string }

export const qrGateway = {
  ready: () => call<QrReady>('GET', '/ready'),
  /** Tạo (hoặc lấy lại) mã QR cho đơn chờ chuyển khoản; hạn theo hạn giữ tồn của module pos. */
  open: (o: { orderId: string; code: string; amount: number; expiresAt: string }) => call<QrSession>('POST', '', o),
  status: (orderId: string) => call<QrSession>('GET', `/${encodeURIComponent(orderId)}`),
  /** relayed: máy bán đã xác nhận với kế toán (POST /pos/orders/:id/qr/confirm) — website chỉ ghi đã trả ở cổng. */
  confirm: (orderId: string, note: string, relayed = false) =>
    call<QrSession>('POST', `/${encodeURIComponent(orderId)}/confirm`, relayed ? { note, relayed: true } : { note }),
  regenerate: (orderId: string, expiresAt: string) => call<QrSession>('POST', `/${encodeURIComponent(orderId)}/regenerate`, { expiresAt }),
  cancel: (orderId: string) => call<QrSession>('DELETE', `/${encodeURIComponent(orderId)}`),
  /** NT-BH-137: chỉ đọc, không tạo thanh toán ở cổng; shop chưa khai tài khoản QR → 409 no_account. */
  bill: (code: string, amount: number) => call<BillQr>('GET', `/bill?code=${encodeURIComponent(code)}&amount=${Math.round(amount)}`),
}
