// [2027-01-02 Võ Hoàng] G11 — in thử ESC/POS: lệnh khởi tạo, căn, đậm, cắt giấy; chữ bỏ dấu; tệp ra đúng chỗ khi ghi đơn (đóng góp)
// [2027-01-02 Võ Hoàng] G11 bước 2 — bảng mã in chọn được: raster mặc định (ảnh có dấu), CP1258, TCVN3, không dấu; đổi cách in lúc chạy (đóng góp)
import { existsSync, mkdtempSync, readFileSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import { afterEach, describe, expect, it } from 'vitest'
import { printOptions } from '../src/server/app'
import type { Db } from '../src/server/db'
import { GLYPHS, GLYPH_H, GLYPH_W } from '../src/server/fontVi'
import { ascii, CMD, COLS, DOTS, encodeCp1258, encodeTcvn3, FilePrinter, rasterLine, receiptBytes } from '../src/server/printer'
import { cashDraft, harness, type Harness } from './helpers'

let h: Harness | null = null
afterEach(async () => {
  await h?.srv.close()
  h = null
})

const has = (buf: Buffer, seq: readonly number[]) => buf.indexOf(Buffer.from(seq)) >= 0
const ORDER = {
  code: 'CN01BT10001', createdAt: '2027-01-02T03:04:05Z', total: 238000, subtotal: 220000, taxTotal: 18000, cashier: 'Thu ngân Đào',
  branch: { name: 'Cửa hàng Sữa' }, payment: { mode: 'cash', cashGiven: 300000, change: 62000 },
  lines: [{ name: 'Sữa bột Việt Nam loại đặc biệt dành cho trẻ từ 1 đến 3 tuổi', unitName: 'Hộp', unitQty: 2, unitPrice: 108000, amount: 200000, taxAmount: 16000 }],
}
const RASTER = [0x1d, 0x76, 0x30, 0]

/** Đọc lại ảnh trong các lệnh GS v 0 của bill (mỗi hàng DOTS/8 byte). */
function rasterOf(bytes: Buffer): Buffer {
  const out: Buffer[] = []
  let i = bytes.indexOf(Buffer.from(RASTER))
  while (i >= 0) {
    const bpr = bytes[i + 4]! + bytes[i + 5]! * 256
    const rows = bytes[i + 6]! + bytes[i + 7]! * 256
    out.push(bytes.subarray(i + 8, i + 8 + bpr * rows))
    i = bytes.indexOf(Buffer.from(RASTER), i + 8 + bpr * rows)
  }
  return Buffer.concat(out)
}

describe('ESC/POS', () => {
  it('không dấu (ascii): ESC @ đầu, cắt giấy GS V cuối, dòng ≤ 48 cột, chữ bỏ dấu', () => {
    const { bytes, text } = receiptBytes(ORDER, { encoding: 'ascii' })
    expect([...bytes.subarray(0, 2)]).toEqual([...CMD.init])
    expect([...bytes.subarray(bytes.length - 4)]).toEqual([...CMD.cut])
    expect(has(bytes, CMD.boldOn)).toBe(true)
    expect(text).toContain('HOA DON BAN HANG CN01BT10001')
    expect(text).toContain('Thu ngan: Thu ngan Dao')
    expect(text).toMatch(/TONG CONG\s+238\.000$/m)
    expect(text).toMatch(/Tien thoi\s+62\.000$/m)
    for (const line of text.split('\n')) expect(line.length).toBeLessThanOrEqual(COLS + 20)
    expect(text.split('\n').filter((l) => /\d+\.\d{3}$/.test(l)).every((l) => l.length === COLS)).toBe(true)
    expect([...bytes].every((b) => b < 0x80)).toBe(true)
    expect(ascii('Đường Lê Lợi')).toBe('Duong Le Loi')
  })

  it('mặc định raster: chỉ lệnh ảnh GS v 0 rộng 576 điểm, không gửi chữ; ảnh có đúng nét dấu của chữ Việt', () => {
    const { bytes, text, encoding } = receiptBytes(ORDER)
    expect(encoding).toBe('raster')
    expect(DOTS).toBe(576)
    expect([...bytes.subarray(0, 2)]).toEqual([...CMD.init])
    expect([...bytes.subarray(bytes.length - 4)]).toEqual([...CMD.cut])
    expect(has(bytes, [...RASTER, 72, 0])).toBe(true)
    expect(bytes.indexOf(Buffer.from('CN01BT10001', 'ascii'))).toBe(-1)
    expect(text).toContain('HOÁ ĐƠN BÁN HÀNG CN01BT10001')
    expect(text).toMatch(/Tiền thối\s+62\.000$/m)
    expect(text.split('\n').filter((l) => /\d+\.\d{3}$/.test(l)).every((l) => [...l].length === COLS)).toBe(true)
    // 1 dòng cỡ đôi (48 hàng) + 11 dòng thường (24 hàng)
    const lines = text.split('\n').length
    expect(rasterOf(bytes).length).toBe((DOTS / 8) * (48 + (lines - 1) * 24))
    // Chữ "Ấ" đầu dòng: 24 hàng đầu của ảnh khớp đúng ảnh điểm của Ấ trong bộ chữ.
    const line = rasterLine({ text: 'Ấ', align: 'left' })
    const glyph = Buffer.from(GLYPHS.find(([cp]) => cp === 'Ấ'.codePointAt(0))![1], 'base64')
    for (let y = 0; y < GLYPH_H; y++) {
      const got = ((line.data[y * 72]! << 8) | line.data[y * 72 + 1]!) >> (16 - GLYPH_W)
      const want = ((glyph[y * 2]! << 8) | glyph[y * 2 + 1]!) >> (16 - GLYPH_W)
      expect(got).toBe(want)
    }
    expect(line.data.equals(rasterLine({ text: 'A', align: 'left' }).data)).toBe(false)
  })

  it('bộ chữ đủ 134 chữ Việt dựng sẵn + đ Đ + ASCII', () => {
    const have = new Set(GLYPHS.map(([cp]) => cp))
    const vi = 'àáảãạăằắẳẵặâầấẩẫậèéẻẽẹêềếểễệìíỉĩịòóỏõọôồốổỗộơờớởỡợùúủũụưừứửữựỳýỷỹỵđ'
    for (const ch of vi + vi.toUpperCase()) expect(have.has(ch.codePointAt(0)!)).toBe(true)
    for (let c = 0x20; c <= 0x7e; c++) expect(have.has(c)).toBe(true)
  })

  it('CP1258: chữ gốc + byte dấu thanh kết hợp; ESC t 52 mặc định, đổi được số bảng mã', () => {
    expect([...encodeCp1258('Việt')]).toEqual([0x56, 0x69, 0xea, 0xf2, 0x74])
    expect([...encodeCp1258('Đường')]).toEqual([0xd0, 0xfd, 0xf5, 0xcc, 0x6e, 0x67])
    expect([...encodeCp1258('Sữa')]).toEqual([0x53, 0xfd, 0xde, 0x61])
    expect([...encodeCp1258('Hỏi ngã')]).toEqual([0x48, 0x6f, 0xd2, 0x69, 0x20, 0x6e, 0x67, 0x61, 0xde])
    expect([...encodeCp1258('ă Ă ơ Ơ á')]).toEqual([0xe3, 0x20, 0xc3, 0x20, 0xf5, 0x20, 0xd5, 0x20, 0x61, 0xec])
    const { bytes } = receiptBytes(ORDER, { encoding: 'cp1258' })
    expect([...bytes.subarray(0, 5)]).toEqual([...CMD.init, ...CMD.codePage(52)])
    expect(bytes.indexOf(encodeCp1258('Tiền thối'))).toBeGreaterThan(0)
    expect([...receiptBytes(ORDER, { encoding: 'cp1258', codePage: 27 }).bytes.subarray(2, 5)]).toEqual([...CMD.codePage(27)])
  })

  it('TCVN3: mỗi chữ có dấu một byte (bảng VN3), chữ hoa có dấu thanh in thường; ESC t 30 mặc định', () => {
    expect([...encodeTcvn3('Việt')]).toEqual([0x56, 0x69, 0xd6, 0x74])
    expect([...encodeTcvn3('Đường')]).toEqual([0xa7, 0xad, 0xea, 0x6e, 0x67])
    expect([...encodeTcvn3('à ả ã á ạ')]).toEqual([0xb5, 0x20, 0xb6, 0x20, 0xb7, 0x20, 0xb8, 0x20, 0xb9])
    expect([...encodeTcvn3('ỵ ỹ ý')]).toEqual([0xfe, 0x20, 0xfc, 0x20, 0xfd])
    expect([...encodeTcvn3('ẤN')]).toEqual([0xca, 0x4e])
    const { bytes } = receiptBytes(ORDER, { encoding: 'tcvn3' })
    expect([...bytes.subarray(2, 5)]).toEqual([...CMD.codePage(30)])
  })

  it('ghi đơn ở máy → máy in giả ghi .bin (raster) + .txt có dấu theo số phiếu; đổi cách in ở cài đặt máy → lần in sau theo cách mới', async () => {
    const dir = mkdtempSync(join(tmpdir(), 'g11-in-'))
    let db: Db | null = null
    h = await harness({ shop: { requireOpenShift: false }, printer: new FilePrinter(dir, () => printOptions(db!)) })
    db = h.db
    const r = await h.call('POST', '/pos/orders', cashDraft([{ sku: 'SP2', unitName: 'Gói', unitQty: 3, clientUnitPrice: 22000 }], 100000))
    expect(r.status).toBe(201)
    const code = r.body.data.order.code as string
    const bin = join(dir, `${code}.bin`)
    expect(existsSync(bin)).toBe(true)
    expect(has(readFileSync(bin), RASTER)).toBe(true)
    expect(readFileSync(join(dir, `${code}.txt`), 'utf8')).toMatch(/Tiền thối\s+34\.000/)

    expect((await h.call('POST', '/desktop/printer', { encoding: 'khac' })).status).toBe(422)
    const set = await h.call('POST', '/desktop/printer', { encoding: 'cp1258', codePage: 27 })
    expect(set.body.data).toEqual({ encoding: 'cp1258', codePage: 27 })
    expect((await h.call('GET', '/desktop/status')).body.data.printer).toEqual({ encoding: 'cp1258', codePage: 27 })
    const again = await h.call('POST', `/desktop/print/${r.body.data.order.id}`, {})
    expect(again.body.data.file).toBe(bin)
    const b = readFileSync(bin)
    expect([...b.subarray(0, 5)]).toEqual([...CMD.init, ...CMD.codePage(27)])
    expect(b.indexOf(encodeCp1258('Tiền thối'))).toBeGreaterThan(0)
    const t = await h.call('POST', '/desktop/print-test', {})
    expect(t.body.data.file).toBe(join(dir, 'IN-THU.bin'))
  })
})
