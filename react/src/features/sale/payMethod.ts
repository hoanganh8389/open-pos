// [2026-12-11 Võ Hoàng] Ô "Hình thức TT" không còn mặc định Tiền mặt: mỗi hoá đơn mới bắt đầu trống, thu ngân phải chọn rồi mới
// thanh toán. Phím F7 / F8 / F9 là chọn thẳng Tiền mặt / Chuyển khoản / Đa hình thức (ô đổi theo) rồi thanh toán. (đóng góp)
// [2026-12-11 Võ Hoàng] Đổi phím cho dễ nhớ: trái → phải theo thứ tự trong ô (trước là F9 / F7 / F8); ô ghi kèm phím. (đóng góp)
import type { PayOption } from './parts/SaleToolbar'

export type PayMode = 'cash' | 'split' | 'qr'

/** Lời nhắc khi bấm Thanh toán mà chưa chọn hình thức. */
export const PAY_METHOD_REQUIRED = 'Chọn hình thức thanh toán'

/** Hình thức đang chọn của hoá đơn — chỉ khi còn trong danh sách và không bị khoá; không thì coi như chưa chọn (không tự về Tiền mặt). */
export function chosenPayOption(options: readonly PayOption[], method: string | undefined): PayOption | undefined {
  return method ? options.find((o) => o.value === method && !o.off) : undefined
}

/** Hộp thanh toán mở theo loại hình thức: tiền mặt / QR - chuyển khoản / nhiều hình thức. */
export function payModeOf(kind: string): PayMode {
  return kind === 'cash' ? 'cash' : kind === 'qr' || kind === 'transfer' ? 'qr' : 'split'
}

/** Phím tắt theo thứ tự ô Hình thức TT, trái → phải: F7 Tiền mặt, F8 Chuyển khoản / QR, F9 Đa hình thức. */
export const PAY_KEYS = ['F7', 'F8', 'F9'] as const
export type PayKey = (typeof PAY_KEYS)[number]
// F9 chỉ là dòng "Đa hình thức" — thẻ, voucher cũng mở hộp chia tiền nhưng không phải dòng đó.
const KEY_MATCH: Record<PayKey, (o: PayOption) => boolean> = {
  F7: (o) => payModeOf(o.kind) === 'cash',
  F8: (o) => payModeOf(o.kind) === 'qr',
  F9: (o) => o.kind === 'split',
}

export function isPayKey(key: string): key is PayKey {
  return (PAY_KEYS as readonly string[]).includes(key)
}

/** Hình thức của phím (dòng đầu tiên trong ô cùng loại). Không có / bị khoá → undefined. */
export function payOptionForKey(options: readonly PayOption[], key: PayKey): PayOption | undefined {
  return options.find((o) => !o.off && KEY_MATCH[key](o))
}

/** Phím của một dòng trong ô (để ghi kèm "Tiền mặt (F7)"); dòng không có phím → undefined. */
export function payKeyOf(options: readonly PayOption[], option: PayOption): PayKey | undefined {
  return PAY_KEYS.find((k) => payOptionForKey(options, k) === option)
}

// [2026-12-17 Võ Hoàng] Màn bán: "Chuyển khoản" và "Quét mã QR" cùng mở một mã QR của cùng tài khoản nhận (cổng website) nhưng ghi
// hai tài khoản 112 khác nhau ở kế toán → chi nhánh có hình thức QR thì ẩn dòng Chuyển khoản, chỉ giữ một dòng. Không có QR thì giữ
// Chuyển khoản. Thu nợ / hoàn tiền không đổi (ở đó chuyển khoản là chuyển tay, không qua mã QR). (đóng góp)
export function salePayMethods<T extends { kind: string }>(methods: readonly T[]): T[] {
  const hasQr = methods.some((m) => m.kind === 'qr')
  return methods.filter((m) => !(hasQr && m.kind === 'transfer'))
}
