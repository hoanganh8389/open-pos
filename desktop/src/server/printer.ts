// [2027-01-02 Võ Hoàng] G11 — in thử bill ESC/POS: sinh lệnh máy in nhiệt ra tệp (máy in giả), chưa nối USB / LAN (đóng góp)
// [2027-01-02 Võ Hoàng] G11 bước 2 — chọn bảng mã in: ảnh raster (mặc định, chắc ra dấu) / CP1258 / TCVN3 / không dấu (Hoàng chốt 02/01/2027 ý 6) (đóng góp)
/**
 * IN BILL ESC/POS (§4.5 "In: ESC/POS qua USB/LAN"). Chỉ SINH LỆNH: mỗi đơn một tệp .bin (đúng byte sẽ gửi máy in nhiệt 80 mm, 48 cột /
 * 576 điểm) + một tệp .txt (UTF-8, có dấu) xem bằng mắt. Nối máy in thật: thay `FilePrinter` bằng lớp ghi ra cổng USB / TCP 9100.
 *
 * Cách in chữ Việt (`encoding`, máy in chưa biết dòng nên chọn được):
 *  - `raster` (MẶC ĐỊNH): vẽ cả bill thành ảnh 1 bit bằng bộ chữ điểm 12×24 có dấu (fontVi.ts) rồi gửi lệnh ảnh GS v 0 — máy ESC/POS nào
 *    in được ảnh là ra đủ dấu, không phụ thuộc bảng mã của máy. Tệp lớn hơn (~20–40 KB/bill).
 *  - `cp1258`: chữ theo Windows-1258 (dấu thanh là ký tự kết hợp), chọn bảng mã bằng ESC t n (`codePage`, mặc định 52 theo bảng Epson;
 *    máy khác số khác — xem tài liệu máy in).
 *  - `tcvn3`: chữ theo TCVN 5712 VN3 (ABC), ESC t n mặc định 30 (Epson "TCVN-3"). Chữ hoa có dấu thanh in thành chữ thường (VN3 một
 *    phông không có chữ hoa có dấu thanh).
 *  - `ascii`: bỏ dấu (cách của bản thử).
 * Chưa thử trên máy in thật nào (chưa biết dòng máy) — README "Máy in".
 */
import { mkdirSync, writeFileSync } from 'node:fs'
import { join } from 'node:path'
import { GLYPHS, GLYPH_H, GLYPH_W } from './fontVi'

const ESC = 0x1b
const GS = 0x1d
export const COLS = 48
/** Bề ngang vùng in của máy 80 mm (điểm). */
export const DOTS = COLS * GLYPH_W

export const CMD = {
  init: [ESC, 0x40],
  alignLeft: [ESC, 0x61, 0],
  alignCenter: [ESC, 0x61, 1],
  boldOn: [ESC, 0x45, 1],
  boldOff: [ESC, 0x45, 0],
  doubleOn: [GS, 0x21, 0x11],
  doubleOff: [GS, 0x21, 0x00],
  feed: (n: number) => [ESC, 0x64, n],
  codePage: (n: number) => [ESC, 0x74, n],
  cut: [GS, 0x56, 0x42, 0x00],
} as const

export type PrintEncoding = 'raster' | 'cp1258' | 'tcvn3' | 'ascii'
export const PRINT_ENCODINGS: readonly PrintEncoding[] = ['raster', 'cp1258', 'tcvn3', 'ascii']
export type PrintOptions = { encoding?: PrintEncoding; codePage?: number }
const DEFAULT_CODE_PAGE: Record<string, number> = { cp1258: 52, tcvn3: 30 }

/** Bỏ dấu, chỉ giữ ASCII in được. */
export function ascii(s: string): string {
  return s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/g, 'd').replace(/Đ/g, 'D').replace(/[^\x20-\x7e]/g, '?')
}

/* ------------------------------------------------------------------ bảng mã chữ */

const TONES: Record<string, number> = { '\u0300': 0, '\u0301': 1, '\u0309': 2, '\u0303': 3, '\u0323': 4 } // huyền sắc hỏi ngã nặng

