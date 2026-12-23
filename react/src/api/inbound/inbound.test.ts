// [2026-12-23] G1 ranh giới tin cậy (KE-HOACH-DOC-LAP-KE-TOAN §5, T2 phần máy bán): mỗi endpoint đường bán — bản hợp lệ qua nguyên vẹn,
// bản sai khuôn / bất thường / độc bị chặn với mã ổn định, giữ mã yêu cầu, không lộ giá trị trong nhật ký.
import { afterEach, describe, expect, it, vi } from 'vitest'
import productsFixture from '@/mocks/fixtures/products.json'
import { withFakeUnits } from '@/mocks/db'
import type { Product } from '@/api/types'
import { ApiError, guardInbound, isRejectedResponse, request, type RequestOptions } from '../client'
import { submitOrder } from '../orders'
import type { OrderDraft } from '../types'
import { classifyFailure } from '@/features/checkout/checkout'
import { INBOUND_BAD_RESPONSE as BAD, INBOUND_IMPLAUSIBLE as ODD, INBOUND_ENDPOINTS, inspectInbound, scanStructure, type InboundContext } from './guard'
import { checkCodeRange, shopSaleSeq } from './rules'
import stagingCatalog from './__fixtures__/catalog-local-staging.json'

const BR = '08022'
const ctx = (method: string, path: string, extra: Partial<InboundContext> = {}): InboundContext => ({ method, path, branch: BR, ...extra })
const codeOf = (c: InboundContext, data: unknown) => inspectInbound(c, data)?.code ?? null
const rulesOf = (c: InboundContext, data: unknown) => inspectInbound(c, data)?.issues.map((i) => i.rule) ?? []

// ---------------------------------------------------------------- Bản hợp lệ (khuôn output module pos kế toán)

const product = (sku: string, price = 650_000, taxRate: number | null = 8): Product => ({
  id: sku, sku, name: 'Sữa ' + sku, unitName: 'Hộp', price, taxRate, groupCode: '184', barcode: sku, itemId: null, parentItemId: null,
  variant: 'normal', sendTax: true, units: [{ unit: 'Hộp', ratio: 1, price, isDefault: true }, { unit: 'Thùng_24', ratio: 24, price: price * 23, isDefault: false }],
} as Product)

const bootstrap = () => ({
  branch: { code: BR, name: 'Shop 08022', taxCode: '0101234567', address: '' },
  user: { id: 'user:7', name: 'Thu ngân', roles: [] },
  menu: ['sale', 'orders', 'shift', 'overview'],
  paymentMethods: [{ code: 'TM', name: 'Tiền mặt', kind: 'cash', accountingCode: 'TM' }, { code: 'QR-VTB-CT', name: 'QR', kind: 'qr', accountingCode: 'QR-VTB-CT' }],
  exportReasons: [{ code: 'XBA', name: 'Xuất bán' }],
  saleSources: [{ code: 'GAN_SHOP', name: 'Gần shop', kind: 'offline' }],
  minTotal: 0,
  returnPolicy: { days: 3, crossShop: 'same_shop' },
  openShift: { id: 'ngay-2026-12-23', openedAt: '2026-12-23T00:00:00+07:00' },
  requireOpenShift: false,
  reservedCodes: { sale: ['08022BT12346', '08022BT12347'] },
  coreVersion: '', catalogVersion: '7626-1766400000000', promotionsVersion: '',
  warehouses: { sale: 'KHO01', gift: null, giftIssue: null },
  codeFormat: 'shop',
  delivery: { feeSku: null, feeName: 'Phí ship', feeUnit: '', staleDays: 3 },
  manualPromo: false,
  features: { customerEdit: false, stockOthers: false, sellOnCredit: false, onlineOrders: false, invoiceHold: false, shipCollect: false, giftZ: false },
  receipt: { logoUrl: '', website: '' },
})

