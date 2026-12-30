// [2026-12-26 Võ Hoàng] G9a — mất mạng ở máy, shop nguồn `local`: luật bán, số bill, bản khởi động nhiều ngày, khách quen, service worker (đóng góp)
import 'fake-indexeddb/auto'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { posDb } from '@/infrastructure/posDb'
import type { Bootstrap, Customer, PaymentDraft } from '@/api/types'
import { mergePool, useCodePool } from './codePool'
import { LOCAL_OFFLINE_CASH_ONLY, LOCAL_OFFLINE_NO_EXCHANGE, LOCAL_OFFLINE_NO_VOUCHER, LOCAL_OFFLINE_SHIP, bannerTexts, browserOffline, localOfflineCode, localOfflinePayBlock } from './offlineLocal'
import { daysBetween, loadBootSnapshot, readBootSnapshot, saveBootSnapshot } from '@/infrastructure/bootSnapshot'
import { FREQUENT_KEEP, findFrequent, mergeFrequent, rememberCustomers, searchFrequent } from '@/infrastructure/frequentCustomers'
import { OFFLINE_CACHE_PREFIX, syncOfflineShell, wantsOfflineShell } from '@/infrastructure/offlineShell'
import { LOCAL_OFFLINE_DAYS, offlineExpiredMessage, offlineStaleNote, viDay } from '@/application/offlineBoot'
import type { InvoiceTab } from '@/features/cart/cartLogic'

beforeEach(async () => {
  await posDb.kv.clear()
  useCodePool.setState({ pool: null, loading: false })
})

const tab = (over: Partial<InvoiceTab> = {}) => ({ exchange: undefined, loyaltyRedeem: undefined, promo: undefined, ...over }) as Pick<InvoiceTab, 'exchange' | 'loyaltyRedeem' | 'promo'>
const cash = (cashGiven: number, debt?: number): PaymentDraft => ({ mode: 'cash', cashGiven, ...(debt ? { debt } : {}) })

describe('G9a — luật bán lúc mất mạng (shop local)', () => {
  it('chỉ tiền mặt trả đủ; QR / nhiều hình thức / ghi nợ bị chặn', () => {
    expect(localOfflinePayBlock(tab(), cash(100_000), [], 0)).toBeNull()
    expect(localOfflinePayBlock(tab(), { mode: 'qr' }, [], 0)).toBe(LOCAL_OFFLINE_CASH_ONLY)
    expect(localOfflinePayBlock(tab(), { mode: 'split', parts: [{ method: 'cash', amount: 1 }] }, [], 0)).toBe(LOCAL_OFFLINE_CASH_ONLY)
    expect(localOfflinePayBlock(tab(), cash(50_000, 50_000), [], 0)).toBe(LOCAL_OFFLINE_CASH_ONLY)
    expect(localOfflinePayBlock(tab(), { mode: 'credit' }, [], 0)).toBe(LOCAL_OFFLINE_CASH_ONLY)
  })

  it('voucher / điểm, đổi hàng, ship thu hộ bị chặn với câu rõ', () => {
    expect(localOfflinePayBlock(tab(), cash(1), ['VC1'], 0)).toBe(LOCAL_OFFLINE_NO_VOUCHER)
    expect(localOfflinePayBlock(tab({ loyaltyRedeem: [{}] as never }), cash(1), [], 0)).toBe(LOCAL_OFFLINE_NO_VOUCHER)
    expect(localOfflinePayBlock(tab({ exchange: {} as never }), cash(1), [], 0)).toBe(LOCAL_OFFLINE_NO_EXCHANGE)
    expect(localOfflinePayBlock(tab(), cash(1), [], 30_000)).toBe(LOCAL_OFFLINE_SHIP)
  })

  it('số bill: chỉ số thật của dải; hết dải / mã DP → null (chặn, không in số giả)', () => {
    expect(localOfflineCode('CN02BT10001')).toBe('CN02BT10001')
    expect(localOfflineCode(undefined)).toBeNull()
    expect(localOfflineCode('DP12345678')).toBeNull()
  })

  it('trình duyệt báo mất mạng', () => {
    expect(browserOffline({ onLine: false })).toBe(true)
    expect(browserOffline({ onLine: true })).toBe(false)
    expect(browserOffline(undefined)).toBe(false)
  })
})

