// [2027-01-02 Võ Hoàng] G11 — in thử bill ESC/POS: sinh lệnh máy in nhiệt ra tệp (máy in giả), chưa nối USB / LAN (đóng góp)
/**
 * IN BILL ESC/POS (§4.5 "In: ESC/POS qua USB/LAN"). Bản thử chỉ SINH LỆNH: mỗi đơn một tệp .bin (đúng byte sẽ gửi máy in nhiệt 80 mm,
 * 48 cột) + một tệp .txt xem bằng mắt. Chữ tiếng Việt bỏ dấu (bảng mã máy in nhiệt phổ biến không có tiếng Việt; in ảnh / bảng mã riêng
 * là việc sau). Nối máy in thật: thay `FilePrinter` bằng lớp ghi ra cổng USB / TCP 9100.
 */
import { mkdirSync, writeFileSync } from 'node:fs'
import { join } from 'node:path'

const ESC = 0x1b
const GS = 0x1d
export const COLS = 48

export const CMD = {
  init: [ESC, 0x40],
  alignLeft: [ESC, 0x61, 0],
  alignCenter: [ESC, 0x61, 1],
  boldOn: [ESC, 0x45, 1],
  boldOff: [ESC, 0x45, 0],
  doubleOn: [GS, 0x21, 0x11],
  doubleOff: [GS, 0x21, 0x00],
  feed: (n: number) => [ESC, 0x64, n],
  cut: [GS, 0x56, 0x42, 0x00],
} as const

/** Bỏ dấu, chỉ giữ ASCII in được. */
export function ascii(s: string): string {
  return s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/g, 'd').replace(/Đ/g, 'D').replace(/[^\x20-\x7e]/g, '?')
}

const money = (n: number) => Math.round(n).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.')
const row = (left: string, right: string) => {
  const l = ascii(left)
  const r = ascii(right)
  const space = COLS - r.length
  return (l.length > space - 1 ? `${l.slice(0, space - 1)} ` : l.padEnd(space)) + r
}

type OrderLike = {
  code: string; createdAt: string; total: number; subtotal: number; taxTotal: number; cashier?: string
  branch?: { name?: string }; customer?: { name?: string; phone?: string }
  payment?: { mode?: string; cashGiven?: number; change?: number }
  lines: { name: string; unitName: string; unitQty: number; unitPrice: number; amount: number; taxAmount: number; isGift?: boolean; promoDiscount?: number }[]
}

/** Lệnh ESC/POS của một bill + bản chữ để xem. */
export function receiptBytes(o: OrderLike): { bytes: Buffer; text: string } {
  const parts: number[] = []
  const lines: string[] = []
  const put = (...cmd: (readonly number[])[]) => cmd.forEach((c) => parts.push(...c))
  const text = (s: string) => {
    const a = ascii(s)
    lines.push(a)
    parts.push(...Buffer.from(`${a}\n`, 'ascii'))
  }
  put(CMD.init, CMD.alignCenter, CMD.boldOn, CMD.doubleOn)
  text(o.branch?.name ?? 'Cua hang')
  put(CMD.doubleOff, CMD.boldOff)
  text(`HOA DON BAN HANG ${o.code}`)
  text(o.createdAt)
  put(CMD.alignLeft)
  if (o.customer?.phone) text(`Khach: ${o.customer.name ?? ''} ${o.customer.phone}`)
  if (o.cashier) text(`Thu ngan: ${o.cashier}`)
  text('-'.repeat(COLS))
  for (const l of o.lines) {
    text(l.isGift ? `${l.name} (qua tang)` : l.name)
    text(row(`  ${l.unitQty} ${l.unitName} x ${money(l.unitPrice)}`, money(l.amount + l.taxAmount)))
    if (l.promoDiscount) text(row('  Giam KM', `-${money(l.promoDiscount)}`))
  }
  text('-'.repeat(COLS))
  put(CMD.boldOn)
  text(row('TONG CONG', money(o.total)))
  put(CMD.boldOff)
  if (o.payment?.mode === 'cash') {
    text(row('Tien khach dua', money(o.payment.cashGiven ?? 0)))
    text(row('Tien thoi', money(o.payment.change ?? 0)))
  }
  put(CMD.alignCenter)
  text('Cam on quy khach!')
  put(CMD.feed(4), CMD.cut)
  return { bytes: Buffer.from(parts), text: lines.join('\n') }
}

export interface Printer {
  print(order: OrderLike): string
}

/** Máy in giả: ghi lệnh ra thư mục. Trả đường dẫn tệp .bin. */
export class FilePrinter implements Printer {
  constructor(readonly dir: string) {}
  print(order: OrderLike): string {
    mkdirSync(this.dir, { recursive: true })
    const { bytes, text } = receiptBytes(order)
    const safe = order.code.replace(/[^A-Za-z0-9._-]/g, '_')
    const file = join(this.dir, `${safe}.bin`)
    writeFileSync(file, bytes)
    writeFileSync(join(this.dir, `${safe}.txt`), `${text}\n`)
    return file
  }
}