const draft = (over: Record<string, unknown> = {}) => ({ id: '0193f0aa-0000-7000-8000-000000000001', branchCode: BR, clientTotal: 664_000, lines: [], ...over })
const line = (sku: string, amount: number, taxAmount: number) => ({ lineId: 'l-' + sku, sku, unitQty: 1, unitRatio: 1, qty: 1, unitPrice: amount + taxAmount, taxRate: 8, amount, taxAmount, promoDiscount: 0, promotions: [] })
const order = (over: Record<string, unknown> = {}) => ({
  id: '0193f0aa-0000-7000-8000-000000000001', code: '08022BT12346', status: 'completed', businessDate: '2026-12-23', createdAt: '2026-12-23T03:00:00.000Z',
  customer: { id: '', name: 'Khách lẻ', phone: '' },
  lines: [line('100021002', 601_852, 48_148), line('160219002', 12_963, 1_037)],
  subtotal: 614_815, taxTotal: 49_185, total: 664_000,
  payment: { mode: 'cash', cashGiven: 700_000, change: 36_000 }, flags: { oversold: false, promoMismatch: false }, promotions: [],
  branch: { code: BR, name: 'Shop 08022', taxCode: '0101234567' }, mirror: { status: 'pending' },
  ...over,
})
const created = (o = order(), next = ['08022BT12348']) => ({ order: o, nextReservedCodes: next, einvoiceReview: { required: false, lines: [], warnings: [] } })
const returnOrder = (over: Record<string, unknown> = {}) => ({
  id: 'r-1', code: '08022.B00269', orderId: 'o-1', orderCode: '08022BT12300', createdAt: '2026-12-23T03:00:00.000Z', businessDate: '2026-12-23',
  customer: { id: '', name: 'Khách lẻ', phone: '' }, lines: [{ lineId: 'l1', sku: '100021002', name: 'x', unitName: 'Hộp', unitRatio: 1, qty: 1, isGift: false, refund: 650_000 }],
  refundTotal: 650_000, refundMethod: 'cash', reason: 'Lỗi', flags: { promoReview: false, loyaltyReview: false }, warnings: [], ...over,
})
const evaluateBody = { branchCode: BR, lines: [{ lineKey: 'a', sku: '100033020', qty: 2, price: 122_000 }, { lineKey: 'b', sku: '160219002', qty: 1, price: 14_000 }] }
const evaluate = (over: Record<string, unknown> = {}) => ({
  applied: [{ policyRef: { key: 'KM1', version: 1, hash: 'h' }, explain: 'Từ 2 hộp còn 110.000' }],
  skipped: [], policyRefs: [{ key: 'KM1', version: 1, hash: 'h', policyId: 'p1' }],
  gifts: [{ sku: '160219002', qty: 1, policyRef: { key: 'KM1', version: 1, line: 'gift' } }],
  discounts: [{ lineKey: 'a', sku: '100033020', qty: 2, amount: 24_000, policyRef: { key: 'KM1', version: 1, line: 'discount' } }],
  ...over,
})
const customer = (phone = '0912345678') => ({ id: 'KH' + phone, name: 'Chị Lan', phone, address: '', taxCode: '', email: '', orderCount: 2, lastOrderAt: null })

