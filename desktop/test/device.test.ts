// [2027-01-02 Võ Hoàng] G11 bước 2 — ghép máy bằng mã một lần, token niêm phong, thu hồi giữ đơn chờ, ghép lại đẩy tiếp; PIN khoá máy (đóng góp)
import { mkdtempSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import { afterEach, describe, expect, it } from 'vitest'
import { startLocalServer } from '../src/server/app'
import { clientFromLink, loadLink } from '../src/server/device'
import { LOCK_MS, MAX_FAILS } from '../src/server/pin'
import { startRuntime, type Runtime } from '../src/server/runtime'
import { cipherBox, plainBox } from '../src/server/secrets'
import { fakeWp, type FakeWp } from './fakeWp'
import { BR, cashDraft, harness, type Harness } from './helpers'

/** Hộp thử: đảo byte (đủ để chứng minh token không nằm nguyên trong CSDL). */
const xorBox = cipherBox('thu', async (s) => Buffer.from(Buffer.from(s, 'utf8').map((b) => b ^ 0x5a)), async (b) => Buffer.from(b.map((x) => x ^ 0x5a)).toString('utf8'))

let h: Harness | null = null
let wp: FakeWp | null = null
let rt: Runtime | null = null
afterEach(async () => {
  await h?.srv.close()
  await rt?.stop()
  await wp?.close()
  h = null
  wp = null
  rt = null
})

const dump = (hh: Harness) => JSON.stringify(hh.db.prepare('SELECT * FROM settings').all())
const sell = (hh: Harness) => hh.call('POST', '/pos/orders', cashDraft([{ sku: 'SP2', unitName: 'Gói', unitQty: 1, clientUnitPrice: 22000 }], 22000))

describe('ghép máy bằng mã một lần → token thiết bị', () => {
  it('mã đúng → lưu token đã niêm phong (không nằm nguyên trong CSDL), kéo dữ liệu chủ + xin số bằng token, không cookie / nonce', async () => {
    wp = fakeWp()
    const port = await wp.listen()
    wp.issueCode('K7Q2M-9XDHA')
    h = await harness({ pool: [], box: xorBox, deviceId: 'MAY-B2' })
    const bad = await h.call('POST', '/desktop/pair', { siteUrl: `http://127.0.0.1:${port}/shop/`, code: 'SAI00-SAI00', deviceName: 'Quầy 1' })
    expect(bad.status).toBe(401)
    expect(bad.body.error.code).toBe('POS_DEVICE_CODE_INVALID')
    expect((await h.call('GET', '/desktop/status')).body.data.paired).toBe(false)

    const ok = await h.call('POST', '/desktop/pair', { siteUrl: `http://127.0.0.1:${port}/shop`, code: 'k7q2m 9xdha', deviceName: 'Quầy 1' })
    expect(ok.status).toBe(200)
    expect(ok.body.data).toMatchObject({ branch: BR, cashier: { id: 7, name: 'Thu ngân WP' }, sync: { pull: { ok: true }, codes: { ok: true, added: 200 } } })
    const link = loadLink(h.db)!
    expect(link.siteUrl).toBe(`http://127.0.0.1:${port}/shop/`)
    expect(link.sealedToken.startsWith('thu:')).toBe(true)
    const token = await xorBox.open(link.sealedToken)
    expect(token.startsWith('tgsd_gia-')).toBe(true)
    expect(dump(h)).not.toContain(token)
    expect(wp.seenHeaders.length).toBeGreaterThan(0)
    expect(wp.seenHeaders.every((x) => x.token === token && !x.cookie && !x.nonce)).toBe(true)
    const st = (await h.call('GET', '/desktop/status')).body.data
    expect(st).toMatchObject({ paired: true, revoked: null, deviceId: 'MAY-B2', codesLeft: 200 })
    // Mã đã dùng không ghép được lần nữa.
    expect((await h.call('POST', '/desktop/pair', { siteUrl: `http://127.0.0.1:${port}/shop/`, code: 'K7Q2M-9XDHA' })).status).toBe(401)
    // Mở token bằng hộp khác loại → coi như chưa ghép.
    expect(await clientFromLink(h.db, plainBox, 'MAY-B2')).toBeNull()
  })
})

describe('thu hồi máy', () => {
  it('WP thu hồi → máy ngừng gọi WP, chặn bán / xin số mới (409), đơn chờ giữ nguyên (không tính lượt, không rejected); mở lại app vẫn thu hồi; ghép lại → đẩy đủ đơn chờ', async () => {
    wp = fakeWp()
    const port = await wp.listen()
    const site = `http://127.0.0.1:${port}/shop/`
    wp.issueCode('AAAAA-BBBBB')
    const dir = mkdtempSync(join(tmpdir(), 'g11-thuhoi-'))
    rt = await startRuntime({ dataDir: dir, port: 0, deviceId: 'MAY-C3', syncEveryMs: 0, pair: { siteUrl: site, code: 'AAAAA-BBBBB' } })
    const call = async (method: 'GET' | 'POST', path: string, body?: unknown) => {
      const r = await fetch(`${rt!.server.origin}${path.startsWith('/desktop') ? path : `/wp-json/tgs-pos/v1${path}`}`, { method, headers: { 'Content-Type': 'application/json' }, body: body === undefined ? undefined : JSON.stringify(body) })
      return { status: r.status, body: await r.json() }
    }
    expect((await call('GET', '/desktop/status')).body.data).toMatchObject({ paired: true, codesLeft: 200, branch: BR })
    // Bán 2 đơn khi mất mạng (chưa đẩy).
    rt.server.state.online = false
    const d1 = cashDraft([{ sku: 'SP2', unitName: 'Gói', unitQty: 1, clientUnitPrice: 22000 }], 22000)
    const d2 = cashDraft([{ sku: 'SP1', unitName: 'Hộp', unitQty: 1, clientUnitPrice: 108000 }], 108000)
    await call('POST', '/pos/shifts/open', { openingCash: 0 })
    expect((await call('POST', '/pos/orders', d1)).status).toBe(201)
    expect((await call('POST', '/pos/orders', d2)).status).toBe(201)

    wp.revokeDevice('MAY-C3')
    const s = (await call('POST', '/desktop/sync', {})).body.data
    expect(s.revoked).toBe('POS_DEVICE_REVOKED')
    const st = (await call('GET', '/desktop/status')).body.data
    expect(st).toMatchObject({ revoked: { code: 'POS_DEVICE_REVOKED' }, outbox: { pending: 2, sent: 0, rejected: 0 } })
    expect((rt.db.prepare('SELECT SUM(attempts) AS n FROM outbox').get() as { n: number }).n).toBe(0)
    expect(wp.posts).toEqual([]) // WP từ chối ở lớp token, không ghi đơn nào
    const calls = wp.seenHeaders.length
    const blocked = await call('POST', '/pos/orders', cashDraft([{ sku: 'SP2', unitName: 'Gói', unitQty: 1, clientUnitPrice: 22000 }], 22000))
    expect(blocked.status).toBe(409)
    expect(blocked.body.error.code).toBe('POS_DEVICE_REVOKED')
    expect((await call('POST', '/pos/sequences/reserve', { kind: 'sale' })).body.error.code).toBe('POS_DEVICE_REVOKED')
    await call('POST', '/desktop/sync', {})
    expect(wp.seenHeaders.length).toBe(calls) // không gọi WP nữa
    // Trang vào: đưa về trang ghép máy.
    const root = await fetch(`${rt.server.origin}/`, { redirect: 'manual' })
    expect(root.headers.get('location')).toBe('/desktop/ui/pair')

    // Mở lại app: vẫn thu hồi, đơn chờ còn nguyên.
    await rt.stop()
    rt = await startRuntime({ dataDir: dir, port: 0, syncEveryMs: 0 })
    expect((await call('GET', '/desktop/status')).body.data).toMatchObject({ revoked: { code: 'POS_DEVICE_REVOKED' }, outbox: { pending: 2 } })

    // Quản trị cấp mã mới → ghép lại (cùng mã máy) → đẩy đủ 2 đơn chờ, bán lại được.
    wp.issueCode('CCCCC-DDDDD')
    const again = await call('POST', '/desktop/pair', { siteUrl: site, code: 'CCCCC-DDDDD' })
    expect(again.status).toBe(200)
    expect(again.body.data.sync.push).toMatchObject({ sent: 2, left: 0 })
    expect([...wp.orders.keys()].sort()).toEqual([d1.id, d2.id].sort())
    expect((await call('GET', '/desktop/status')).body.data).toMatchObject({ revoked: null, outbox: { pending: 0, sent: 2 } })
    expect((await call('POST', '/pos/orders', cashDraft([{ sku: 'SP2', unitName: 'Gói', unitQty: 1, clientUnitPrice: 22000 }], 22000))).status).toBe(201)
  })
})

describe('PIN thu ngân tại máy', () => {
  it('PIN băm (không lưu PIN); mở app → khoá: API bán 423, trang /pos/ về trang mở khoá; sai 5 lần → khoá 5 phút kể cả PIN đúng; hết giờ → mở được', async () => {
    let t = Date.parse('2027-01-02T03:00:00Z')
    h = await harness({ shop: { requireOpenShift: false }, now: () => new Date(t) })
    expect((await h.call('POST', '/desktop/pin', { pin: '12a4' })).status).toBe(422)
    expect((await h.call('POST', '/desktop/pin', { pin: '2468' })).status).toBe(200)
    expect(dump(h)).not.toContain('2468')
    // Đổi PIN phải đúng PIN cũ.
    expect((await h.call('POST', '/desktop/pin', { pin: '1357', currentPin: '0000' })).status).toBe(401)
    expect((await h.call('POST', '/desktop/pin', { pin: '1357', currentPin: '2468' })).status).toBe(200)
    expect((await sell(h)).status).toBe(201) // máy đang mở (vừa đặt PIN trong phiên)

    // Mở lại app (server mới, cùng CSDL) → khoá.
    const db = h.db
    await h.srv.close()
    const srv = await startLocalServer({ db, now: () => new Date(t) })
    h = { ...h, srv, call: async (method, path, body) => {
      const r = await fetch(`${srv.origin}${path.startsWith('/desktop') || path.startsWith('/api') ? path : `/wp-json/tgs-pos/v1${path}`}`, { method, headers: { 'Content-Type': 'application/json', 'X-Branch': BR }, body: body === undefined ? undefined : JSON.stringify(body) })
      return { status: r.status, body: await r.json(), headers: r.headers }
    } }
    expect((await h.call('GET', '/desktop/status')).body.data.locked).toBe(true)
    const locked = await sell(h)
    expect(locked.status).toBe(423)
    expect(locked.body.error.code).toBe('POS_LOCKED')
    expect((await h.call('POST', '/api/v1/auth/wp-sso', {})).status).toBe(423)
    expect((await h.call('POST', '/desktop/printer', { encoding: 'ascii' })).status).toBe(423)
    expect((await fetch(`${srv.origin}/pos/`, { redirect: 'manual' })).headers.get('location')).toBe('/desktop/ui/unlock')
    expect((await fetch(`${srv.origin}/desktop/ui/unlock`)).status).toBe(200)

    for (let i = 1; i < MAX_FAILS; i++) {
      const r = await h.call('POST', '/desktop/unlock', { pin: '0000' })
      expect(r.status).toBe(401)
      expect(r.body.error.details.left).toBe(MAX_FAILS - i)
    }
    const lockout = await h.call('POST', '/desktop/unlock', { pin: '0000' })
    expect(lockout.status).toBe(423)
    expect(lockout.body.error.code).toBe('POS_PIN_LOCKED')
    expect((await h.call('POST', '/desktop/unlock', { pin: '1357' })).status).toBe(423) // đúng PIN vẫn chờ
    t += LOCK_MS + 1000
    expect((await h.call('POST', '/desktop/unlock', { pin: '1357' })).status).toBe(200)
    expect((await sell(h)).status).toBe(201)
    // Khoá tay rồi mở lại.
    expect((await h.call('POST', '/desktop/lock', {})).status).toBe(200)
    expect((await sell(h)).status).toBe(423)
    expect((await h.call('POST', '/desktop/unlock', { pin: '1357' })).status).toBe(200)
  })

  it('máy không đặt PIN → không khoá, không khoá tay được', async () => {
    h = await harness({ shop: { requireOpenShift: false } })
    expect((await h.call('GET', '/desktop/status')).body.data).toMatchObject({ locked: false, hasPin: false })
    expect((await h.call('POST', '/desktop/lock', {})).status).toBe(409)
    expect((await sell(h)).status).toBe(201)
  })
})
