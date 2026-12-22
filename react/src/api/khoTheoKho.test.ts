// [2026-12-17 Võ Hoàng] Tồn / sổ kho tách theo kho của cửa hàng (chốt 17/12, cách A) — số "Kho bán" khớp màn bán (đóng góp)
import { beforeEach, describe, expect, it, vi } from 'vitest'

const calls: { path: string; opts: Record<string, unknown> }[] = []
let reply: (path: string, opts: Record<string, unknown>) => unknown = () => ({})

vi.mock('@/api/client', () => ({
  KETOAN_MODULE: true,
  CORE_BASE: '/core',
  request: vi.fn(async (path: string, opts: Record<string, unknown> = {}) => {
    calls.push({ path, opts })
    return { data: reply(path, opts), replayed: false }
  }),
}))

const { useSession } = await import('@/api/session')
const { mh24ByWarehouse, sortBySkuKho, warehouseKind } = await import('./khoTheoKho')
const { ketoanLedger } = await import('./soKhoKetoan')
const { buildStockRows, ketoanCardByWarehouse } = await import('./khoKetoan')

const KHO = [
  { code: 'CN02-KKM', name: 'Kho khuyến mại CN02', branchCode: 'CN02', isDefault: false, isPromo: true, isActive: true },
  { code: 'CN02-K1', name: 'Kho bán CN02', branchCode: 'CN02', isDefault: true, isPromo: false, isActive: true },
]
const row = (sku: string, close: number, open = 0) => ({
  sku, name: `Hàng ${sku}`, unit: 'Hộp', openQty: open, inQty: 0, inReturnQty: 0, inTransferQty: 0, outTransferQty: 0, saleQty: 0, returnQty: 0,
  outAdjustQty: 0, adjustQty: 0, otherQty: 0, closeQty: close,
})
const query = (i: number) => calls[i]!.opts.query as Record<string, string>

beforeEach(() => {
  calls.length = 0
  useSession.setState({ branchCode: 'CN02' } as never)
  reply = (path, opts) => {
    if (path === '/warehouses') return KHO
    const wh = (opts.query as Record<string, string>).warehouseCodes
    if (wh === 'CN02-K1') return { from: 'x', to: 'y', rows: [row('A', 12, 10), row('B', 5)] }
    if (wh === 'CN02-KKM') return { from: 'x', to: 'y', rows: [row('A', 3, 1)] }
    return { from: 'x', to: 'y', rows: [row('A', 15), row('B', 5)] }
  }
})

describe('tách sổ kho theo kho của cửa hàng', () => {
  it('đọc danh sách kho rồi MH24 từng kho (kho bán trước), dòng mang mã kho', async () => {
    const r = await mh24ByWarehouse({ from: '2026-12-17', to: '2026-12-17' })
    expect(calls[0]!.path).toBe('/warehouses')
    expect(query(0)).toEqual({ branchCodes: 'CN02' })
    expect(r!.warehouses.map((w) => w.code)).toEqual(['CN02-K1', 'CN02-KKM'])
    expect(calls.slice(1).map((c) => (c.opts.query as Record<string, string>).warehouseCodes)).toEqual(['CN02-K1', 'CN02-KKM'])
    expect(r!.rows.map((x) => [x.sku, x.kho, x.closeQty])).toEqual([['A', 'CN02-K1', 12], ['B', 'CN02-K1', 5], ['A', 'CN02-KKM', 3]])
  })

  it('Sổ kho theo mặt hàng: mỗi mã × kho một dòng, có tên kho; tổng các kho = số cả chi nhánh cũ', async () => {
    const rep = await ketoanLedger({ from: '2026-12-17', to: '2026-12-17' })
    const a = sortBySkuKho(rep.rows, rep.khos).filter((x) => x.sku === 'A')
    expect(a.map((x) => [x.kho, x.kho_ten, x.ton_cuoi])).toEqual([['CN02-K1', 'Kho bán', 12], ['CN02-KKM', 'Kho khuyến mại', 3]])
    expect(a.reduce((s, x) => s + Number(x.ton_cuoi), 0)).toBe(15)
  })

  it('không đọc được danh sách kho → đọc cả chi nhánh như trước, không cột kho', async () => {
    reply = (path) => {
      if (path === '/warehouses') throw new Error('403')
      return { from: 'x', to: 'y', rows: [row('A', 15)] }
    }
    const rep = await ketoanLedger({ from: '2026-12-17', to: '2026-12-17' })
    expect(rep.khos).toBeUndefined()
    expect(rep.rows).toEqual([expect.objectContaining({ sku: 'A', ton_cuoi: 15 })])
    expect(rep.rows[0]!.kho).toBeUndefined()
    expect(query(calls.length - 1).warehouseCodes).toBeUndefined()
  })

  it('Thẻ kho: tồn đầu / cuối kỳ của một mã theo từng kho (kho không có dòng = 0)', async () => {
    const r = await ketoanCardByWarehouse({ sku: 'B', from: '2026-12-01', to: '2026-12-17' })
    expect(query(1).search).toBe('B')
    expect(r!.rows).toEqual([
      { kho: 'CN02-K1', ten: 'Kho bán CN02', ton_dau: 0, ton_cuoi: 5 },
      { kho: 'CN02-KKM', ten: 'Kho khuyến mại CN02', ton_dau: 0, ton_cuoi: 0 },
    ])
  })

  it('Báo cáo tồn kho: tồn max / SL cần nhập chỉ gắn dòng kho bán', () => {
    const rows = buildStockRows(
      [{ ...row('A', 12), kho: 'CN02-K1' }, { ...row('A', 3), kho: 'CN02-KKM' }],
      [],
      [{ sku: 'A', currentMax: 20 } as never],
      [],
      'CN02-K1',
    )
    expect(rows.map((x) => [x.kho, x.qty, x.max, x.need])).toEqual([['CN02-K1', 12, 20, 8], ['CN02-KKM', 3, null, null]])
  })

  it('tên kho: kho bán / kho khuyến mại / tên kho khác', () => {
    expect(warehouseKind({ code: 'K1', name: 'X', isDefault: true, isPromo: false, isActive: true })).toBe('Kho bán')
    expect(warehouseKind({ code: 'KM', name: 'X', isDefault: false, isPromo: true, isActive: true })).toBe('Kho khuyến mại')
    expect(warehouseKind({ code: 'KTL', name: 'Kho hàng lỗi', isDefault: false, isPromo: false, isActive: true })).toBe('Kho hàng lỗi')
  })
})