/** Tách một chữ (NFC) thành chữ gốc (còn mũ / trăng / móc) + dấu thanh (0..4) hoặc -1. */
function splitTone(ch: string): [string, number] {
  let tone = -1
  let rest = ''
  for (const c of ch.normalize('NFD')) {
    if (c in TONES) tone = TONES[c]!
    else rest += c
  }
  return [rest.normalize('NFC'), tone]
}

/** Windows-1258: Latin-1 + Ă ă Đ đ Ơ ơ Ư ư; dấu thanh là byte kết hợp đi SAU chữ gốc. */
const CP1258_BASE: Record<string, number> = { 'Ă': 0xc3, 'ă': 0xe3, 'Đ': 0xd0, 'đ': 0xf0, 'Ơ': 0xd5, 'ơ': 0xf5, 'Ư': 0xdd, 'ư': 0xfd }
const CP1258_TONE = [0xcc, 0xec, 0xd2, 0xde, 0xf2]
/** Ô Latin-1 mà CP1258 dùng cho chữ / dấu Việt (không còn là chữ Latin-1 cũ). */
const CP1258_TAKEN = new Set([0xc3, 0xcc, 0xd0, 0xd2, 0xd5, 0xdd, 0xde, 0xe3, 0xec, 0xf0, 0xf2, 0xf5, 0xfd, 0xfe])

export function encodeCp1258(s: string): Buffer {
  const out: number[] = []
  for (const ch of s.normalize('NFC')) {
    const [base, tone] = splitTone(ch)
    let b = CP1258_BASE[base]
    if (b === undefined) {
      const cp = base.codePointAt(0) ?? 0x3f
      b = base.length === 1 && (cp < 0x80 || (cp >= 0xa0 && cp <= 0xff && !CP1258_TAKEN.has(cp))) ? cp : ascii(base).charCodeAt(0)
    }
    out.push(b)
    if (tone >= 0) out.push(CP1258_TONE[tone]!)
  }
  return Buffer.from(out)
}

/** TCVN 5712 VN3: mỗi chữ thường có dấu thanh một byte. Cột trong bảng: huyền, hỏi, ngã, sắc, nặng. */
const TCVN3_COL = [0, 3, 1, 2, 4] // dấu (huyền sắc hỏi ngã nặng) → cột
const TCVN3_ROWS: Record<string, number[]> = {
  a: [0xb5, 0xb6, 0xb7, 0xb8, 0xb9], 'ă': [0xbb, 0xbc, 0xbd, 0xbe, 0xc6], 'â': [0xc7, 0xc8, 0xc9, 0xca, 0xcb],
  e: [0xcc, 0xce, 0xcf, 0xd0, 0xd1], 'ê': [0xd2, 0xd3, 0xd4, 0xd5, 0xd6], i: [0xd7, 0xd8, 0xdc, 0xdd, 0xde],
  o: [0xdf, 0xe1, 0xe2, 0xe3, 0xe4], 'ô': [0xe5, 0xe6, 0xe7, 0xe8, 0xe9], 'ơ': [0xea, 0xeb, 0xec, 0xed, 0xee],
  u: [0xef, 0xf1, 0xf2, 0xf3, 0xf4], 'ư': [0xf5, 0xf6, 0xf7, 0xf8, 0xf9], y: [0xfa, 0xfb, 0xfc, 0xfd, 0xfe],
}
const TCVN3_PLAIN: Record<string, number> = {
  'ă': 0xa8, 'â': 0xa9, 'ê': 0xaa, 'ô': 0xab, 'ơ': 0xac, 'ư': 0xad, 'đ': 0xae,
  'Ă': 0xa1, 'Â': 0xa2, 'Ê': 0xa3, 'Ô': 0xa4, 'Ơ': 0xa5, 'Ư': 0xa6, 'Đ': 0xa7,
}

export function encodeTcvn3(s: string): Buffer {
  const out: number[] = []
  for (const ch of s.normalize('NFC')) {
    const [base, tone] = splitTone(ch)
    if (tone >= 0) {
      const r = TCVN3_ROWS[base.toLowerCase()]
      if (r) {
        out.push(r[TCVN3_COL[tone]!]!)
        continue
      }
    }
    const p = TCVN3_PLAIN[base]
    if (p !== undefined) out.push(p)
    else out.push(...Buffer.from(ascii(base), 'ascii'))
  }
  return Buffer.from(out)
}