describe('G9a — số đã in không quay lại dải', () => {
  it('shop local: dùng số → ghi spent; website trả lại số đó khi xin dải → bỏ', async () => {
    useCodePool.setState({ pool: { branch: 'CN02', codes: ['CN02BT10001', 'CN02BT10002'], expiresAt: null } })
    await useCodePool.getState().consume('CN02BT10001', true)
    const p = useCodePool.getState().pool!
    expect(p.codes).toEqual(['CN02BT10002'])
    expect(p.spent).toEqual(['CN02BT10001'])
    // Website chưa nhận đơn gửi bù nên vẫn coi CN02BT10001 là "chưa dùng" và trả lại.
    const merged = mergePool(p, 'CN02', ['CN02BT10001', 'CN02BT10002', 'CN02BT10003'], null)
    expect(merged.codes).toEqual(['CN02BT10002', 'CN02BT10003'])
    expect(merged.spent).toEqual(['CN02BT10001'])
  })

  it('shop ketoan giữ như cũ: không ghi spent', async () => {
    useCodePool.setState({ pool: { branch: 'CN02', codes: ['CN02BT10001'], expiresAt: null } })
    await useCodePool.getState().consume('CN02BT10001', false)
    expect(useCodePool.getState().pool?.spent).toBeUndefined()
  })
})

const boot = (code = 'SHOP-A') => ({ branch: { code } }) as Bootstrap

describe('G9a — bản khởi động lưu máy nhiều ngày', () => {
  const scope = { branch: 'SHOP-A', user: 'u1', wordpress: '2:7' }

  it('daysBetween', () => {
    expect(daysBetween('2026-12-20', '2026-12-27')).toBe(7)
    expect(daysBetween('2026-12-31', '2027-01-01')).toBe(1)
    expect(daysBetween('x', '2027-01-01')).toBe(Infinity)
  })

  it('trong 7 ngày → dùng được (kèm ngày lưu); 8 ngày → tooOld; lưu "ở tương lai" → null', async () => {
    await saveBootSnapshot(scope, boot(), '2026-12-20')
    expect(await readBootSnapshot(scope, '2026-12-20', LOCAL_OFFLINE_DAYS)).toMatchObject({ day: '2026-12-20', ageDays: 0 })
    expect(await readBootSnapshot(scope, '2026-12-27', LOCAL_OFFLINE_DAYS)).toMatchObject({ day: '2026-12-20', ageDays: 7 })
    expect(await readBootSnapshot(scope, '2026-12-28', LOCAL_OFFLINE_DAYS)).toEqual({ tooOld: '2026-12-20' })
    expect(await readBootSnapshot(scope, '2026-12-19', LOCAL_OFFLINE_DAYS)).toBeNull()
  })

  it('đường cũ (ketoan) không đổi: chỉ bản cùng ngày', async () => {
    await saveBootSnapshot(scope, boot(), '2026-12-20')
    expect(await loadBootSnapshot(scope, '2026-12-20')).toEqual(boot())
    expect(await loadBootSnapshot(scope, '2026-12-21')).toBeNull()
    expect(await readBootSnapshot(scope, '2026-12-21', 0)).toBeNull()
  })

  it('kế toán không đăng nhập được (user null): chỉ lưu khi shellOnly (shop local), theo khoá vỏ WP', async () => {
    const shell = { ...scope, user: null }
    await saveBootSnapshot(shell, boot(), '2026-12-20')
    expect(await readBootSnapshot(shell, '2026-12-20', 7)).toBeNull()
    await saveBootSnapshot(shell, boot(), '2026-12-20', true)
    expect(await readBootSnapshot(shell, '2026-12-22', 7)).toMatchObject({ ageDays: 2 })
    // Bản khác cửa hàng không lưu.
    await saveBootSnapshot({ ...shell, branch: 'SHOP-B' }, boot('SHOP-A'), '2026-12-20', true)
    expect(await readBootSnapshot({ ...shell, branch: 'SHOP-B' }, '2026-12-20', 7)).toBeNull()
  })

  it('câu báo', () => {
    expect(viDay('2026-12-20')).toBe('20/12/2026')
    expect(offlineStaleNote('2026-12-20')).toContain('dữ liệu cũ từ 20/12/2026')
    expect(offlineExpiredMessage('2026-12-20')).toContain('cũ hơn 7 ngày')
  })
})

const cust = (id: string, name: string, phone: string) => ({ id, name, phone }) as Customer

describe('G9a — khách quen nhớ trên máy', () => {
  it('gộp: mới lên đầu, bỏ trùng, giữ tối đa FREQUENT_KEEP', () => {
    const old = [cust('1', 'An', '0901'), cust('2', 'Bình', '0902')]
    expect(mergeFrequent(old, [cust('2', 'Bình', '0902')]).map((c) => c.id)).toEqual(['2', '1'])
    const many = Array.from({ length: FREQUENT_KEEP + 5 }, (_, i) => cust(String(i), 'K', String(i)))
    expect(mergeFrequent([], many)).toHaveLength(FREQUENT_KEEP)
  })

  it('tìm theo SĐT (dãy số) hoặc tên (không dấu)', () => {
    const list = [cust('1', 'Nguyễn Văn Đức', '0912 345 678'), cust('2', 'Trần Bình', '0987654321')]
    expect(searchFrequent(list, '345').map((c) => c.id)).toEqual(['1'])
    expect(searchFrequent(list, 'duc').map((c) => c.id)).toEqual(['1'])
    expect(searchFrequent(list, 'BÌNH').map((c) => c.id)).toEqual(['2'])
    expect(searchFrequent(list, '')).toEqual([])
  })

  it('nhớ theo cửa hàng, tìm lại được', async () => {
    await rememberCustomers('["2","SHOP-A"]', [cust('1', 'An', '0901111222')])
    expect((await findFrequent('["2","SHOP-A"]', '0901')).map((c) => c.id)).toEqual(['1'])
    expect(await findFrequent('["2","SHOP-B"]', '0901')).toEqual([])
    expect(await findFrequent(null, '0901')).toEqual([])
  })
})