/** Mỗi endpoint đường bán: lời gọi + một phản hồi hợp lệ. */
const VALID: [string, InboundContext, unknown][] = [
  ['pos.bootstrap', ctx('GET', '/pos/bootstrap', { query: { branch: BR } }), bootstrap()],
  ['pos.catalog.snapshot (giả 7.626 mã)', ctx('GET', '/pos/catalog/snapshot'), { items: (productsFixture as Product[]).map(withFakeUnits), version: 'fake-1', cursor: 'fake-1' }],
  ['pos.catalog.snapshot (local-staging)', ctx('GET', '/pos/catalog/snapshot', { branch: 'CN01' }), stagingCatalog],
  ['pos.catalog.search', ctx('GET', '/pos/catalog/search', { query: { q: 'sua' } }), [product('100021001'), product('100021002', 0, null)]],
  ['pos.catalog.barcode', ctx('GET', '/pos/catalog/barcode/5412996110352'), product('100021001')],
  ['pos.stock', ctx('GET', '/pos/stock', { query: { skus: '100021001,100021002' } }), [{ sku: '100021001', available: 93, held: 0, total: 93, z: 0 }, { sku: '100021002', available: -2, held: 1, total: -1, z: 0 }]],
  ['pos.customers.search', ctx('GET', '/pos/customers', { query: { q: '0912' } }), [customer()]],
  ['pos.customers.lookup', ctx('GET', '/pos/customers/lookup', { query: { phone: '0912 345 678' } }), customer()],
  ['pos.customers.lookup (không có)', ctx('GET', '/pos/customers/lookup', { query: { phone: '0912345678' } }), null],
  ['pos.customers.check', ctx('GET', '/pos/customers/check', { query: { phone: '+84912345678', name: 'Lan' } }), { status: 'exists', customer: customer(), message: 'Khách cũ' }],
  ['pos.customers.check (null)', ctx('GET', '/pos/customers/check', { query: { phone: '0912345678' } }), null],
  ['pos.sequences.reserve', ctx('POST', '/pos/sequences/reserve', { body: { kind: 'sale', count: 3 } }), { kind: 'sale', codes: ['08022BT99998', '08022BT99999', '08022BU00001'], expiresAt: '2026-12-24T00:00:00.000Z' }],
  ['pos.orders.create', ctx('POST', '/pos/orders', { body: draft() }), created()],
  ['pos.orders.create (gửi bù lệch tổng)', ctx('POST', '/pos/orders', { body: draft({ clientTotal: 600_000, offlineCreatedAt: '2026-12-23T02:00:00.000Z' }) }), created()],
  ['pos.orders.create (bill Z)', ctx('POST', '/pos/orders', { body: draft() }), created(order({ zBill: { code: '08022BT12346Z', lines: [line('900000001', 0, 0)] } }))],
  ['pos.orders.get', ctx('GET', '/pos/orders/0193f0aa-0000-7000-8000-000000000001'), order()],
  ['pos.orders.lookup', ctx('GET', '/pos/orders/lookup', { query: { code: '08022BT12346' } }), order()],
  ['pos.orders.qr.confirm', ctx('POST', '/pos/orders/0193f0aa-0000-7000-8000-000000000001/qr/confirm', { body: { amount: 664_000 } }), order()],
  ['pos.orders.qr.renew', ctx('POST', '/pos/orders/0193f0aa-0000-7000-8000-000000000001/qr/renew', { body: {} }), order({ status: 'awaiting_payment', qr: { amount: 664_000, status: 'waiting', expiresAt: '2026-12-23T03:05:00Z' } })],
  ['pos.orders.cancel', ctx('POST', '/pos/orders/0193f0aa-0000-7000-8000-000000000001/cancel', { body: {} }), order({ status: 'cancelled' })],
  ['pos.returns.create', ctx('POST', '/pos/returns', { body: { id: 'r-1', orderId: 'o-1' } }), returnOrder()],
  ['pos.exchanges.create', ctx('POST', '/pos/exchanges', { body: { id: 'x', return: { id: 'r-1', orderId: 'o-1' }, order: draft() } }), { return: returnOrder(), order: created() }],
  ['pos.shifts.current', ctx('GET', '/pos/shifts/current'), { id: 's1', openedAt: '2026-12-23T01:00:00Z', openingCash: 500_000, expectedCash: -20_000, blockers: [] }],
  ['pos.shifts.current (null)', ctx('GET', '/pos/shifts/current'), null],
  ['pos.shifts.open', ctx('POST', '/pos/shifts/open', { body: { openingCash: 0 } }), { id: 's1', openedAt: '2026-12-23T01:00:00Z' }],
  ['pos.shifts.close', ctx('POST', '/pos/shifts/close', { body: {} }), { id: 's1', closedAt: '2026-12-23T10:00:00Z', diff: -5_000 }],
  ['core.policies.evaluate', ctx('POST', '/policies/evaluate', { body: evaluateBody }), evaluate()],
  ['pos.promo.limits', ctx('GET', '/pos/promo/limits', { query: { branch: BR } }), { items: [{ policyKey: 'KM1', gift: { remaining: 3 }, discountQty: { remaining: null } }] }],
  ['pos.promo.quota', ctx('GET', '/pos/promo/quota', { query: { keys: 'KM1' } }), { items: [{ key: 'KM1', remaining: 2 }] }],
  ['pos.loyalty.program', ctx('GET', '/pos/loyalty/program'), { version: 'v1', settings: { enablePosEarn: true, minRedeemPoints: 100, pointLabel: 'điểm' }, tiers: [{ key: 'vip', name: 'VIP', minPoints: 1000, multiplier: 1.5 }], policies: [] }],
  ['pos.loyalty.customer', ctx('GET', '/pos/customers/KH1/loyalty'), { customerId: 'KH1', balance: 320, available: 300, totalEarned: 900, vouchers: [{ code: 'V1', discountType: 'fixed', discountValue: 50_000, maxDiscount: 0, minOrderAmount: 0 }] }],
  ['pos.loyalty.voucher', ctx('GET', '/pos/loyalty/vouchers/V1'), { code: 'V1', name: 'Giảm 10%', customerId: null, discountType: 'percent', discountValue: 10, maxDiscount: 50_000, minOrderAmount: 0, expiresAt: null, status: 'active' }],
  ['pos.vouchers.customer', ctx('GET', '/pos/vouchers/customer', { query: { phone: '0912345678' } }), [{ code: 'TGS50', amount: 50_000 }]],
]

