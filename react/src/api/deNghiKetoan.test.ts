// [2026-11-28 Võ Hoàng] NT-BH-056: đề nghị điều chuyển của máy bán ở KHO04 kế toán — đổi khuôn kế toán sang khuôn màn cũ (đóng góp)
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
vi.mock('@/features/checkout/checkout', () => ({ localBusinessDate: () => '2026-11-28' }))

const { useSession } = await import('@/api/session')
const { deNghiReady, dnDetail, dnList, dnOptions, dnProducts, dnSave } = await import('./deNghiKetoan')

const phieu = (over: Record<string, unknown> = {}) => ({
  id: '7', docNo: 'DNDC-CH02-2611-0001', docDate: '2026-11-28', branchCode: 'CH02', warehouseCode: 'CH02-K1', toBranchCode: 'CN01', toBranchName: 'Chi nhánh 01',
  partner: null, reasonCode: null, staffName: 'Thu ngân', note: 'Trả hàng', status: 'pending', statusLabel: 'Chờ duyệt', version: 3, transfer: null,
  createdByName: 'Thu ngân', createdAt: '2026-11-28T03:00:00Z', totalItems: 1, totalQty: 4,
  lines: [{ lineKey: 'L1', sku: 'SUA01', name: 'Sữa 01', unit: 'Hộp', qty: 4, stock: 10, unitPrice: 12000, note: '', lotNo: 'L01', expDate: '2027-06-30' }],
  ...over,
})

beforeEach(() => {
  calls.length = 0
  useSession.setState({ branchCode: 'CH02', branches: [{ code: 'CH02', name: 'Cửa hàng 02' }], user: { id: 'u1', name: 'Thu ngân', roles: [] } } as never)
})