/* ------------------------------------------------------------------ ảnh raster */

const GLYPH_MAP = new Map<number, Buffer>(GLYPHS.map(([cp, b64]) => [cp, Buffer.from(b64, 'base64')]))
const GLYPH_BPR = Math.ceil(GLYPH_W / 8)

function glyphOf(ch: string): Buffer {
  const g = GLYPH_MAP.get(ch.codePointAt(0) ?? 0x3f)
  if (g) return g
  return GLYPH_MAP.get(ascii(ch).charCodeAt(0)) ?? GLYPH_MAP.get(0x3f)!
}

export type Block = { text: string; align: 'left' | 'center'; bold?: boolean; double?: boolean }

/** Một dòng chữ → ảnh 1 bit DOTS × (24 | 48) điểm (mỗi hàng DOTS/8 byte, bit cao = điểm trái). */
export function rasterLine(b: Block): { rows: number; data: Buffer } {
  const scale = b.double ? 2 : 1
  const chars = [...b.text.normalize('NFC')].slice(0, Math.floor(COLS / scale))
  const rows = GLYPH_H * scale
  const bpr = DOTS / 8
  const data = Buffer.alloc(bpr * rows)
  const width = chars.length * GLYPH_W * scale
  const x0 = b.align === 'center' ? Math.max(0, Math.floor((DOTS - width) / 2)) : 0
  const set = (x: number, y: number) => {
    if (x >= 0 && x < DOTS) data[y * bpr + (x >> 3)]! |= 0x80 >> (x & 7)
  }
  chars.forEach((ch, i) => {
    const g = glyphOf(ch)
    for (let gy = 0; gy < GLYPH_H; gy++) {
      for (let gx = 0; gx < GLYPH_W; gx++) {
        if (!(g[gy * GLYPH_BPR + (gx >> 3)]! & (0x80 >> (gx & 7)))) continue
        for (let sy = 0; sy < scale; sy++) {
          for (let sx = 0; sx < scale; sx++) {
            const x = x0 + (i * GLYPH_W + gx) * scale + sx
            set(x, gy * scale + sy)
            if (b.bold) set(x + 1, gy * scale + sy)
          }
        }
      }
    }
  })
  return { rows, data }
}

/** GS v 0: in ảnh 1 bit (chế độ thường), mỗi lệnh tối đa 240 hàng (máy đời cũ giới hạn chiều cao mỗi lệnh). */
function rasterCommands(lines: { rows: number; data: Buffer }[]): number[] {
  const bpr = DOTS / 8
  const all = Buffer.concat(lines.map((l) => l.data))
  const total = all.length / bpr
  const out: number[] = []
  for (let y = 0; y < total; y += 240) {
    const h = Math.min(240, total - y)
    out.push(GS, 0x76, 0x30, 0, bpr & 0xff, bpr >> 8, h & 0xff, h >> 8, ...all.subarray(y * bpr, (y + h) * bpr))
  }
  return out
}

/* ------------------------------------------------------------------ bill */

const money = (n: number) => Math.round(n).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.')
/** Trái … phải trong 48 cột (đếm theo chữ đã dựng sẵn — mỗi chữ Việt một cột). */
const row = (left: string, right: string) => {
  const l = [...left.normalize('NFC')]
  const r = [...right.normalize('NFC')]
  const space = COLS - r.length
  return (l.length > space - 1 ? `${l.slice(0, space - 1).join('')} ` : l.join('') + ' '.repeat(space - l.length)) + r.join('')
}

type OrderLike = {
  code: string; createdAt: string; total: number; subtotal: number; taxTotal: number; cashier?: string
  branch?: { name?: string }; customer?: { name?: string; phone?: string }
  payment?: { mode?: string; cashGiven?: number; change?: number }
  lines: { name: string; unitName: string; unitQty: number; unitPrice: number; amount: number; taxAmount: number; isGift?: boolean; promoDiscount?: number }[]
}

