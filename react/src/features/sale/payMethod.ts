// [2026-12-11 Võ Hoàng] Ô "Hình thức TT" không còn mặc định Tiền mặt: mỗi hoá đơn mới bắt đầu trống, thu ngân phải chọn rồi mới
// thanh toán. Phím F9 / F7 / F8 là chọn thẳng Tiền mặt / Chuyển khoản / Đa hình thức (ô đổi theo) rồi thanh toán. (đóng góp)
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

/** Phím tắt: F9 Tiền mặt, F7 Chuyển khoản / QR, F8 Đa hình thức. Không có / bị khoá → undefined. */
export function payOptionForKey(options: readonly PayOption[], key: 'F9' | 'F8' | 'F7'): PayOption | undefined {
  const want = key === 'F9' ? 'cash' : key === 'F7' ? 'qr' : 'split'
  return options.find((o) => !o.off && payModeOf(o.kind) === want)
}