describe('G1 — bản hợp lệ qua nguyên vẹn (không sửa, không bỏ trường)', () => {
  it.each(VALID)('%s', (_name, c, data) => {
    const before = JSON.stringify(data)
    expect(inspectInbound(c, data)).toBeNull()
    const result = { data, replayed: false }
    expect(guardInbound(c.path, { method: c.method as RequestOptions['method'], query: c.query, body: c.body }, c.branch, result, true)).toBe(result)
    expect(JSON.stringify(data)).toBe(before)
  })

  it('mọi endpoint trong danh sách đều có ít nhất một bản hợp lệ ở bộ test này', () => {
    const covered = new Set(VALID.map(([name]) => name.split(' ')[0]))
    expect(INBOUND_ENDPOINTS.map((e) => e.id).filter((id) => !covered.has(id))).toEqual([])
  })
})

// ---------------------------------------------------------------- Bản sai / độc

const snapshotOf = (items: unknown[]) => ({ items, version: 'v2', cursor: 'v2' })
const SNAP = ctx('GET', '/pos/catalog/snapshot')
const withProduct = (patch: Record<string, unknown>) => snapshotOf([product('A'), { ...product('B'), ...patch }])

describe('G1 — danh mục (snapshot / tìm / mã vạch)', () => {
  it.each([
    ['giá kiểu chuỗi', { price: '650000' }, BAD],
    ['giá lẻ đồng', { price: 650_000.5 }, BAD],
    ['thiếu mã hàng', { sku: undefined }, BAD],
    ['giá âm', { price: -1 }, ODD],
    ['giá vượt trần 10 tỷ', { price: 20_000_000_000 }, ODD],
    ['thuế 99 %', { taxRate: 99 }, ODD],
    ['thuế 37 %', { taxRate: 37 }, ODD],
    ['thuế âm', { taxRate: -1 }, ODD],
    ['ĐVT tỉ lệ 0', { units: [{ unit: 'Thùng', ratio: 0, price: 1, isDefault: false }] }, ODD],
    ['ĐVT tỉ lệ 7 số lẻ', { units: [{ unit: 'Thùng', ratio: 1.0000001, price: 1, isDefault: false }] }, ODD],
    ['giá ĐVT âm', { units: [{ unit: 'Thùng', ratio: 24, price: -5, isDefault: false }] }, ODD],
  ])('%s → chặn', (_n, patch, code) => {
    expect(codeOf(SNAP, withProduct(patch))).toBe(code)
  })

  it('trùng mã hàng → bất thường', () => {
    expect(rulesOf(SNAP, snapshotOf([product('A'), product('a ')]))).toContain('duplicate-sku')
  })

  it('mảng quá lớn (100.001 mã) → bất thường, không duyệt từng mã', () => {
    const big = { items: new Array(100_001).fill(product('A')), version: 'x', cursor: 'x' }
    expect(codeOf(SNAP, big)).toBe(ODD)
  })

  it('khoá __proto__ / constructor (JSON.parse giữ thành khoá riêng) → sai khuôn, kể cả khi công tắc tắt', () => {
    const evil = JSON.parse('{"items":[{"sku":"A","name":"x","unitName":"Hộp","price":1,"taxRate":8,"__proto__":{"isAdmin":true}}],"version":"v","cursor":"v"}')
    expect(inspectInbound(SNAP, evil)).toMatchObject({ code: BAD, issues: [{ path: 'items.0.__proto__', rule: 'dangerous-key' }] })
    expect(rulesOf(SNAP, JSON.parse('{"items":[],"version":"v","constructor":{"prototype":{}}}'))).toContain('dangerous-key')
    expect(() => guardInbound('/pos/catalog/snapshot', {}, BR, { data: evil, replayed: false }, false)).toThrow(ApiError)
    expect(({} as Record<string, unknown>).isAdmin).toBeUndefined()
  })

  it('số 1e999 (JSON → Infinity) và lồng quá sâu → sai khuôn', () => {
    expect(codeOf(SNAP, JSON.parse('{"items":[{"sku":"A","name":"x","unitName":"Hộp","price":1e999,"taxRate":8}],"version":"v"}'))).toBe(BAD)
    let deep: unknown = 1
    for (let i = 0; i < 40; i++) deep = { a: deep }
    expect(scanStructure(deep).map((i) => i.rule)).toContain('too-deep')
  })

  it('tìm hàng / mã vạch dùng cùng khuôn mặt hàng', () => {
    expect(codeOf(ctx('GET', '/pos/catalog/search'), [{ ...product('A'), taxRate: 99 }])).toBe(ODD)
    expect(codeOf(ctx('GET', '/pos/catalog/barcode/123'), { ...product('A'), price: -1 })).toBe(ODD)
    expect(codeOf(ctx('GET', '/pos/catalog/search'), { items: [] })).toBe(BAD)
  })
})

