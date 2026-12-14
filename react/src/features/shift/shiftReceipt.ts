import { formatVnd } from '@tgs/pos-core'
import type { ShiftReport } from '@/api/types'
import type { ReceiptModel } from '@/core/receipt'

// Phiếu chốt ca khổ 80mm, dùng chung khuôn bill (core/receipt.ts) để in cùng một đường.

const time = (iso: string) => new Date(iso).toLocaleString('vi-VN')

export function buildShiftReceipt(r: ShiftReport, ctx: { store: { name: string }; test?: boolean }): ReceiptModel {
  return {
    store: { name: ctx.store.name, lines: [] },
    title: 'PHIẾU CHỐT CA',
    meta: [
      { label: 'Thu ngân', value: r.cashier },
      { label: 'Mở ca', value: time(r.openedAt) },
      { label: 'Chốt ca', value: time(r.closedAt) },
    ],
    items: [],
    summary: [
      { label: 'Số đơn', value: String(r.orderCount) },
      { label: 'Doanh thu', value: formatVnd(r.total), strong: true },
      ...r.byPayment.map((m) => ({ label: m.name, value: formatVnd(m.amount) })),
      { label: `Hoàn hàng (${r.returnCount} phiếu, tiền mặt)`, value: `-${formatVnd(r.cashRefunds)}` },
      // [2026-12-10 Võ Hoàng] NT-BH-108: ghi nợ / thu nợ trong ca
      ...((r.debtSales ?? 0) > 0 ? [{ label: `Ghi nợ (${r.debtOrderCount ?? 0} đơn)`, value: formatVnd(r.debtSales ?? 0) }] : []),
      ...(r.debtCollected ?? []).map((m) => ({ label: `Thu nợ · ${m.name}`, value: formatVnd(m.amount) })),
    ],
    payment: [
      { label: 'Tiền đầu ca', value: formatVnd(r.openingCash) },
      { label: 'Tiền mặt bán', value: formatVnd(r.cashSales) },
      ...((r.cashDebtCollected ?? 0) > 0 ? [{ label: 'Thu nợ tiền mặt', value: formatVnd(r.cashDebtCollected ?? 0) }] : []),
      { label: 'Két phải có', value: formatVnd(r.expectedCash), strong: true },
      { label: 'Đếm được', value: formatVnd(r.countedCash), strong: true },
      { label: 'Chênh lệch', value: formatVnd(r.difference) },
    ],
    loyalty: r.forced ? [{ label: 'Chốt khi còn việc dở', value: r.note ?? '' }] : [],
    footer: [['Thu ngân ký', ' ', ' ', 'Quản lý ký']],
    ...(ctx.test ? { testMark: 'BẢN THỬ — DỮ LIỆU GIẢ, KHÔNG CÓ GIÁ TRỊ' } : {}),
  }
}
