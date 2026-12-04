import { readFileSync } from 'node:fs'
import { Ajv2020 } from 'ajv/dist/2020.js'
import addFormats from 'ajv-formats'
import { parse } from 'yaml'
import { afterAll, beforeAll, beforeEach, describe, expect, it } from 'vitest'
import { CORE_VERSION, cartTotals, uuidv7 } from '@tgs/pos-core'
import { localBusinessDate } from '@/features/checkout/checkout'
import { db, resetDb } from '@/mocks/db'
import { server } from '@/mocks/node'
import { setLatency, setScenarios } from '@/mocks/scenarios'
import { apiUrl } from './client'
import type { Bootstrap, OrderDraft } from './types'

// Contract test (docs 13 §5): mọi phản hồi của fake API phải khớp openapi/pos.yaml, kể cả phản hồi lỗi.
// Khi có API thật, chạy cùng bộ này với VITE_API_MODE=real để so hai bên.

type Doc = { paths: Record<string, Record<string, { responses: Record<string, { $ref?: string }> }>> }
const ROOT = 'https://tgs.local/pos.yaml'
const doc = parse(readFileSync('openapi/pos.yaml', 'utf8')) as Doc
const ajv = new Ajv2020({ strict: false, allErrors: true })
addFormats(ajv)
ajv.addSchema({ ...doc, $id: ROOT })

