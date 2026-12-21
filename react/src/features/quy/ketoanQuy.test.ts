// [2026-11-28 Võ Hoàng] NT-BH-054: quỹ két, phiếu chuyển tiền, phiếu xuất điều chỉnh đọc / ghi kế toán — đổi khuôn kế toán sang khuôn màn (đóng góp)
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
vi.mock('@/core/businessDate', () => ({ localBusinessDate: () => '2026-10-07' }))

const { useSession } = await import('@/api/session')
const { ketoanCashFund, ketoanSaveTransfer, ketoanTransferForm, quyReady } = await import('./ketoanQuy')
const { xdcCreate, xdcList } = await import('@/api/xdcKetoan')

beforeEach(() => {
  calls.length = 0
  useSession.setState({ branchCode: 'CN01', branches: [{ code: 'CN01', name: 'Cửa hàng 01' }] } as never)
})

describe('quỹ két đọc sổ cái kế toán', () => {
  it('đổi sổ kế toán sang sổ màn: bỏ ngày không phát sinh, mới nhất trước, chuyển tiền vào phiếu chuyển quỹ', async () => {
    reply = () => ({
      branchCode: 'CN01', from: '2026-10-01', to: '2026-10-07', opening: 200000, balance: 250000,
      book: [
        { date: '2026-10-04', opening: 200000, cashSale: 0, cashRefund: 0, transferOut: 0, transferIn: 0, otherIn: 0, otherOut: 0, closing: 200000 },
        { date: '2026-10-05', opening: 200000, cashSale: 200000, cashRefund: 0, transferOut: 0, transferIn: 0, otherIn: 0, otherOut: 0, closing: 400000 },
        { date: '2026-10-07', opening: 350000, cashSale: 0, cashRefund: 0, transferOut: 100000, transferIn: 0, otherIn: 0, otherOut: 0, closing: 250000 },
      ],
      entries: [{ id: 'e1', docType: 'cash_transfer', typeLabel: 'Chuyển tiền', docNo: 'CT0001', docDate: '2026-10-07', thu: 0, chi: 100000, description: 'Nộp tiền', counterparty: '' }],
    })
    expect(quyReady()).toBe(true)
    const s = await ketoanCashFund({ from: '2026-10-01', to: '2026-10-07' })
    expect(calls[0]).toMatchObject({ path: '/cash-fund', opts: { base: '/core', query: { branchCode: 'CN01', from: '2026-10-01', to: '2026-10-07' } } })
    expect(s.balance).toBe(250000)
    expect(s.book.map((b) => b.date)).toEqual(['2026-10-07', '2026-10-05'])
    expect(s.book[0]).toMatchObject({ deposit: 100000, closing: 250000 })
    expect(s.vouchers).toEqual([expect.objectContaining({ code: 'CT0001', amount: 100000 })])
    expect(s.entries).toEqual([])
    expect(s.summary).toMatchObject({ cash_sale_range: 200000, deposit_range: 100000 })
    expect(s.status.tone).toBe('good')
  })

  it('khoảng rỗng → 30 ngày tới hôm nay', async () => {
    reply = () => ({ branchCode: 'CN01', from: '', to: '', opening: 0, balance: 0, book: [], entries: [] })
    await ketoanCashFund({ from: '', to: '' })
    expect(calls[0]!.opts.query).toMatchObject({ from: '2026-09-08', to: '2026-10-07' })
  })
})

