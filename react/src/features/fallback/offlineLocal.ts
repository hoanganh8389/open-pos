// [2026-12-26 Võ Hoàng] G9a — mất mạng ở máy, shop nguồn `local` (kế hoạch KE-HOACH-DOC-LAP-KE-TOAN G9a / M3 / T3) (đóng góp)
import type { PaymentDraft } from '@/api/types'
import type { InvoiceTab } from '@/features/cart/cartLogic'

/**
 * Luật bán lúc máy mất mạng tới website (chỉ shop nguồn `local`; shop nguồn ketoan giữ chế độ dự phòng NT-BH-077 như cũ):
 * - Chỉ thu tiền mặt, khách trả đủ (QR / chuyển khoản / nhiều hình thức / ghi nợ / voucher / điểm cần website kiểm → chặn, báo rõ).
 * - Đổi / hoàn hàng: chặn (đơn gốc + phần còn trả được nằm ở website).
 * - Số bill: chỉ số thật của dải website đã cấp cho máy (`{shop}BT{5}`). Hết dải → KHÔNG bán, không in mã tạm DP… (đề xuất, chờ anh Hoàng
 *   xác nhận — kế hoạch §4.3 / T3.4 ghi DP; đổi lại thì bỏ chặn này).
 * Website kiểm lại tất cả khi nhận đơn gửi bù; bill đã in thì website nhận + đánh dấu chờ duyệt (không từ chối vì lệch giá / KM / tồn).
 */
export const LOCAL_OFFLINE_CASH_ONLY = 'Mất kết nối website: chỉ thu tiền mặt, khách trả đủ (QR / chuyển khoản / nhiều hình thức / ghi nợ chờ có mạng).'
export const LOCAL_OFFLINE_NO_VOUCHER = 'Mất kết nối website: không dùng voucher / điểm được — bỏ ra rồi thanh toán.'
export const LOCAL_OFFLINE_NO_EXCHANGE = 'Mất kết nối website: đổi / hoàn hàng chờ có mạng lại (đơn gốc nằm ở website).'
export const LOCAL_OFFLINE_NO_CODE = 'Mất kết nối website và máy đã hết số bill website cấp sẵn: không bán tiếp được (không in số giả). Nối mạng để máy xin thêm số rồi bán tiếp.'
export const LOCAL_OFFLINE_SHIP = 'Mất kết nối website: không thu tiền ship thu hộ — chọn "Shop trả ship" hoặc chờ có mạng.'

/** Lý do chặn thanh toán khi shop `local` đang bán mất mạng; null = bán được. */
export function localOfflinePayBlock(tab: Pick<InvoiceTab, 'exchange' | 'loyaltyRedeem' | 'promo'>, payment: PaymentDraft, vouchers: readonly string[], shipCollect: number): string | null {
  if (tab.exchange) return LOCAL_OFFLINE_NO_EXCHANGE
  if (vouchers.length || tab.loyaltyRedeem?.length || tab.promo?.vouchers?.some((v) => tab.promo?.coupons.includes(v.code))) return LOCAL_OFFLINE_NO_VOUCHER
  if (payment.mode !== 'cash' || (payment.debt ?? 0) > 0) return LOCAL_OFFLINE_CASH_ONLY
  if (shipCollect > 0) return LOCAL_OFFLINE_SHIP
  return null
}

/** Số bill dùng cho đơn bán mất mạng của shop `local`: chỉ số thật trong dải giữ trên máy; không có → null (chặn bán). */
export function localOfflineCode(poolPeek: string | undefined): string | null {
  return poolPeek && !poolPeek.startsWith('DP') ? poolPeek : null
}

/** Trình duyệt tự báo mất mạng (navigator.onLine = false). Không có navigator (test / SSR) → coi như có mạng. */
export function browserOffline(nav: { onLine?: boolean } | undefined = globalThis.navigator): boolean {
  return nav?.onLine === false
}

// [2026-12-26 Võ Hoàng] G9a — shop nguồn `local`: đơn mất mạng gửi bù về website (không phải kế toán); câu báo theo nguồn (đóng góp)
// [2026-12-31 Võ Hoàng] diễn tập kế toán thật: câu chốt đơn mất mạng ở shop local ghi "đã lưu ở WP" là sai (website không với tới được) —
// `done` = câu hộp "Đã chốt đơn" theo nguồn (đóng góp)
export function bannerTexts(local: boolean) {
  return local
    ? { on: 'Đang bán mất mạng', left: 'Còn đơn mất mạng chưa gửi', why: 'Mất kết nối website — đơn lưu trên máy, chỉ thu tiền mặt.', dest: 'website', sent: 'website', still: 'Website vẫn chưa phản hồi.',
        done: 'Bán mất mạng: đơn đã lưu trên máy (chưa lên website), sẽ tự gửi lên website khi có mạng lại.' }
    : { on: 'Đang bán chế độ dự phòng', left: 'Còn đơn dự phòng chưa gửi', why: 'API kế toán không phản hồi — đơn lưu trên máy và ở WP.', dest: 'kế toán', sent: 'kế toán', still: 'API kế toán vẫn chưa phản hồi.',
        done: 'Chế độ dự phòng: đơn đã lưu trên máy và ở WP, sẽ tự gửi lên kế toán khi kết nối lại.' }
}