const escape = (s: string) => s.replace(/~/g, '~0').replace(/\//g, '~1')

/** Schema phản hồi theo (path, method, status) trong OpenAPI, đi theo $ref tới components/responses. */
function responseValidator(path: string, method: string, status: number) {
  const response = doc.paths[path]?.[method]?.responses[String(status)]
  if (!response) throw new Error(`OpenAPI không khai ${method.toUpperCase()} ${path} → ${status}`)
  const base = response.$ref ?? `#/paths/${escape(path)}/${method}/responses/${status}`
  return ajv.compile({ $ref: `${ROOT}${base}/content/application~1json/schema` })
}

function schemaValidator(name: string) {
  return ajv.compile({ $ref: `${ROOT}#/components/schemas/${name}` })
}

let token = ''
let boot: Bootstrap

async function call(method: string, specPath: string, url: string, body?: unknown, headers: Record<string, string> = {}) {
  const res = await fetch(apiUrl(url), {
    method,
    headers: { 'Content-Type': 'application/json', 'X-Device-Id': 'contract-test', Authorization: `Bearer ${token}`, ...headers },
    body: body === undefined ? undefined : JSON.stringify(body),
  })
  const json: unknown = await res.json()
  const validate = responseValidator(specPath, method.toLowerCase(), res.status)
  const valid = validate(json)
  return { status: res.status, json: json as { ok: boolean; data?: never; error?: { code: string } }, valid, errors: ajv.errorsText(validate.errors) }
}

function draft(over: Partial<OrderDraft> = {}): OrderDraft {
  const p = db.products.find((x) => x.sendTax && x.taxRate !== null && (db.stock.get(x.sku) ?? 0) >= 2)!
  const { total } = cartTotals([{ sku: p.sku, unitPrice: p.price, qty: 1, taxRate: p.taxRate }])
  return {
    id: uuidv7(),
    businessDate: localBusinessDate(),
    shiftId: boot.openShift!.id,
    exportReasonCode: 'XBA',
    customer: { retail: true },
    lines: [{ lineId: uuidv7(), productId: p.id, sku: p.sku, unitName: p.unitName, unitQty: 1, clientUnitPrice: p.price }],
    promotionSelections: [],
    payment: { mode: 'cash', cashGiven: total },
    clientTotal: total,
    coreVersion: CORE_VERSION,
    promotionsVersion: 'fake-0',
    ...over,
  }
}

beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
afterAll(() => server.close())
beforeEach(async () => {
  resetDb()
  setScenarios([])
  setLatency(0)
  const auth = await call('POST', '/pos/auth/exchange', '/pos/auth/exchange', { ticket: 't' })
  token = (auth.json as unknown as { data: { accessToken: string } }).data.accessToken
  boot = (await call('GET', '/pos/bootstrap', '/pos/bootstrap')).json.data as unknown as Bootstrap
})

describe('bộ kiểm hợp đồng', () => {
  it('bắt được dữ liệu sai (không phải cái gì cũng cho qua)', () => {
    const product = schemaValidator('Product')
    const ok = { id: '1', sku: 'A', name: 'x', unitName: 'Hộp', price: 1000, taxRate: 8, groupCode: '', barcode: 'A', variant: 'normal' as const, sendTax: true }
    expect(product(ok)).toBe(true)
    expect(product({ ...ok, price: '1000' })).toBe(false) // tiền phải là số
    expect(product({ ...ok, price: 1000.5 })).toBe(false) // tiền phải là số nguyên đồng
    expect(product({ ...ok, taxRate: undefined })).toBe(false) // thiếu trường bắt buộc
    const envelope = responseValidator('/pos/orders', 'post', 409)
    expect(envelope({ ok: false, error: { code: 'OUT_OF_STOCK' } })).toBe(false) // lỗi phải có message
  })
})

describe('hợp đồng phiên', () => {
  it('exchange / refresh / bootstrap / sequences', async () => {
    const results = [
      await call('POST', '/pos/auth/exchange', '/pos/auth/exchange', { ticket: 't' }),
      await call('POST', '/pos/auth/exchange', '/pos/auth/exchange', {}),
      await call('POST', '/pos/auth/refresh', '/pos/auth/refresh', { refreshToken: 'sai' }),
      await call('GET', '/pos/bootstrap', '/pos/bootstrap'),
      await call('POST', '/pos/sequences/reserve', '/pos/sequences/reserve', { kind: 'sale', count: 5 }, { 'Idempotency-Key': uuidv7() }),
      await call('POST', '/pos/sequences/reserve', '/pos/sequences/reserve', { kind: 'sale', count: 0 }, { 'Idempotency-Key': uuidv7() }),
    ]
    expect(results.map((r) => r.status)).toEqual([200, 422, 401, 200, 200, 422])
    for (const r of results) expect(r.errors).toBe('No errors')
  })
})

describe('hợp đồng danh mục Ⓐ', () => {
  it('snapshot: toàn bộ fixture thật khớp schema Product', async () => {
    const r = await call('GET', '/pos/catalog/snapshot', '/pos/catalog/snapshot')
    expect(r.errors).toBe('No errors')
    expect((r.json.data as unknown as { items: unknown[] }).items.length).toBeGreaterThan(7000)
  })

  it('chương trình điểm + điểm của khách khớp schema', async () => {
    const program = await call('GET', '/pos/loyalty/program', '/pos/loyalty/program')
    expect(program.errors).toBe('No errors')
    const gold = db.customers.find((c) => c.memberLevel === 'gold')!
    const mine = await call('GET', '/pos/customers/{id}/loyalty', `/pos/customers/${gold.id}/loyalty`)
    expect(mine.errors).toBe('No errors')
  })

  it('chương trình khuyến mãi khớp schema', async () => {
    const r = await call('GET', '/pos/promotions', '/pos/promotions')
    expect(r.errors).toBe('No errors')
    expect((r.json.data as unknown as { policies: unknown[] }).policies.length).toBeGreaterThan(5)
  })

  it('search / barcode / stock, cả khi không thấy và khi nguồn A lỗi', async () => {
    const sku = db.products[0]!.sku
    const results = [
      await call('GET', '/pos/catalog/search', '/pos/catalog/search?q=sua'),
      await call('GET', '/pos/catalog/barcode/{code}', `/pos/catalog/barcode/${sku}`),
      await call('GET', '/pos/catalog/barcode/{code}', '/pos/catalog/barcode/khong-co'),
      await call('GET', '/pos/stock', `/pos/stock?skus=${sku},khong-co`),
    ]
    setScenarios(['source_a_down'])
    results.push(await call('GET', '/pos/catalog/snapshot', '/pos/catalog/snapshot'))
    expect(results.map((r) => r.status)).toEqual([200, 200, 404, 200, 503])
    for (const r of results) expect(r.errors).toBe('No errors')
  })
})

describe('hợp đồng khách hàng', () => {
  it('tìm theo SĐT / tên, tra đúng SĐT, tạo mới, trùng SĐT', async () => {
    const known = db.customers[0]!
    const h = { 'Idempotency-Key': uuidv7() }
    const results = [
      await call('GET', '/pos/customers', '/pos/customers'),
      await call('GET', '/pos/customers', `/pos/customers?q=${known.phone.slice(0, 6)}`),
      await call('GET', '/pos/customers', '/pos/customers?q=nguyen'),
      await call('GET', '/pos/customers/lookup', `/pos/customers/lookup?phone=${known.phone}`),
      await call('GET', '/pos/customers/lookup', '/pos/customers/lookup?phone=0000000000'),
      await call('POST', '/pos/customers', '/pos/customers', { name: 'Khách test', phone: '0901 234 567' }, h),
      await call('POST', '/pos/customers', '/pos/customers', { name: 'Trùng', phone: known.phone }, { 'Idempotency-Key': uuidv7() }),
      await call('POST', '/pos/customers', '/pos/customers', { name: 'Sai số', phone: '123' }, { 'Idempotency-Key': uuidv7() }),
    ]
    // q trống = khách mua gần đây (màn Khách hàng)
    expect(results.map((r) => r.status)).toEqual([200, 200, 200, 200, 404, 201, 409, 422])
    for (const r of results) expect(r.errors).toBe('No errors')
  })
})

describe('hợp đồng đơn bán', () => {
  it('OrderDraft client gửi đi khớp schema', () => {
    const validate = schemaValidator('OrderDraft')
    expect(validate(draft()), ajv.errorsText(validate.errors)).toBe(true)
    expect(validate(draft({ payment: { mode: 'qr' }, offlineCreatedAt: new Date().toISOString() }))).toBe(true)
  })

  it('tạo, replay, trùng id, xem, huỷ và các lỗi nghiệp vụ', async () => {
    const d = draft()
    const key = uuidv7()
    const h = { 'Idempotency-Key': key }
    const qr = draft({ payment: { mode: 'qr' } })
    const results = [
      await call('POST', '/pos/orders', '/pos/orders', d, h),
      await call('POST', '/pos/orders', '/pos/orders', d, h), // replay
      await call('POST', '/pos/orders', '/pos/orders', d, { 'Idempotency-Key': uuidv7() }), // trùng id
      await call('POST', '/pos/orders', '/pos/orders', { ...d, note: 'khác' }, h), // IDEMPOTENCY_MISMATCH
      await call('POST', '/pos/orders', '/pos/orders', draft({ clientTotal: 1 }), { 'Idempotency-Key': uuidv7() }), // PRICE_CHANGED
      await call('GET', '/pos/orders/{id}', `/pos/orders/${d.id}`),
      await call('GET', '/pos/orders/{id}', '/pos/orders/khong-co'),
      await call('POST', '/pos/orders', '/pos/orders', qr, { 'Idempotency-Key': uuidv7() }),
      await call('POST', '/pos/orders/{id}/cancel', `/pos/orders/${qr.id}/cancel`, undefined, { 'Idempotency-Key': uuidv7() }),
      await call('POST', '/pos/orders/{id}/cancel', `/pos/orders/${d.id}/cancel`, undefined, { 'Idempotency-Key': uuidv7() }), // đơn đã xong
    ]
    expect(results.map((r) => r.status)).toEqual([201, 201, 200, 422, 409, 200, 404, 201, 200, 409])
    expect(results.map((r) => r.json.error?.code ?? 'ok')).toEqual([
      'ok', 'ok', 'ok', 'IDEMPOTENCY_MISMATCH', 'PRICE_CHANGED', 'ok', 'NOT_FOUND', 'ok', 'ok', 'CONFLICT',
    ])
    for (const r of results) expect(r.errors).toBe('No errors')
  })
})

// [2026-12-04 02:51 PM Võ Hoàng] NT-BH-088 (đóng góp): hạn mức số lượng quà / hàng được giảm — phản hồi khớp schema; đơn online vượt mức bị chặn
// POS_PROMO_QUOTA { policyKey, kind, remaining }; đơn mất mạng gửi bù vẫn nhận.
describe('hợp đồng hạn mức số lượng (NT-BH-088)', () => {
  it('GET /pos/promo/limits khớp schema; đơn online vượt mức → POS_PROMO_QUOTA; đơn mất mạng → nhận', async () => {
    db.promoLimits = [{ policyKey: 'KM-SL', gift: { remaining: null }, discountQty: { remaining: 1 } }]
    const limits = await call('GET', '/pos/promo/limits', '/pos/promo/limits?branch=CN01')
    expect(limits.errors).toBe('No errors')
    expect((limits.json.data as unknown as { items: unknown[] }).items).toHaveLength(1)
    const base = draft()
    const line = { ...base.lines[0]!, unitQty: 2, policyRef: { key: 'KM-SL', version: 1, line: 'discount' as const }, promoDiscount: 1000 }
    const over = await call('POST', '/pos/orders', '/pos/orders', { ...base, lines: [line] }, { 'Idempotency-Key': uuidv7() })
    expect(over.status).toBe(422)
    expect(over.errors).toBe('No errors')
    expect((over.json.error as unknown as { details: unknown }).details).toMatchObject({ reason: 'POS_PROMO_QUOTA', policyKey: 'KM-SL', kind: 'discountQty', remaining: 1 })
    expect(schemaValidator('OrderDraft')({ ...base, lines: [{ ...line, promoQty: 1 }] })).toBe(true)
    const off = draft({ offlineCreatedAt: new Date().toISOString() } as Partial<OrderDraft>)
    const offline = await call('POST', '/pos/orders', '/pos/orders', { ...off, payment: { mode: 'cash', cashGiven: 10_000_000 }, lines: [{ ...line, lineId: uuidv7() }] }, { 'Idempotency-Key': uuidv7() })
    expect(offline.status).toBe(201)
    expect(db.promoLimits[0]!.discountQty.remaining).toBe(0)
  })
})

describe('hợp đồng màn sau bán', () => {
  it('đơn hàng, hoàn hàng, khách, tổng quan, ca bán khớp schema (cả phản hồi lỗi)', async () => {
    const d = draft()
    await call('POST', '/pos/orders', '/pos/orders', d, { 'Idempotency-Key': uuidv7() })
    const lineId = d.lines[0]!.lineId
    // Hoàn trọn đơn (kể cả quà: trả hàng chính thì quà trả theo — #22).
    const info = await call('GET', '/pos/orders/{id}/returnable', `/pos/orders/${d.id}/returnable`)
    const retLines = (info.json.data as unknown as { lines: { lineId: string; returnableQty: number }[] }).lines.filter((l) => l.returnableQty > 0).map((l) => ({ lineId: l.lineId, qty: l.returnableQty }))
    const ret = { id: uuidv7(), orderId: d.id, lines: retLines, refundMethod: 'cash', reason: 'Lỗi bao bì' }
    const k = () => ({ 'Idempotency-Key': uuidv7() })
    const shift = await call('GET', '/pos/shifts/current', '/pos/shifts/current')
    const results = [
      shift,
      await call('GET', '/pos/reports/orders', '/pos/reports/orders?q=BT'),
      await call('GET', '/pos/orders/{id}/returnable', `/pos/orders/${d.id}/returnable`),
      await call('GET', '/pos/orders/{id}/returnable', '/pos/orders/khong-co/returnable'),
      await call('POST', '/pos/orders/{id}/lines/{lineId}/move-to-z', `/pos/orders/${d.id}/lines/${lineId}/move-to-z`, undefined, k()), // dòng có tiền
      await call('POST', '/pos/returns', '/pos/returns', ret, k()),
      await call('POST', '/pos/returns', '/pos/returns', { ...ret, id: uuidv7() }, k()), // hết số hoàn được
      await call('GET', '/pos/returns', '/pos/returns'),
      await call('GET', '/pos/customers', '/pos/customers'),
      await call('GET', '/pos/customers/{id}/orders', `/pos/customers/${db.customers[0]!.id}/orders`),
      await call('GET', '/pos/reports/dashboard', '/pos/reports/dashboard'),
      await call('POST', '/pos/shifts/open', '/pos/shifts/open', { openingCash: 0 }, k()), // đang có ca
      await call('POST', '/pos/shifts/close', '/pos/shifts/close', { shiftId: (shift.json.data as unknown as { id: string }).id, countedCash: 0 }, k()),
      await call('GET', '/pos/shifts/current', '/pos/shifts/current'),
      await call('POST', '/pos/shifts/open', '/pos/shifts/open', { openingCash: 200000 }, k()),
    ]
    expect(results.map((r) => r.status)).toEqual([200, 200, 200, 404, 409, 201, 422, 200, 200, 200, 200, 409, 200, 404, 201])
    for (const r of results) expect(r.errors).toBe('No errors')
  })
})
