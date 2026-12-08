// [2026-12-04 04:56 PM Võ Hoàng] Tạo phiếu xuất điều chỉnh: cột Tồn của ô tìm = tồn kho bán như màn bán (/pos/stock), không phải tồn đúng mã kho
// của BH06 (lệch 164 / 170 khi chi nhánh còn dòng thẻ kho cũ không ghi kho) (đóng góp)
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
const { xdcProducts, xdcCreate } = await import('./xdcKetoan')
const { localBusinessDate } = await import('@/features/checkout/checkout')

const catalog = [{ sku: '100021001', name: 'Biomil Plus 1 400g', unitName: 'Hộp', price: 300000, barcode: '893' }]
const danhMuc = { defaultReason: 'XDC', excludedReasons: [], purposeOfReason: {}, defaultWarehouse: 'CN02-K1' }
// BH06 chỉ cộng đúng mã kho CN02-K1 (164); màn bán cộng cả dòng không ghi kho (164 + 6 = 170).
const hang = { items: [{ sku: '100021001', name: 'Biomil Plus 1 400g', active: true, baseUnit: 'Hộp', units: [{ unit: 'Hộp', ratio: 1 }, { unit: 'Thùng', ratio: 24 }], stock: 164 }] }

beforeEach(() => {
  calls.length = 0
  useSession.setState({ branchCode: 'CN02' } as never)
})

describe('xuất điều chỉnh — tồn ô tìm hàng', () => {
  it('tồn = tồn kho bán của màn bán (/pos/stock, 170), không phải tồn BH06 (164)', async () => {
    let saleFails = false
    reply = (path) => {
      if (path === '/pos/catalog/search') return catalog
      if (path === '/xuat-dieu-chinh/danh-muc') return danhMuc
      if (path === '/xuat-dieu-chinh/hang') return hang
      if (path === '/pos/stock') {
        if (saleFails) throw new Error('403')
        return [{ sku: '100021001', available: 170, held: 0 }]
      }
      throw new Error(`không mong gọi ${path}`)
    }
    const r = await xdcProducts('100021001')
    expect(r.rows).toEqual([{ sku: '100021001', name: 'Biomil Plus 1 400g', unit: 'Hộp', qty: 170,
      units: [{ unit: 'Hộp', ratio: 1, is_default: 1 }, { unit: 'Thùng', ratio: 24, is_default: 0 }] }])
    // Tồn của chính shop (không truyền chi nhánh khác), cùng mã hàng đã tìm
    expect(calls.find((c) => c.path === '/pos/stock')?.opts).toMatchObject({ query: { skus: '100021001' } })
    expect(calls.find((c) => c.path === '/xuat-dieu-chinh/hang')?.opts).toMatchObject({ query: { branchCode: 'CN02', warehouseCode: 'CN02-K1' } })

    // Không đọc được tồn màn bán → giữ tồn BH06 như trước (không chặn tìm hàng)
    saleFails = true
    expect((await xdcProducts('100021001')).rows[0]?.qty).toBe(164)
  })
})

// [2026-12-08 Võ Hoàng] Lưu phiếu phải gửi ngày phiếu (BH06 bắt buộc docDate, thu ngân chỉ lập ngày hôm nay) — thiếu thì
// "Phiếu chưa lưu được: Chưa nhập ngày phiếu" (đóng góp)
describe('xuất điều chỉnh — lưu phiếu', () => {
  it('gửi docDate = ngày bán của máy, kho mặc định, lý do, dòng hàng', async () => {
    reply = (path) => {
      if (path === '/xuat-dieu-chinh/danh-muc') return danhMuc
      if (path === '/xuat-dieu-chinh/phieu') return { id: 'p1', docNo: 'XDC-CN02-2612-0001' }
      return {}
    }
    const r = await xdcCreate({ reason_key: 'XDC', note: 'hỏng', items: [{ sku: '100021001', unit: 'Hộp', quantity: 2 }] } as never)
    const post = calls.find((c) => c.path === '/xuat-dieu-chinh/phieu')
    const body = post?.opts.body as Record<string, unknown>
    expect(post?.opts.method).toBe('POST')
    expect(body.docDate).toBe(localBusinessDate())
    expect(body.docDate).toMatch(/^\d{4}-\d{2}-\d{2}$/)
    expect(body).toMatchObject({ mode: 'post', branchCode: 'CN02', warehouseCode: 'CN02-K1', reasonCode: 'XDC', priced: false })
    expect(r.po_code).toBe('XDC-CN02-2612-0001')
  })
})