describe('G9a — service worker giữ vỏ', () => {
  const local = { basename: '/pos', sourceMode: 'local' as const, offlineWorker: '/pos/offline-sw.js', offlineAssets: ['/d/assets/a.js'] }

  function fakes(scripts: string[] = []) {
    const post = vi.fn()
    const regs = scripts.map((s) => ({ active: { scriptURL: s }, unregister: vi.fn(async () => true) }))
    const sw = { register: vi.fn(async () => ({})), getRegistrations: vi.fn(async () => regs), ready: Promise.resolve({ active: { postMessage: post } }) }
    const cacheApi = { keys: vi.fn(async () => [OFFLINE_CACHE_PREFIX + 'shell-v1', 'other']), delete: vi.fn(async () => true) }
    return { sw, cacheApi, post, regs }
  }

  it('chỉ shop local + bản không MSW', () => {
    expect(wantsOfflineShell(local, false)).toBe(true)
    expect(wantsOfflineShell(local, true)).toBe(false)
    expect(wantsOfflineShell({ ...local, sourceMode: 'ketoan' }, false)).toBe(false)
    expect(wantsOfflineShell({ sourceMode: 'local' }, false)).toBe(false)
    expect(wantsOfflineShell({ sourceMode: 'local', offlineWorker: '/pos/evil.js' }, false)).toBe(false)
  })

  it('shop local: đăng ký phạm vi /pos/ và gửi danh sách tệp tải sẵn', async () => {
    const f = fakes()
    expect(await syncOfflineShell(local, false, f.sw as never, f.cacheApi as never)).toBe('registered')
    expect(f.sw.register).toHaveBeenCalledWith('/pos/offline-sw.js', { scope: '/pos/' })
    expect(f.post).toHaveBeenCalledWith({ type: 'precache', assets: ['/d/assets/a.js'] })
  })

  it('shop ketoan: không đăng ký; gỡ đúng service worker giữ vỏ còn sót + xoá bộ nhớ đệm của nó', async () => {
    const f = fakes(['http://x/pos/offline-sw.js', 'http://x/pos/mockServiceWorker.js'])
    expect(await syncOfflineShell({ basename: '/pos', sourceMode: 'ketoan' }, false, f.sw as never, f.cacheApi as never)).toBe('removed')
    expect(f.sw.register).not.toHaveBeenCalled()
    expect(f.regs[0]!.unregister).toHaveBeenCalledOnce()
    expect(f.regs[1]!.unregister).not.toHaveBeenCalled()
    expect(f.cacheApi.delete).toHaveBeenCalledExactlyOnceWith(OFFLINE_CACHE_PREFIX + 'shell-v1')
  })

  it('không có service worker / trình duyệt chặn → bỏ qua, không lỗi', async () => {
    expect(await syncOfflineShell(local, false, undefined)).toBe('skipped')
    const f = fakes()
    f.sw.register.mockRejectedValueOnce(new Error('SecurityError'))
    expect(await syncOfflineShell(local, false, f.sw as never, f.cacheApi as never)).toBe('skipped')
  })
})

// [2026-12-31 Võ Hoàng] diễn tập kế toán thật: hộp "Đã chốt đơn" lúc bán mất mạng ở shop local không được nói "đã lưu ở WP" (đóng góp)
describe('câu chốt đơn mất mạng theo nguồn', () => {
  it('shop local: lưu trên máy, gửi website khi có mạng — không nói đã lưu ở WP / gửi kế toán', () => {
    const t = bannerTexts(true).done
    expect(t).toBe('Bán mất mạng: đơn đã lưu trên máy (chưa lên website), sẽ tự gửi lên website khi có mạng lại.')
    expect(t).not.toMatch(/ở WP|kế toán/)
  })
  it('shop ketoan (dự phòng): giữ câu cũ — đơn lưu trên máy và ở WP, gửi kế toán', () => {
    expect(bannerTexts(false).done).toBe('Chế độ dự phòng: đơn đã lưu trên máy và ở WP, sẽ tự gửi lên kế toán khi kết nối lại.')
  })
})
