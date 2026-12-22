import 'fake-indexeddb/auto'
import { beforeEach, describe, expect, it } from 'vitest'
import { posDb } from '@/infrastructure/posDb'
import { POOL_LOW, POOL_SIZE, livePool, mergePool, needMore, useCodePool } from './codePool'
import { loadBootSnapshot, saveBootSnapshot } from '@/infrastructure/bootSnapshot'
import type { Bootstrap } from '@/api/types'

// [2026-12-01 02:15 PM Võ Hoàng] NT-BH-077 (L4 dải số thật, L1 thông tin ca bán lưu máy) (đóng góp)

const codes = (from: number, n: number) => Array.from({ length: n }, (_, i) => `CN02BT${from + i}`)

beforeEach(async () => {
  await posDb.kv.clear()
  useCodePool.setState({ pool: null, loading: false })
})

describe('NT-BH-077 L4 — dải số phiếu thật giữ trên máy', () => {
  it('xin thêm khi còn dưới 20 số, cho đủ 50', () => {
    expect(needMore(null)).toBe(POOL_SIZE)
    expect(needMore({ branch: 'CN02', codes: codes(10100, POOL_LOW), expiresAt: null })).toBe(0)
    expect(needMore({ branch: 'CN02', codes: codes(10100, POOL_LOW - 1), expiresAt: null })).toBe(POOL_SIZE - POOL_LOW + 1)
  })

  it('gộp dải mới (bỏ trùng, giữ thứ tự), dải khác cửa hàng thì thay; dải hết hạn thì bỏ', () => {
    const p = mergePool({ branch: 'CN02', codes: codes(10100, 2), expiresAt: '2026-12-31T17:00:00.000Z' }, 'CN02', ['CN02BT10101', 'CN02BT10102'], '2027-01-31T17:00:00.000Z')
    expect(p.codes).toEqual(['CN02BT10100', 'CN02BT10101', 'CN02BT10102'])
    expect(p.expiresAt).toBe('2026-12-31T17:00:00.000Z')
    expect(mergePool(p, 'CN03', ['CN03BT10000'], null).codes).toEqual(['CN03BT10000'])
    expect(livePool(p, Date.parse('2027-01-01T00:00:00Z'))?.codes).toEqual([])
  })

  it('lấy số đầu dải; dùng xong bỏ khỏi dải và lưu IndexedDB (tải lại trang vẫn còn phần chưa dùng)', async () => {
    useCodePool.setState({ pool: { branch: 'CN02', codes: codes(10100, 3), expiresAt: null } })
    expect(useCodePool.getState().peek()).toBe('CN02BT10100')
    await useCodePool.getState().consume('CN02BT10100')
    await useCodePool.getState().consume('DPKHONGCO')
    useCodePool.setState({ pool: null })
    await useCodePool.getState().load('CN02')
    expect(useCodePool.getState().pool?.codes).toEqual(['CN02BT10101', 'CN02BT10102'])
  })
})

describe('NT-BH-077 L1 — thông tin ca bán lưu máy', () => {
  const boot = { branch: { code: 'CN02', name: 'Shop 2' }, openShift: { id: 's1' } } as unknown as Bootstrap
  const scope = { branch: 'CN02', user: 'operator-a', wordpress: '2:5' }

  it('restores the same WordPress operator after reload and isolates branches, users and sites', async () => {
    await saveBootSnapshot(scope, boot, '2026-12-01')
    expect(await loadBootSnapshot(scope, '2026-12-01')).toEqual(boot)
    expect(await loadBootSnapshot({ ...scope, user: null }, '2026-12-01')).toEqual(boot)
    expect(await loadBootSnapshot({ ...scope, branch: 'cn02' }, '2026-12-01')).toEqual(boot)
    expect(await loadBootSnapshot({ ...scope, user: 'operator-b' }, '2026-12-01')).toBeNull()
    expect(await loadBootSnapshot({ ...scope, branch: 'CN03' }, '2026-12-01')).toBeNull()
    expect(await loadBootSnapshot({ ...scope, user: null, wordpress: '3:5' }, '2026-12-01')).toBeNull()
    expect(await loadBootSnapshot({ ...scope, user: null, wordpress: '2:6' }, '2026-12-01')).toBeNull()
    expect(await loadBootSnapshot(scope, '2026-12-02')).toBeNull()
  })

  it('rejects ownerless snapshots and responses from another branch', async () => {
    await saveBootSnapshot({ ...scope, branch: 'CN03' }, boot, '2026-12-01')
    expect(await loadBootSnapshot({ ...scope, branch: 'CN03' }, '2026-12-01')).toBeNull()
    await saveBootSnapshot({ ...scope, user: null, wordpress: null }, boot, '2026-12-01')
    expect(await loadBootSnapshot({ ...scope, user: null, wordpress: null }, '2026-12-01')).toBeNull()
  })
})