/** Nội dung bill (chữ có dấu), chưa mã hoá. */
export function receiptBlocks(o: OrderLike): Block[] {
  const out: Block[] = []
  const L = (text: string, bold = false) => out.push({ text, align: 'left', bold })
  out.push({ text: o.branch?.name ?? 'Cửa hàng', align: 'center', bold: true, double: true })
  out.push({ text: `HOÁ ĐƠN BÁN HÀNG ${o.code}`, align: 'center' })
  out.push({ text: o.createdAt, align: 'center' })
  if (o.customer?.phone) L(`Khách: ${o.customer.name ?? ''} ${o.customer.phone}`)
  if (o.cashier) L(`Thu ngân: ${o.cashier}`)
  L('-'.repeat(COLS))
  for (const l of o.lines) {
    L(l.isGift ? `${l.name} (quà tặng)` : l.name)
    L(row(`  ${l.unitQty} ${l.unitName} x ${money(l.unitPrice)}`, money(l.amount + l.taxAmount)))
    if (l.promoDiscount) L(row('  Giảm KM', `-${money(l.promoDiscount)}`))
  }
  L('-'.repeat(COLS))
  L(row('TỔNG CỘNG', money(o.total)), true)
  if (o.payment?.mode === 'cash') {
    L(row('Tiền khách đưa', money(o.payment.cashGiven ?? 0)))
    L(row('Tiền thối', money(o.payment.change ?? 0)))
  }
  out.push({ text: 'Cảm ơn quý khách!', align: 'center' })
  return out
}

/** Lệnh ESC/POS của một bill theo bảng mã đã chọn + bản chữ để xem (UTF-8 có dấu; chế độ ascii thì bỏ dấu). */
export function receiptBytes(o: OrderLike, opts: PrintOptions = {}): { bytes: Buffer; text: string; encoding: PrintEncoding } {
  const encoding = opts.encoding ?? 'raster'
  const blocks = receiptBlocks(o)
  const parts: number[] = []
  const put = (...cmd: (readonly number[])[]) => cmd.forEach((c) => parts.push(...c))
  put(CMD.init)
  if (encoding === 'raster') {
    parts.push(...rasterCommands(blocks.map((b) => rasterLine(b))))
  } else {
    if (encoding !== 'ascii') put(CMD.codePage(opts.codePage ?? DEFAULT_CODE_PAGE[encoding]!))
    const enc = (s: string) => (encoding === 'cp1258' ? encodeCp1258(s) : encoding === 'tcvn3' ? encodeTcvn3(s) : Buffer.from(ascii(s), 'ascii'))
    for (const b of blocks) {
      put(b.align === 'center' ? CMD.alignCenter : CMD.alignLeft)
      if (b.bold) put(CMD.boldOn)
      if (b.double) put(CMD.doubleOn)
      parts.push(...enc(b.text), 0x0a)
      if (b.double) put(CMD.doubleOff)
      if (b.bold) put(CMD.boldOff)
    }
  }
  put(CMD.feed(4), CMD.cut)
  const text = blocks.map((b) => (encoding === 'ascii' ? ascii(b.text) : b.text.normalize('NFC'))).join('\n')
  return { bytes: Buffer.from(parts), text, encoding }
}

export interface Printer {
  print(order: OrderLike): string
}

/** Máy in giả: ghi lệnh ra thư mục. Trả đường dẫn tệp .bin. `options()` đọc cấu hình in mỗi lần in (đổi được lúc chạy). */
export class FilePrinter implements Printer {
  constructor(readonly dir: string, readonly options: () => PrintOptions = () => ({})) {}
  print(order: OrderLike): string {
    mkdirSync(this.dir, { recursive: true })
    const { bytes, text } = receiptBytes(order, this.options())
    const safe = order.code.replace(/[^A-Za-z0-9._-]/g, '_')
    const file = join(this.dir, `${safe}.bin`)
    writeFileSync(file, bytes)
    writeFileSync(join(this.dir, `${safe}.txt`), `${text}\n`)
    return file
  }
}

/** Ảnh raster của bill → PBM (P4) để xem bằng mắt. */
export function receiptPbm(o: OrderLike): Buffer {
  const data = Buffer.concat(receiptBlocks(o).map((b) => rasterLine(b).data))
  return Buffer.concat([Buffer.from(`P4\n${DOTS} ${data.length / (DOTS / 8)}\n`, 'ascii'), data])
}