describe('G1 — bootstrap', () => {
  const B = ctx('GET', '/pos/bootstrap', { query: { branch: BR } })
  it('chi nhánh khác phạm vi đã hỏi → bất thường', () => {
    expect(rulesOf(B, { ...bootstrap(), branch: { code: '08023', name: 'x' } })).toContain('foreign-branch')
    expect(codeOf(B, { ...bootstrap(), branch: { code: '08022 ', name: 'x' } })).toBeNull() // hoa thường / khoảng trắng như bootSnapshot
  })
  it('dải số của chi nhánh khác / giảm dần / trùng → bất thường', () => {
    expect(rulesOf(B, { ...bootstrap(), reservedCodes: { sale: ['08023BT12346'] } })).toEqual(['code-foreign-branch'])
    expect(rulesOf(B, { ...bootstrap(), reservedCodes: { sale: ['08022BT12347', '08022BT12346'] } })).toEqual(['code-not-monotonic'])
    expect(rulesOf(B, { ...bootstrap(), reservedCodes: { sale: ['08022BT12346', '08022BT12346'] } })).toContain('duplicate-code')
  })
  it('thiếu hình thức thanh toán / ca sai kiểu → sai khuôn; mức tối thiểu âm → bất thường; HTTT trùng mã → bất thường', () => {
    const noPay: Record<string, unknown> = bootstrap()
    delete noPay.paymentMethods
    expect(codeOf(B, noPay)).toBe(BAD)
    expect(codeOf(B, { ...bootstrap(), openShift: 'ca-1' })).toBe(BAD)
    expect(codeOf(B, { ...bootstrap(), minTotal: -1 })).toBe(ODD)
    expect(rulesOf(B, { ...bootstrap(), paymentMethods: [...bootstrap().paymentMethods, bootstrap().paymentMethods[0]] })).toContain('duplicate')
  })
})

