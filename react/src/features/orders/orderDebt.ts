// [2026-12-11 Võ Hoàng] NGHIEM-THU — NT-BH-119: số đơn còn nợ + mã khách để thu nợ từng đơn (đóng góp)
import type { Order } from '@/api/types'

/** Số đơn còn nợ (máy chủ tính; đơn cũ chưa có `remaining` thì lấy số ghi nợ). */
export function orderDebtRemaining(o: Pick<Order, 'debt'>): number {
  return o.debt && o.debt.amount > 0 ? (o.debt.remaining ?? o.debt.amount) : 0
}

/** Mã khách để thu nợ (sổ 131 theo mã khách; khách cũ không mã thì theo SĐT). */
export function debtCustomerId(o: Pick<Order, 'customer'>): string {
  return o.customer.id || o.customer.phone || ''
}
