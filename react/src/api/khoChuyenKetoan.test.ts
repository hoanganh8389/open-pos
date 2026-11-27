// [2026-11-28 Võ Hoàng] Phiếu chuyển kho của máy bán ở KHO01 kế toán — đổi khuôn kế toán sang khuôn màn cũ, nhận / từ chối (đóng góp)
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
const { transferReady, ktTransfer, ktTransferAction, ktTransfers } = await import('./khoChuyenKetoan')
const { khoChuyen } = await import('./khoChuyen')

const phieu = (over: Record<string, unknown> = {}) => ({
  id: '12', docNo: 'CK2600004', docDate: '2026-11-27', fromBranchCode: '08028', fromWarehouse: 'K08028', toBranchCode: '08004', toWarehouse: 'K08004',
  note: 'Theo đề nghị', status: 'shipped', totalQty: 5, totalReceived: 0, short: false,
  lines: [
    { lineKey: 'L1', sku: 'SUA01', name: 'Sữa 01', unit: 'Hộp', qty: 3, lotNo: 'LO1', expDate: '2027-06-30' },
    { lineKey: 'L2', sku: 'SUA02', name: 'Sữa 02', unit: 'Lon', qty: 2 },
  ],
  ...over,
})

const q = { direction: 'all' as const, status: 'all' as const, date_from: '2026-11-24', date_to: '2026-11-30', page: 1, per_page: 50 }

beforeEach(() => {
  calls.length = 0
  useSession.setState({ branchCode: '08004', branches: [{ code: '08004', name: 'Shop 08004' }, { code: '08028', name: 'Shop 08028' }] } as never)
})

describe('Phiếu chuyển kho ở KHO01 kế toán', () => {
  it('danh sách: phiếu của shop (gửi / nhận), hướng, trạng thái, ô tổng hợp; nháp gửi đến không hiện', async () => {
    reply = () => [
      phieu(),
      phieu({ id: '13', docNo: 'CK2600005', fromBranchCode: '08004', toBranchCode: '08028', status: 'received', totalReceived: 5 }),
      phieu({ id: '14', docNo: 'CK2600006', status: 'draft' }),
      phieu({ id: '15', docNo: 'CK2600007', status: 'rejected' }),
    ]
    expect(transferReady()).toBe(true)
    const l = await ktTransfers(q)
    expect(calls[0]).toMatchObject({ path: '/kho/transfers', opts: { base: '/core', query: { branchCodes: '08004', from: '2026-11-24', to: '2026-11-30' } } })
    expect(l.items.map((t) => [t.code, t.direction, t.state, t.state_label, t.can_approve, t.can_reject])).toEqual([
      ['CK2600004', 'in', 'pending', 'Chờ nhận', true, true],
      ['CK2600005', 'out', 'approved', 'Đã nhận', false, false],
      ['CK2600007', 'in', 'rejected', 'Bị từ chối', false, false],
    ])
    expect(l.items[0]).toMatchObject({ partner_name: 'Shop 08028', partner_code: '08028', code_source: 'KHO01', total_quantity: 5, line_count: 2 })
    expect(l.summary).toEqual({ in_total: 2, in_pending: 1, out_total: 1, out_pending: 0 })
    expect(l.pagination).toMatchObject({ page: 1, per_page: 50, total: 3, pages: 1, from: 1, to: 3 })
    expect(JSON.stringify(l)).not.toMatch(/total_amount|price|cost|giaVon/i)

    const pending = await ktTransfers({ ...q, direction: 'in', status: 'pending' })
    expect(pending.items.map((t) => t.code)).toEqual(['CK2600004'])
  })

  // [2026-11-28 09:30 PM Võ Hoàng] Chi nhánh chưa có tên trong phiên: không hiện lặp "CN01 CN01" (đóng góp)
  it('nơi đối ứng: chi nhánh chưa có tên trong phiên → hiện mã một lần, không gắn nhãn mã', async () => {
    reply = () => [phieu({ fromBranchCode: 'CN01' })]
    const l = await ktTransfers(q)
    expect(l.items[0]).toMatchObject({ partner_name: 'CN01', partner_code: '' })
  })

  it('chi tiết: dòng hàng (lô / HSD), thực nhận khi đã nhận thiếu; không có giá', async () => {
    reply = () => phieu({ status: 'received', short: true, totalReceived: 4, lines: [{ lineKey: 'L1', sku: 'SUA01', name: 'Sữa 01', unit: 'Hộp', qty: 3, receivedQty: 2, lotNo: 'LO1', expDate: '2027-06-30' }] })
    const d = await ktTransfer(12)
    expect(calls[0]).toMatchObject({ path: '/kho/transfers/12', opts: { base: '/core' } })
    expect(d.ticket).toMatchObject({ state: 'approved', state_label: 'Đã nhận (thiếu)', can_approve: false })
    expect(d.items).toEqual([{ item_id: 1, sku: 'SUA01', name: 'Sữa 01', unit: 'Hộp', quantity: 3, received_qty: 2, exp_date: '2027-06-30', note: 'Lô LO1' }])
  })

  it('duyệt nhận: chỉ gửi dòng nhận khác số phiếu (theo lineKey), kèm ghi chú; nhận thiếu thì cảnh báo', async () => {
    reply = (path) => (path.endsWith('/receive') ? phieu({ status: 'received', short: true, totalReceived: 4 }) : phieu())
    const r = await ktTransferAction(12, { op: 'approve', note: 'Thiếu 1 lon', received: { '1': 3, '2': 1 } })
    expect(calls[1]).toMatchObject({ path: '/kho/transfers/12/receive', opts: { base: '/core', method: 'POST', body: { lines: [{ lineKey: 'L2', receivedQty: 1 }], note: 'Thiếu 1 lon' } } })
    expect(calls[1]?.opts.idempotencyKey).toBeTruthy()
    expect(r.warnings?.[0]).toMatch(/4 \/ 5/)
  })

  it('từ chối: lý do, không mật khẩu; thao tác khác báo làm ở kế toán', async () => {
    reply = () => phieu({ status: 'rejected' })
    const r = await ktTransferAction(12, { op: 'reject', password: '', reason: 'Sai hàng' })
    expect(calls[0]).toMatchObject({ path: '/kho/transfers/12/reject', opts: { base: '/core', method: 'POST', body: { reason: 'Sai hàng' } } })
    expect(r.message).toMatch(/CK2600004/)
    await expect(ktTransferAction(12, { op: 'unapprove', password: 'x' })).rejects.toThrow(/kế toán/)
  })

  it('khoChuyen chuyển sang kế toán khi nối; nhật ký website trả rỗng', async () => {
    reply = () => []
    await khoChuyen.transfers(q)
    expect(calls[0]?.path).toBe('/kho/transfers')
    expect(await khoChuyen.transferLog()).toEqual({ rows: [], count: 0 })
  })
})