describe('G1 — tồn, khách', () => {
  const S = ctx('GET', '/pos/stock', { query: { skus: '100021001' } })
  it('tồn của mã không hỏi / giữ chỗ âm / sai kiểu → chặn', () => {
    expect(rulesOf(S, [{ sku: '999', available: 1, held: 0 }])).toEqual(['sku-not-requested'])
    expect(codeOf(S, [{ sku: '100021001', available: 1, held: -1 }])).toBe(ODD)
    expect(codeOf(S, [{ sku: '100021001', available: 'nhiều', held: 0 }])).toBe(BAD)
  })
  it('khách: sai khuôn bị chặn; SĐT trả về khác SĐT hỏi vẫn nhận (kế toán khớp theo mã / mobile / phone, trả mobile || phone)', () => {
    const L = ctx('GET', '/pos/customers/lookup', { query: { phone: '0912345678' } })
    expect(codeOf(L, customer('0987654321'))).toBeNull()
    expect(codeOf(L, { ...customer(), orderCount: -1 })).toBe(ODD)
    const C = ctx('GET', '/pos/customers/check', { query: { phone: '0912345678', name: 'x' } })
    expect(codeOf(C, { status: 'hacked', customer: null, message: '' })).toBe(BAD)
    expect(codeOf(ctx('GET', '/pos/customers'), { rows: [] })).toBe(BAD)
  })
})

describe('G1 — dải số phiếu', () => {
  const R = (body: Record<string, unknown> = { kind: 'sale', count: 3 }) => ctx('POST', '/pos/sequences/reserve', { body })
  const res = (codes: string[], kind = 'sale') => ({ kind, codes, expiresAt: '2026-12-24T00:00:00Z' })
  it('số của chi nhánh khác / giảm dần / trùng / nhiều hơn đã xin / sai loại / hạn không đọc được → chặn', () => {
    expect(rulesOf(R(), res(['08023BT10000']))).toEqual(['code-foreign-branch'])
    expect(rulesOf(R(), res(['08022BT10002', '08022BT10001']))).toEqual(['code-not-monotonic'])
    expect(rulesOf(R(), res(['08022BT10001', '08022bt10001']))).toContain('duplicate-code')
    expect(rulesOf(R({ kind: 'sale', count: 1 }), res(['08022BT10001', '08022BT10002']))).toEqual(['more-codes-than-requested'])
    expect(rulesOf(R(), res(['08022.B00001'], 'return'))).toEqual(['kind-mismatch'])
    expect(codeOf(R(), { ...res(['08022BT10001']), expiresAt: 'mai' })).toBe(BAD)
    expect(codeOf(R(), res(['08022BT10001 OR 1=1']))).toBe(BAD)
  })
  it('đổi dải chữ BT99999 → BU00001 vẫn tăng; chi nhánh không phải mã shop: chỉ kiểm cùng tiền tố tăng dần', () => {
    expect(shopSaleSeq('08022', '08022BU00001')).toBe(shopSaleSeq('08022', '08022BT99999')! + 1)
    expect(checkCodeRange(['HD2612000101', 'HD2612000102'], 'CN-NA', 'sale', 'c')).toEqual([])
    expect(checkCodeRange(['HD2612000102', 'HD2612000101'], 'CN-NA', 'sale', 'c').map((i) => i.rule)).toEqual(['code-not-monotonic'])
  })
})

