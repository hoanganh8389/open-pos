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
