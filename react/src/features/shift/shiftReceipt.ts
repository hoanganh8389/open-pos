import { formatVnd } from '@tgs/pos-core'
import type { CashCountLine, ShiftReport, ShiftWarning } from '@/api/types'
import type { ReceiptModel } from '@/features/receipt/receipt'

// Phiếu chốt ca khổ 80mm, dùng chung khuôn bill (features/receipt/receipt.ts) để in cùng một đường.

const time = (iso: string) => new Date(iso).toLocaleString('vi-VN')

// [2026-12-23 10:58 PM Võ Hoàng] NGHIEM-THU — chốt 23/12 mục 6: phiếu in bảng đếm két theo mệnh giá (kế toán trả trong phiếu thì
// lấy bản đó, kế toán cũ không trả thì lấy số vừa nhập trên máy) + mục "Việc chuyển ca sau" (cảnh báo không chặn). (đóng góp)
/** Số máy bán vừa nhập lúc chốt (dự phòng khi kế toán không trả lại). */
export type ShiftCounted = { cashCount: CashCountLine[]; cashOther: number; warnings: ShiftWarning[] }

function cashCountRows(r: ShiftReport, counted: ShiftCounted | undefined) {
  const lines = r.cashCount ?? counted?.cashCount ?? []
  const other = r.cashOther ?? counted?.cashOther ?? 0
  if (!lines.length && !other) return []
  return [
    { label: 'Đếm két theo mệnh giá', value: '', strong: true },
    ...lines.map((l) => ({ label: `${l.denom.toLocaleString('vi-VN')} × ${l.qty}`, value: formatVnd(l.denom * l.qty) })),
    ...(other ? [{ label: 'Tiền lẻ khác', value: formatVnd(other) }] : []),
  ]
}

function warningRows(r: ShiftReport, counted: ShiftCounted | undefined) {
  const server = r.warnings ?? []
  const local = (counted?.warnings ?? []).filter((w) => !server.some((x) => x.kind === w.kind))
  const all = [...server, ...local]
  return all.length ? [{ label: 'Việc chuyển ca sau', value: '', strong: true }, ...all.map((w) => ({ label: `• ${w.message}`, value: '' }))] : []
}

export function buildShiftReceipt(r: ShiftReport, ctx: { store: { name: string }; test?: boolean; counted?: ShiftCounted }): ReceiptModel {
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
      // NT-BH-123: phiếu chuyển tiền trong ca (âm = tiền mặt đã mang đi nộp) — đã trừ ở Két phải có
      ...((r.cashTransferIn ?? 0) - (r.cashTransferOut ?? 0) !== 0
        ? [{ label: `Chuyển tiền (${r.cashTransfers?.length ?? 0} phiếu)`, value: formatVnd((r.cashTransferIn ?? 0) - (r.cashTransferOut ?? 0)) }]
        : []),
      { label: 'Két phải có', value: formatVnd(r.expectedCash), strong: true },
      { label: 'Đếm được', value: formatVnd(r.countedCash), strong: true },
      { label: 'Chênh lệch', value: formatVnd(r.difference) },
    ],
    loyalty: [
      ...(r.forced ? [{ label: 'Chốt khi còn việc dở', value: r.note ?? '' }] : []),
      ...cashCountRows(r, ctx.counted),
      ...warningRows(r, ctx.counted),
    ],
    footer: [['Thu ngân ký', ' ', ' ', 'Quản lý ký']],
    ...(ctx.test ? { testMark: 'BẢN THỬ — DỮ LIỆU GIẢ, KHÔNG CÓ GIÁ TRỊ' } : {}),
  }
}