describe('G1 — tạo đơn / gửi lại / tra đơn', () => {
  const O = (over: Record<string, unknown> = {}) => ctx('POST', '/pos/orders', { body: draft(over) })
  it('id khác đơn đã gửi → bất thường', () => {
    expect(rulesOf(O(), created(order({ id: 'khac' })))).toEqual(['order-id-mismatch'])
  })
  it('gửi lại (cùng key) mà tổng khác clientTotal → bất thường; đơn gửi bù offline được lệch', () => {
    expect(rulesOf(O({ clientTotal: 1_000 }), created())).toEqual(['order-total-mismatch'])
    expect(codeOf(O({ clientTotal: 1_000, offlineCreatedAt: '2026-12-23T00:00:00Z' }), created())).toBeNull()
  })
  it('tổng không khớp dòng / tổng vượt tiền hàng + thuế → bất thường', () => {
    expect(rulesOf(O(), created(order({ subtotal: 614_816 })))).toContain('subtotal-mismatch-lines')
    expect(rulesOf(O(), created(order({ taxTotal: 1 })))).toContain('tax-mismatch-lines')
    expect(rulesOf(O({ clientTotal: 700_000 }), created(order({ total: 700_000 })))).toContain('total-above-lines')
  })
  it('đơn của chi nhánh khác / mã phiếu dãy khác / bill Z dãy khác / số kế tiếp dãy khác → bất thường', () => {
    expect(rulesOf(O(), created(order({ branch: { code: '08023' } })))).toEqual(['foreign-branch'])
    expect(rulesOf(O(), created(order({ code: '08023BT12346' })))).toEqual(['code-foreign-branch'])
    expect(rulesOf(O(), created(order({ zBill: { code: '08023BT1Z', lines: [] } })))).toEqual(['code-foreign-branch'])
    expect(rulesOf(O(), created(order(), ['08099BT1']))).toEqual(['code-foreign-branch'])
  })
  it('dòng tiền âm / thuế dòng 99 % → bất thường; thiếu dòng → sai khuôn', () => {
    expect(codeOf(O(), created(order({ lines: [{ ...line('A', -1, 0) }], subtotal: 0, taxTotal: 0, total: 0 })))).toBe(ODD)
    expect(codeOf(O(), created(order({ lines: [{ ...line('100021002', 601_852, 48_148), taxRate: 99 }, line('160219002', 12_963, 1_037)] })))).toBe(ODD)
    const noLines: Record<string, unknown> = order()
    delete noLines.lines
    expect(codeOf(O(), created(noLines as never))).toBe(BAD)
  })
  it('tra đơn theo id / xác nhận QR / huỷ trả đơn khác id → bất thường', () => {
    expect(rulesOf(ctx('GET', '/pos/orders/abc'), order())).toEqual(['order-id-mismatch'])
    expect(rulesOf(ctx('POST', '/pos/orders/abc/qr/confirm'), order())).toEqual(['order-id-mismatch'])
    expect(rulesOf(ctx('POST', '/pos/orders/abc/cancel'), order())).toEqual(['order-id-mismatch'])
  })
  it('hoàn / đổi: id, đơn gốc, mã phiếu hoàn, tiền hoàn âm', () => {
    const R = ctx('POST', '/pos/returns', { body: { id: 'r-1', orderId: 'o-1' } })
    expect(rulesOf(R, returnOrder({ id: 'r-2' }))).toEqual(['return-id-mismatch'])
    expect(rulesOf(R, returnOrder({ orderId: 'o-9' }))).toEqual(['order-id-mismatch'])
    expect(rulesOf(R, returnOrder({ code: '08023.B00001' }))).toEqual(['code-foreign-branch'])
    expect(codeOf(R, returnOrder({ refundTotal: -650_000 }))).toBe(ODD)
    const X = ctx('POST', '/pos/exchanges', { body: { return: { id: 'r-1', orderId: 'o-1' }, order: draft() } })
    expect(rulesOf(X, { return: returnOrder(), order: created(order({ id: 'khac' })) })).toEqual(['order-id-mismatch'])
  })
  it('ca: mở ca thiếu id → sai khuôn', () => {
    expect(codeOf(ctx('POST', '/pos/shifts/open'), { openedAt: 'x' })).toBe(BAD)
  })
})

describe('G1 — khuyến mãi, voucher, điểm', () => {
  const E = ctx('POST', '/policies/evaluate', { body: evaluateBody })
  it('giảm ở dòng không gửi / tiền giảm âm / vượt tiền dòng / quà SL âm → chặn; tiền giảm số lẻ của Core vẫn nhận', () => {
    expect(rulesOf(E, evaluate({ discounts: [{ lineKey: 'z', sku: '100033020', qty: 1, amount: 1, policyRef: { key: 'K' } }] }))).toEqual(['unknown-line'])
    expect(codeOf(E, evaluate({ discounts: [{ lineKey: 'a', sku: '100033020', qty: 2, amount: 12_200.5, policyRef: { key: 'K' } }] }))).toBeNull()
    expect(codeOf(E, evaluate({ discounts: [{ lineKey: 'a', sku: '100033020', qty: 2, amount: -1, policyRef: { key: 'K' } }] }))).toBe(ODD)
    expect(rulesOf(E, evaluate({ discounts: [{ lineKey: 'b', sku: '160219002', qty: 1, amount: 14_001, policyRef: { key: 'K' } }] }))).toEqual(['discount-above-line'])
    expect(codeOf(E, evaluate({ gifts: [{ sku: 'X', qty: -3, policyRef: { key: 'K' } }] }))).toBe(ODD)
    expect(codeOf(E, evaluate({ discounts: 'all' }))).toBe(BAD)
  })
  it('voucher giảm âm / hạn mức còn lại âm / số dư điểm sai kiểu → chặn', () => {
    expect(codeOf(ctx('GET', '/pos/loyalty/vouchers/V1'), { code: 'V1', discountType: 'fixed', discountValue: -50_000 })).toBe(ODD)
    expect(codeOf(ctx('GET', '/pos/promo/limits'), { items: [{ policyKey: 'K', gift: { remaining: -1 } }] })).toBe(ODD)
    expect(codeOf(ctx('GET', '/pos/customers/KH1/loyalty'), { customerId: 'KH1', balance: '9999', available: 1 })).toBe(BAD)
    expect(codeOf(ctx('GET', '/pos/vouchers/customer'), [{ amount: 1 }])).toBe(BAD)
  })
})