describe('NT-BH-056 — đề nghị điều chuyển ở kế toán', () => {
  it('danh mục: chi nhánh nhận (cha đầu, srid = mã), kho xuất, nhân viên', async () => {
    reply = () => ({ branchCode: 'CH02', branchName: 'Cửa hàng 02', warehouseCode: 'CH02-K1', receiveBranches: [{ code: 'CN01', name: 'Chi nhánh 01', isParent: true }, { code: 'CH03', name: 'Cửa hàng 03', isParent: false }] })
    expect(deNghiReady()).toBe(true)
    const o = await dnOptions()
    expect(calls[0]).toMatchObject({ path: '/de-nghi-dieu-chuyen/danh-muc', opts: { query: { branchCode: 'CH02' } } })
    expect(o.branches).toEqual([{ srid: 'CN01', code: 'CN01', name: 'Chi nhánh 01', is_parent: true }, { srid: 'CH03', code: 'CH03', name: 'Cửa hàng 03', is_parent: false }])
    expect(o).toMatchObject({ source_branch: 'CH02', source_kho: 'CH02-K1', nv_name: 'Thu ngân', stock_source: 'ketoan' })
  })

  it('tìm hàng: tồn ở kế toán, bỏ mã ngừng; không có giá vốn', async () => {
    reply = (path) => (path === '/pos/catalog/search'
      ? [{ sku: 'SUA01', name: 'Sữa', unitName: 'Hộp', price: 12000, barcode: '893', units: [{ unit: 'Hộp', ratio: 1, price: 12000, isDefault: true }, { unit: 'Lốc_4', ratio: 4, price: null, isDefault: false }] }, { sku: 'NGUNG', name: 'Ngừng', unitName: 'Cái', price: 1, barcode: '' }]
      : { items: [{ sku: 'SUA01', name: 'Sữa 01', unit: 'Hộp', active: true, stock: 10 }, { sku: 'NGUNG', name: 'Ngừng', unit: 'Cái', active: false, stock: 5 }] })
    const rows = await dnProducts('sua')
    expect(calls[1]).toMatchObject({ path: '/de-nghi-dieu-chuyen/hang', opts: { query: { branchCode: 'CH02', skus: 'SUA01,NGUNG' } } })
    // [2026-12-03 Võ Hoàng] kèm ĐVT quy đổi của danh mục máy bán (chọn ĐVT trên dòng như bảng bán) (đóng góp)
    expect(rows).toEqual([{
      sku: 'SUA01', barcode_main: '893', name: 'Sữa 01', unit: 'Hộp', unit_price: 12000, qty: 10,
      units: [{ unit: 'Hộp', ratio: 1, price: 12000 }, { unit: 'Lốc_4', ratio: 4, price: null }],
    }])
    expect(JSON.stringify(rows)).not.toMatch(/cost|giaVon/i)
  })

  it('danh sách: cả hai phía của shop, lọc cột + trang ở máy; sửa được = chờ duyệt, shop mình, lập hôm nay', async () => {
    reply = () => ({ items: [phieu(), phieu({ id: '8', docNo: 'DNDC-CH02-2611-0002', docDate: '2026-11-27' }), phieu({ id: '9', docNo: 'DNDC-CH03-2611-0001', branchCode: 'CH03', toBranchCode: 'CH02', toBranchName: 'Cửa hàng 02', status: 'converted', transfer: { id: '5', docNo: 'CK0005' } })] })
    const l = await dnList({ page: 1, created_from: '2026-11-01', created_to: '2026-11-28', status: '' })
    expect(calls[0]).toMatchObject({ path: '/de-nghi-dieu-chuyen/phieu', opts: { query: { branchCodes: 'CH02', side: 'both', from: '2026-11-01', to: '2026-11-28' } } })
    expect(l.rows.map((r) => [r.po_id, r.status, r.editable])).toEqual([[7, 'pending', true], [8, 'pending', false], [9, 'converted', false]])
    expect(l.pagination).toMatchObject({ total: 3, total_pages: 1 })
    const f = await dnList({ page: 1, created_from: '', created_to: '', status: '', code: '0002' })
    expect(f.rows.map((r) => r.po_id)).toEqual([8])
  })

  // [2026-12-04 04:56 PM Võ Hoàng] Chi tiết không mang tồn shop gửi (l.stock) — shop nhận mở phiếu không thấy tồn shop khác (đóng góp)
  it('chi tiết: dòng mang lô, hạn dùng; KHÔNG mang tồn lúc lập (tồn shop gửi)', async () => {
    reply = () => phieu()
    const d = await dnDetail(7)
    expect(calls[0]).toMatchObject({ path: '/de-nghi-dieu-chuyen/phieu/7', opts: { query: { branchCode: 'CH02' } } })
    expect(d.header).toMatchObject({ po_code: 'DNDC-CH02-2611-0001', editable: true, htsoft_branch_to_code: 'CN01' })
    expect(d.items[0]).toMatchObject({ product_sku: 'SUA01', quantity: 4, lot_no: 'L01', exp_date: '2027-06-30' })
    expect(d.items[0]).not.toHaveProperty('current_stock')
    // shop nhận (CN01) mở đề nghị của CH02: cũng không có tồn
    reply = () => phieu({ branchCode: 'CN01', toBranchCode: 'CH02' })
    expect((await dnDetail(7)).items.every((it) => !('current_stock' in it))).toBe(true)
  })

  it('lưu: tạo nguồn pos; sửa gửi kèm phiên bản hiện tại; khoá chống gửi lặp', async () => {
    reply = (_path, opts) => (opts.method === 'POST' ? phieu({ id: '7' }) : phieu())
    const body = { htsoft_srid_to: 'CN01', htsoft_branch_to_code: 'CN01', htsoft_branch_to_name: 'Chi nhánh 01', htsoft_reason_code: 'XCKho', note: 'Trả hàng',
      items: [{ sku: 'SUA01', name: 'Sữa 01', unit: 'Hộp', unit_price: 12000, amount: 48000, quantity: 4, note: '', lot_no: '', exp_date: '30/06/2027' }] }
    const c = await dnSave(0, body)
    expect(c).toMatchObject({ po_id: 7, po_code: 'DNDC-CH02-2611-0001' })
    expect(calls[0]!.opts).toMatchObject({ method: 'POST', body: { branchCode: 'CH02', toBranchCode: 'CN01', source: 'pos', staffName: 'Thu ngân', lines: [{ sku: 'SUA01', qty: 4, expDate: '30/06/2027' }] } })
    expect(calls[0]!.opts.idempotencyKey).toBeTruthy()
    expect((calls[0]!.opts.body as Record<string, unknown>).id).toBeUndefined()
    calls.length = 0
    await dnSave(7, body)
    expect(calls.map((x) => x.path)).toEqual(['/de-nghi-dieu-chuyen/phieu/7', '/de-nghi-dieu-chuyen/phieu'])
    expect(calls[1]!.opts.body).toMatchObject({ id: '7', version: 3 })
  })
})
