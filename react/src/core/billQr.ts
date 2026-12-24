import type { Order } from '@/api/types'

// [2026-12-24 04:40 PM Võ Hoàng] NGHIEM-THU — NT-BH-137: bill đơn ship ghi nợ in QR chuyển khoản không hạn (đóng góp)
// Chốt 23/12 (1b-A) + 24/12 (2a): có QR khi cả hai công tắc BH17 có sẵn đều bật ("Bán ghi nợ" + "Tiền ship thu hộ"), đơn có tiền ship
// thu hộ và còn nợ. Số tiền = số còn nợ của RIÊNG đơn này (hàng + ship − đã thu nợ vào đơn), không cộng nợ các đơn khác của khách.
// Tiền về thì thu ngân bấm Thu nợ (1c-A) — QR này không tạo thanh toán ở cổng, không kiểm sao kê. Bill thử (dữ liệu giả) không in.

type DebtOrder = Pick<Order, 'debt' | 'shipCollect'>

/** Số còn nợ của đơn (máy chủ trả `remaining` ở danh sách / chi tiết đơn; đơn vừa bán chưa có thì = số ghi nợ). */
export function billQrAmount(o: DebtOrder): number {
  const d = o.debt
  return d && d.amount > 0 ? Math.max(0, d.remaining ?? d.amount) : 0
}

/** Bill của đơn này có in QR chuyển khoản không. */
export function needsBillQr(o: DebtOrder, f: { sellOnCredit: boolean; shipCollect: boolean }, test = false): boolean {
  return !test && f.sellOnCredit && f.shipCollect && (o.shipCollect?.amount ?? 0) > 0 && billQrAmount(o) > 0
}

/** Câu báo nhẹ khi website không trả được QR (shop chưa khai tài khoản nhận QR, plugin tắt, mất mạng): bill in như cũ. */
export const BILL_QR_MISSING = 'Shop chưa khai tài khoản nhận QR — bill in không có mã chuyển khoản.'
