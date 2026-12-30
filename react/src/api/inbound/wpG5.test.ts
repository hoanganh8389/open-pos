// [2026-12-24 Võ Hoàng] G5 — phản hồi đường GHI ở WP (shop nguồn local) qua được chính lớp kiểm G1 của máy bán (đóng góp)
import { describe, expect, it } from 'vitest'
import { inspectInbound, type InboundContext } from './guard'
import bootstrap from './__fixtures__/wp-g5/bootstrap.json'
import reserve from './__fixtures__/wp-g5/reserve.json'
import draft from './__fixtures__/wp-g5/order-draft.json'
import created from './__fixtures__/wp-g5/order-create.json'
import shiftOpen from './__fixtures__/wp-g5/shift-open.json'
import shiftCurrent from './__fixtures__/wp-g5/shift-current.json'
import shiftClose from './__fixtures__/wp-g5/shift-close.json'

// Tệp mẫu = `data` mà tests/test-g5-ghi-don.php nhận từ WP tạm (G5_DUMP=…, site shop2, mã chi nhánh TEST02, dữ liệu thử G5T — không có
// dữ liệu khách thật). Dải số cắt còn 5 số cho gọn.
const BR = 'TEST02'
const ctx = (method: string, path: string, extra: Partial<InboundContext> = {}): InboundContext => ({ method, path, branch: BR, ...extra })
const clone = <T>(v: T): T => JSON.parse(JSON.stringify(v)) as T

describe('G5: phản hồi WP (nguồn local) qua khuôn G1 (inspectInbound)', () => {
  it.each([
    ['pos.bootstrap (shop local: ca WP, số của máy, chỉ tiền mặt)', ctx('GET', '/pos/bootstrap', { query: { branch: BR } }), bootstrap],
    ['pos.sequences.reserve', ctx('POST', '/pos/sequences/reserve', { body: { kind: 'sale', deviceId: 'MAY-1' } }), reserve],
    ['pos.orders.create', ctx('POST', '/pos/orders', { body: draft }), created],
    ['pos.shifts.open', ctx('POST', '/pos/shifts/open', { body: { openingCash: 500000 } }), shiftOpen],
    ['pos.shifts.current', ctx('GET', '/pos/shifts/current'), shiftCurrent],
    ['pos.shifts.close', ctx('POST', '/pos/shifts/close', { body: { shiftId: shiftOpen.id, countedCash: 1 } }), shiftClose],
  ])('%s → dùng được (null)', (_id, c, data) => {
    expect(inspectInbound(c, data)).toBeNull()
  })

  it('bootstrap shop local chỉ có Tiền mặt, nguồn wp-local, ca mở là ca WP', () => {
    expect(bootstrap.paymentMethods.map((m) => m.kind)).toEqual(['cash'])
    expect(bootstrap.sources).toMatchObject({ source: 'wp-local' })
    expect(bootstrap.openShift?.id).toBe(shiftOpen.id)
  })

  it('đơn WP bị sửa tổng / lạc chi nhánh / sai id → G1 chặn như phản hồi kế toán', () => {
    const total = clone(created)
    total.order.total += 1000
    expect(inspectInbound(ctx('POST', '/pos/orders', { body: draft }), total)?.issues.map((i) => i.rule)).toContain('order-total-mismatch')
    const id = clone(created)
    id.order.id = 'a5e99999-0000-4000-8000-000000000000'
    expect(inspectInbound(ctx('POST', '/pos/orders', { body: draft }), id)?.issues.map((i) => i.rule)).toContain('order-id-mismatch')
    expect(inspectInbound(ctx('POST', '/pos/orders', { body: draft, branch: 'KHAC1' }), created)).not.toBeNull()
  })
})

// [2026-12-30] Diễn tập UAT shop local (T3): máy xin 50 số (POOL_SIZE) mà WP trả cả dải 200 số chưa dùng của máy → G1 chặn
// "more-codes-than-requested", dải không vào máy, mất mạng không bán được. Đường WP (local) nhận cả dải; đường kế toán giữ luật cũ.
describe('G9a: xin dải số ở WP (nguồn local) trả nhiều hơn số xin', () => {
  const shop = 'CN01'
  const range = (from: number, n: number) => Array.from({ length: n }, (_, i) => `${shop}BT${String(from + i).padStart(5, '0')}`)
  const body = { kind: 'sale', count: 50, businessDate: '2026-12-30', deviceId: 'MAY-1' }
  const res = (codes: string[]) => ({ kind: 'sale', codes, expiresAt: '2027-01-06T05:07:48Z' })
  const c = (local?: boolean) => ({ method: 'POST', path: '/pos/sequences/reserve', branch: shop, body, ...(local === undefined ? {} : { local }) })

  it('WP trả 200 số (cả dải của máy) cho lần xin 50 → dùng được', () => {
    expect(inspectInbound(c(true), res(range(11107, 200)))).toBeNull()
  })
  it('còn 19 số → WP trả 19 + dải mới 200 = 219 số tăng dần → dùng được', () => {
    expect(inspectInbound(c(true), res([...range(11288, 19), ...range(11508, 200)]))).toBeNull()
  })
  it('WP vẫn bị chặn khi số sai chi nhánh / không tăng dần / trùng', () => {
    expect(inspectInbound(c(true), res(['CN02BT00001']))?.issues.map((i) => i.rule)).toContain('code-foreign-branch')
    expect(inspectInbound(c(true), res([...range(11107, 3), ...range(11107, 1)]))?.issues.map((i) => i.rule)).toEqual(expect.arrayContaining(['duplicate-code', 'code-not-monotonic']))
  })
  it('kế toán (không phải đường WP) trả nhiều hơn số xin → vẫn chặn như cũ', () => {
    expect(inspectInbound(c(), res(range(11107, 200)))?.issues.map((i) => i.rule)).toContain('more-codes-than-requested')
    expect(inspectInbound(c(false), res(range(11107, 51)))?.issues.map((i) => i.rule)).toContain('more-codes-than-requested')
  })
  it('guardInbound: đường WP (local = true) không ném lỗi; đường kế toán ném ApiError 502', async () => {
    const { ApiError, guardInbound } = await import('../client')
    const result = { data: res(range(11107, 200)), replayed: false }
    expect(guardInbound('/pos/sequences/reserve', { method: 'POST', body }, shop, result, true, true)).toBe(result)
    expect(() => guardInbound('/pos/sequences/reserve', { method: 'POST', body }, shop, result, true, false)).toThrow(ApiError)
  })
})
