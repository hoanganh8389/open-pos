// [2027-01-02 Võ Hoàng] G11 — in thử ESC/POS: lệnh khởi tạo, căn, đậm, cắt giấy; chữ bỏ dấu; tệp ra đúng chỗ khi ghi đơn (đóng góp)
import { existsSync, mkdtempSync, readFileSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import { afterEach, describe, expect, it } from 'vitest'
import { ascii, CMD, COLS, FilePrinter, receiptBytes } from '../src/server/printer'
import { cashDraft, harness, type Harness } from './helpers'

let h: Harness | null = null
afterEach(async () => {
  await h?.srv.close()
  h = null
})

const has = (buf: Buffer, seq: readonly number[]) => buf.indexOf(Buffer.from(seq)) >= 0

describe('ESC/POS', () => {
  it('bill có ESC @ đầu, cắt giấy GS V cuối, dòng ≤ 48 cột, chữ không dấu', () => {
    const { bytes, text } = receiptBytes({
      code: 'CN01BT10001', createdAt: '2027-01-02T03:04:05Z', total: 238000, subtotal: 220000, taxTotal: 18000, cashier: 'Thu ngân Đào',
      branch: { name: 'Cửa hàng Sữa' }, payment: { mode: 'cash', cashGiven: 300000, change: 62000 },
      lines: [{ name: 'Sữa bột Việt Nam loại đặc biệt dành cho trẻ từ 1 đến 3 tuổi', unitName: 'Hộp', unitQty: 2, unitPrice: 108000, amount: 200000, taxAmount: 16000 }],
    })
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

  it('ghi đơn ở máy → máy in giả ghi tệp .bin + .txt theo số phiếu', async () => {
    const dir = mkdtempSync(join(tmpdir(), 'g11-in-'))
    h = await harness({ shop: { requireOpenShift: false }, printer: new FilePrinter(dir) })
    const r = await h.call('POST', '/pos/orders', cashDraft([{ sku: 'SP2', unitName: 'Gói', unitQty: 3, clientUnitPrice: 22000 }], 100000))
    expect(r.status).toBe(201)
    const code = r.body.data.order.code as string
    expect(existsSync(join(dir, `${code}.bin`))).toBe(true)
    expect(readFileSync(join(dir, `${code}.txt`), 'utf8')).toMatch(/Tien thoi\s+34\.000/)
    const again = await h.call('POST', `/desktop/print/${r.body.data.order.id}`, {})
    expect(again.body.data.file).toBe(join(dir, `${code}.bin`))
  })
})