// ---------------------------------------------------------------- Qua client: mã lỗi, mã yêu cầu, nhật ký, không gửi lại

afterEach(() => {
  vi.unstubAllGlobals()
  vi.restoreAllMocks()
})

function respond(body: unknown, id = 'trace-g1') {
  const mock = vi.fn(async () => Response.json(body, { status: 200, headers: { 'X-Request-Id': id } }))
  vi.stubGlobal('fetch', mock)
  return mock
}

describe('G1 — qua request()', () => {
  it('ApiError 502 mã ổn định, giữ mã yêu cầu, câu tiếng Việt, retryable (đường lùi bản lưu), nhật ký không có giá trị / SĐT', async () => {
    const warn = vi.spyOn(console, 'warn').mockImplementation(() => undefined)
    respond({ ok: true, data: { status: 'exists', customer: { ...customer('0987654321'), orderCount: -5 }, message: '' } })
    const err = await request('/pos/customers/check', { query: { phone: '0912345678' } }).catch((e: unknown) => e)
    expect(err).toBeInstanceOf(ApiError)
    expect(err).toMatchObject({ status: 502, code: ODD, requestId: 'trace-g1', retryable: true })
    expect((err as ApiError).message).toMatch(/kế toán gửi về bất thường/)
    expect(isRejectedResponse(err)).toBe(true)
    const logged = JSON.stringify(warn.mock.calls)
    expect(logged).toContain('pos.customers.check')
    expect(logged).toContain('trace-g1')
    expect(logged).not.toMatch(/0987654321|0912345678|Chị Lan/)
  })

  it('công tắc strictInbound = false: chỉ ghi nhật ký, trả dữ liệu như cũ (đường quay về)', () => {
    vi.spyOn(console, 'warn').mockImplementation(() => undefined)
    const result = { data: snapshotOf([{ ...product('A'), price: -1 }]), replayed: false }
    expect(guardInbound('/pos/catalog/snapshot', {}, BR, result, false)).toBe(result)
  })

  it('tạo đơn: phản hồi bị chặn không tự gửi lại, chốt đơn ra trạng thái "chưa rõ" (không báo thành công)', async () => {
    vi.spyOn(console, 'warn').mockImplementation(() => undefined)
    const mock = respond({ ok: true, data: created(order({ total: 1_000, subtotal: 926, taxTotal: 74, lines: [line('100021002', 926, 74)] })) })
    const err = await submitOrder(draft() as unknown as OrderDraft, 'key-1', { retryDelaysMs: [0, 0, 0] }).catch((e: unknown) => e)
    expect(err).toMatchObject({ code: ODD, requestId: 'trace-g1' })
    expect(mock).toHaveBeenCalledTimes(1)
    expect(classifyFailure(err)).toMatchObject({ kind: 'uncertain', code: ODD })
  })

  it('tạo đơn hợp lệ: đi qua nguyên vẹn (cùng kết quả như trước G1)', async () => {
    const body = created()
    respond({ ok: true, data: body })
    const r = await submitOrder(draft() as unknown as OrderDraft, 'key-2', { retryDelaysMs: [] })
    expect(r).toMatchObject({ ...body, replayed: false, attempts: 1 })
  })
})
