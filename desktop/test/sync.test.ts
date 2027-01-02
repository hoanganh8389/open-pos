// [2027-01-02 Võ Hoàng] G11 — bán lúc mất mạng rồi đẩy hộp thư đi lên WP giả: đủ đơn, không trùng khi mất phản hồi giữa chừng, lỗi nghiệp vụ giữ lại (đóng góp)
// [2027-01-02 Võ Hoàng] G11 bước 2 — WP giả chuyển sang token thiết bị (test/fakeWp.ts) (đóng góp)
import { afterEach, describe, expect, it } from 'vitest'
import { pullMaster, pushOutbox, refillCodes } from '../src/server/sync'
import { WpClient } from '../src/server/wp'
import { fakeWp, TOKEN_A1 } from './fakeWp'
import { BR, cashDraft, harness, type Harness } from './helpers'

let h: Harness | null = null
afterEach(async () => {
  await h?.srv.close()
  h = null
})
const later = (min: number) => () => new Date(Date.now() + min * 60_000)

describe('đồng bộ máy ↔ WP', () => {
  it('kéo dữ liệu chủ + xin dải số từ WP; WP tắt → máy vẫn bán bằng số đã cấp; WP bật → đẩy đủ 3 đơn, số khác nhau, mang offlineCreatedAt', async () => {
    const wp = fakeWp()
    const port = await wp.listen()
    h = await harness({ pool: [] })
    const client = new WpClient({ siteUrl: `http://127.0.0.1:${port}/shop/`, token: TOKEN_A1, deviceId: 'MAY-A1', timeoutMs: 2000 })
    expect((await pullMaster(h.db, client)).ok).toBe(true)
    expect((await refillCodes(h.db, client, '2027-01-02')).added).toBe(200)
    await wp.close() // mất mạng

    h.srv.state.online = false
    await h.call('POST', '/pos/shifts/open', { openingCash: 0 })
    const ids: string[] = []
    for (let i = 0; i < 3; i++) {
      const d = cashDraft([{ sku: 'SP2', unitName: 'Gói', unitQty: 1, clientUnitPrice: 22000 }], 50000)
      const r = await h.call('POST', '/pos/orders', d)
      expect(r.status).toBe(201)
      ids.push(d.id)
    }
    const down = await pushOutbox(h.db, client)
    expect(down).toMatchObject({ sent: 0, left: 3 })

    const wp2 = fakeWp()
    await wp2.listen(port) // có mạng lại
    const up = await pushOutbox(h.db, client, later(30))
    expect(up).toMatchObject({ sent: 3, rejected: 0, left: 0 })
    expect([...wp2.orders.keys()].sort()).toEqual([...ids].sort())
    const sentCodes = [...wp2.orders.values()].map((o) => o.code)
    expect(new Set(sentCodes).size).toBe(3)
    expect(sentCodes.sort()).toEqual(['CN01BT20001', 'CN01BT20002', 'CN01BT20003'])
    for (const o of wp2.orders.values()) expect(o.body).toMatchObject({ deviceId: 'MAY-A1', offlineCreatedAt: expect.stringMatching(/Z$/) })
    // Đẩy lại lần nữa: không gửi gì thêm.
    expect(await pushOutbox(h.db, client, later(60))).toMatchObject({ sent: 0, left: 0 })
    expect(wp2.posts).toHaveLength(3)
    await wp2.close()
  })

  it('mất phản hồi sau khi WP đã ghi đơn → gửi lại cùng id, WP trả bản cũ: một đơn ở WP, máy ghi đã gửi', async () => {
    const wp = fakeWp({ dropFirstOrderResponse: true })
    const port = await wp.listen()
    h = await harness({ shop: { requireOpenShift: false } })
    const client = new WpClient({ siteUrl: `http://127.0.0.1:${port}/shop/`, token: TOKEN_A1, deviceId: 'MAY-A1', timeoutMs: 2000 })
    client.setBranch(BR)
    await h.call('POST', '/pos/orders', cashDraft([{ sku: 'SP1', unitName: 'Hộp', unitQty: 1, clientUnitPrice: 108000 }], 108000))
    const first = await pushOutbox(h.db, client)
    expect(first).toMatchObject({ sent: 0, left: 1 })
    const again = await pushOutbox(h.db, client, later(30))
    expect(again).toMatchObject({ sent: 1, left: 0 })
    expect(wp.orders.size).toBe(1)
    expect(wp.posts).toHaveLength(2)
    const row = h.db.prepare('SELECT status, receipt FROM outbox').get() as { status: string; receipt: string }
    expect(row.status).toBe('sent')
    expect(JSON.parse(row.receipt)).toMatchObject({ replayed: true })
    await wp.close()
  })

  it('WP từ chối nghiệp vụ (422) → giữ đơn ở máy trạng thái rejected, không gửi lại tự động', async () => {
    h = await harness({ shop: { requireOpenShift: false } })
    const d = cashDraft([{ sku: 'SP2', unitName: 'Gói', unitQty: 1, clientUnitPrice: 22000 }], 22000)
    const wp = fakeWp({ reject: new Set([d.id]) })
    const port = await wp.listen()
    const client = new WpClient({ siteUrl: `http://127.0.0.1:${port}/shop/`, token: TOKEN_A1, deviceId: 'MAY-A1' })
    await h.call('POST', '/pos/orders', d)
    expect(await pushOutbox(h.db, client)).toMatchObject({ rejected: 1, left: 0 })
    expect(await pushOutbox(h.db, client, later(60))).toMatchObject({ sent: 0, rejected: 0 })
    expect(wp.posts).toHaveLength(1)
    expect((h.db.prepare('SELECT status, last_error FROM outbox').get() as { status: string; last_error: string }).last_error).toMatch(/^PRICE_CHANGED/)
    await wp.close()
  })
})