describe('phiếu chuyển tiền là chứng từ cash_transfer của kế toán', () => {
  it('loads a cash transfer from accounting by its UUID', async () => {
    const id = '4e2ea75f-f614-4a24-a476-d9705330d391'
    reply = path => path === '/documents/' + id ? {
      docDate: '2026-10-07T08:00:00Z', docNo: 'CT0001',
      payload: { branchCode: 'CN01', toBranchCode: 'CN02', totals: { total: 3500000 } },
    } : []
    const form = await ketoanTransferForm(id)
    expect(calls.at(-1)).toMatchObject({ path: '/documents/' + id })
    expect(form).toMatchObject({
      edit_ct_id: id, edit_denied: false,
      form: { amount: 3500000, from_code: 'CN01', to_code: 'CN02', code_preview: 'CT0001' },
    })
  })

  it('lưu mới: trạng thái đã gửi, TM → ngân hàng khi chọn ngân hàng nhận, ca ghi vào diễn giải', async () => {
    reply = () => ({ docKey: 'x', status: 'posted' })
    const r = await ketoanSaveTransfer({
      from_code: 'CN01', to_code: 'CN01', from_bank_id: '', to_bank_id: 'VCB01', reason_code: 'CHI1', recv_reason_code: '', amount: '1500000',
      transfer_date: '2026-10-07', shift: 'Ca 1', description: 'Nộp tiền doanh số',
    })
    const body = calls.at(-1)!.opts.body as Record<string, unknown>
    expect(calls.at(-1)).toMatchObject({ path: '/documents', opts: { base: '/core', method: 'POST' } })
    expect(body).toMatchObject({
      docType: 'cash_transfer', version: 1, branchCode: 'CN01', toBranchCode: 'CN01', fromMethodCode: 'TM', toMethodCode: 'CK', toBankCode: 'VCB01',
      reasonCode: 'CHI1', status: 'sent', totals: { total: 1500000 }, description: 'Nộp tiền doanh số (Ca 1)', docDate: '2026-10-07',
    })
    expect(body).not.toHaveProperty('fromBankCode')
    expect(r.ok).toBe(true)
  })

  it('kế toán từ chối → báo lỗi', async () => {
    reply = () => ({ docKey: 'x', status: 'error', error: { code: 'X', message: 'Thiếu lý do chi' } })
    await expect(ketoanSaveTransfer({ from_code: 'CN01', to_code: 'CN02', amount: '1000' })).rejects.toThrow('Thiếu lý do chi')
  })
})

describe('phiếu xuất điều chỉnh là phiếu BH06 của kế toán', () => {
  const phieu = (n: number, reason = 'XSD1') => ({
    id: `id-${n}`, docNo: `XDC${n}`, docDate: '2026-10-07', reasonCode: reason, status: 'posted', description: '', warehouseCode: 'CN01-K1',
    createdAt: '2026-10-07T03:00:00Z', createdByName: 'An', lines: [{ sku: 'SUA01', name: 'Sữa', unit: 'Hộp', unitQty: 2, qty: 2, baseUnit: 'Hộp' }],
  })
  beforeEach(() => {
    reply = (path) => {
      if (path === '/xuat-dieu-chinh/phieu') return { items: Array.from({ length: 60 }, (_, i) => phieu(i + 1, i % 2 ? 'XHH01' : 'XSD1')) }
      if (path === '/xuat-dieu-chinh/danh-muc') return { defaultReason: 'XSD1', excludedReasons: ['XBA', 'XNB*'], purposeOfReason: { XSD1: 'DUNG-BH', XHH01: 'HUY' }, defaultWarehouse: 'CN01-K1' }
      if (path === '/posting/reasons') return [
        { code: 'XSD1', name: 'Xuất dùng bán hàng', kind: 'out' }, { code: 'XHH01', name: 'Huỷ hàng hỏng', kind: 'out' },
        { code: 'XBA', name: 'Bán', kind: 'out' }, { code: 'XNB2', name: 'Nội bộ', kind: 'out' }, { code: 'TT1', name: 'Thu', kind: 'receipt' },
      ]
      if (path === '/xuat-dieu-chinh/phieu' ) return {}
      return { id: 'new', docNo: 'XDC99', lines: [] }
    }
  })

  it('danh sách của chi nhánh shop, lọc theo lý do, chia trang 50', async () => {
    const all = await xdcList({ page: 2 })
    expect(calls.find((c) => c.path === '/xuat-dieu-chinh/phieu')!.opts.query).toEqual({ branchCodes: 'CN01' })
    expect(all.pagination).toMatchObject({ page: 2, total: 60, total_pages: 2 })
    expect(all.rows).toHaveLength(10)
    expect(all.rows[0]).toMatchObject({ status: 'approved', total_items: 1, total_quantity: 2 })
    const huy = await xdcList({ page: 1, reason: 'huỷ' })
    expect(huy.pagination.total).toBe(30)
  })

  it('lưu = ghi sổ phiếu 0 đ ở kho mặc định, dòng theo ĐVT đã chọn', async () => {
    await xdcCreate({ reason_key: 'XHH01', note: 'Hỏng', items: [{ sku: 'SUA01', unit: 'Thùng', unit_ratio: 24, quantity: 1 }] })
    const save = calls.find((c) => c.opts.method === 'POST')!
    expect(save.path).toBe('/xuat-dieu-chinh/phieu')
    expect(save.opts.body).toMatchObject({ mode: 'post', branchCode: 'CN01', warehouseCode: 'CN01-K1', reasonCode: 'XHH01', priced: false, description: 'Hỏng',
      lines: [{ sku: 'SUA01', unit: 'Thùng', unitQty: 1 }] })
    expect(save.opts.idempotencyKey).toBeTruthy()
  })
})
