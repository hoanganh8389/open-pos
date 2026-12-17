// [2026-12-02 Võ Hoàng] Màn "Chuyển kho" (gộp, theo luồng): ghép đề nghị KHO04 ↔ phiếu KHO01 theo `transfer.id`, bước / thẻ lọc, và màn
// chạy trên kế toán giả (đề nghị đã duyệt + phiếu đang về shop thành MỘT dòng, nhận hàng được) (đóng góp)
import type { ReactNode } from 'react'
import { fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import type { TransferRequestRow, TransferTicket } from '@/api/khoChuyen'

const calls: { path: string; opts: Record<string, unknown> }[] = []
let reply: (path: string, opts: Record<string, unknown>) => unknown = () => ({})

vi.mock('@/api/client', async (orig) => ({
  ...(await orig<typeof import('@/api/client')>()),
  KETOAN_MODULE: true,
  CORE_BASE: '/core',
  request: vi.fn(async (path: string, opts: Record<string, unknown> = {}) => {
    calls.push({ path, opts })
    return { data: reply(path, opts), replayed: false }
  }),
}))

const { useSession } = await import('@/api/session')
const { buildFlow, filterFlow, flowCounts, isoDay, needsAction, requestStage, ticketStage } = await import('./flow')
const { default: ChuyenKhoPage } = await import('./ChuyenKhoPage')

const ticket = (over: Partial<TransferTicket> = {}): TransferTicket => ({
  ledger_id: 12, code: 'CK2600004', code_source: 'KHO01', direction: 'in', partner_name: 'Shop 08028', partner_code: '08028', ticket_date: '2026-11-27',
  line_count: 2, total_quantity: 5, state: 'pending', state_label: 'Chờ nhận', state_tone: 'warning', can_approve: true, export_status: 1, import_status: 0, ...over,
})
const req = (over: Partial<TransferRequestRow> = {}): TransferRequestRow => ({
  po_id: 7, po_code: 'DN2600007', status: 'converted', request_blog_name: 'Shop 08028', transfer_blog_name: 'Shop 08028', htsoft_branch_to_code: '08004',
  htsoft_branch_to_name: 'Shop 08004', total_items: 2, total_quantity: 6, created_at: '2026-11-26T08:00:00Z', editable: false, transfer_code: 'CK2600004', transfer_id: 12, ...over,
})

// [2026-12-17 Võ Hoàng] Dòng làm tab "Phiếu chuyển kho" nháy số — cùng cách đếm useTransferBadge (đóng góp)
describe('dòng cần xử lý (tab nháy)', () => {
  it('phiếu về shop chờ nhận, hoặc đề nghị về shop chờ shop duyệt (khi có quyền); phiếu đi ra / đã nhận / đề nghị đã duyệt thì không', () => {
    const rows = buildFlow(
      [req({ po_id: 8, po_code: 'DN-CHO', status: 'pending', transfer_code: '', transfer_id: 0 }), req({ po_id: 9, po_code: 'DN-DUYET', status: 'approved', transfer_code: '', transfer_id: 0 })],
      [ticket({ ledger_id: 1, code: 'CK-VE' }), ticket({ ledger_id: 2, code: 'CK-DI', direction: 'out', can_approve: false }), ticket({ ledger_id: 3, code: 'CK-XONG', state: 'approved', import_status: 1 })],
      { me: 'X' },
    )
    const pick = (ok: boolean) => rows.filter((r) => needsAction(r, (q) => ok && q.status === 'pending')).map((r) => r.requestCode || r.transferCode).sort()
    expect(pick(true)).toEqual(['CK-VE', 'DN-CHO'])
    expect(pick(false)).toEqual(['CK-VE'])
  })
})

describe('ghép đề nghị ↔ phiếu', () => {
  it('đề nghị đã duyệt + phiếu của nó = một dòng (theo transfer_id); phiếu lập thẳng và đề nghị chưa có phiếu là dòng riêng', () => {
    const rows = buildFlow(
      [req(), req({ po_id: 8, po_code: 'DN2600008', status: 'pending', transfer_code: '', transfer_id: 0, created_at: '2026-11-27T09:00:00Z', editable: true })],
      [ticket(), ticket({ ledger_id: 13, code: 'CK2600005', direction: 'out', partner_name: 'Shop 08030', partner_code: '08030', can_approve: false, state_label: 'Đang chuyển' })],
      { from: '2026-11-27', to: '2026-11-27', me: 'Shop 08004' },
    )
    expect(rows.map((r) => [r.requestCode, r.transferCode, r.from, r.to, r.label, r.stage])).toEqual([
      ['DN2600008', '', 'Shop 08028', '08004 - Shop 08004', 'Chờ duyệt', 'cho-duyet'],
      ['', 'CK2600005', 'Shop 08004', 'Shop 08030 (08030)', 'Đang chuyển', 'dang-chuyen'],
      // Đề nghị tạo 26/11 (ngoài khoảng) vẫn hiện vì phiếu của nó trong khoảng; SL lấy theo phiếu.
      ['DN2600007', 'CK2600004', 'Shop 08028', '08004 - Shop 08004', 'Chờ nhận', 'cho-nhan'],
    ])
    expect(rows[2]).toMatchObject({ transferId: 12, quantity: 5, lines: 2 })
  })

  it('thiếu id thì ghép theo số phiếu; một phiếu không ghép hai lần; đề nghị đã duyệt mà phiếu ngoài khoảng vẫn mở được phiếu', () => {
    const rows = buildFlow([req({ transfer_id: 0 }), req({ po_id: 9, po_code: 'DN2600009', transfer_id: 0 })], [ticket()], { me: 'X' })
    expect(rows.filter((r) => r.ticket).map((r) => r.requestCode)).toEqual(['DN2600007'])
    const far = buildFlow([req({ transfer_id: 99, transfer_code: 'CK2600099', created_at: '2026-11-27' })], [], { from: '2026-11-27', to: '2026-11-27', me: 'X' })
    expect(far[0]).toMatchObject({ transferCode: 'CK2600099', transferId: 99, label: 'Đã duyệt · phiếu CK2600099', stage: 'dang-chuyen' })
  })

  it('bước của phiếu: nháp → chờ duyệt; về shop chờ bấm nhận → chờ nhận; đã nhận → xong; từ chối / huỷ → thẻ riêng; ngày sổ website dd/mm/yyyy', () => {
    expect(ticketStage(ticket({ export_status: 0, can_approve: false, direction: 'out' }))).toBe('cho-duyet')
    expect(ticketStage(ticket())).toBe('cho-nhan')
    expect(ticketStage(ticket({ state: 'approved', import_status: 1 }))).toBe('xong')
    expect(ticketStage(ticket({ state: 'rejected', import_status: 2 }))).toBe('huy')
    expect(requestStage('rejected')).toBe('huy')
    expect(requestStage('cancelled')).toBe('huy')
    expect(ticketStage(ticket({ state: 'approved', direction: 'out', can_approve: false, import_status: 0 }))).toBe('dang-chuyen')
    expect(isoDay('25/11/2026')).toBe('2026-11-25')
    const rows = buildFlow(
      // Đề nghị bị từ chối chưa từng có phiếu cũng vào "Từ chối / Huỷ".
      [req({ po_id: 5, po_code: 'DN5', status: 'rejected', transfer_id: 0, transfer_code: '' })],
      [ticket(), ticket({ ledger_id: 2, code: 'B', state: 'approved', import_status: 1 }), ticket({ ledger_id: 3, code: 'C', state: 'rejected', import_status: 2 })],
      { me: 'X' },
    )
    expect(flowCounts(rows)).toEqual({ all: 4, 'cho-duyet': 0, 'dang-chuyen': 0, 'cho-nhan': 1, xong: 1, huy: 2 })
    expect(filterFlow(rows, 'xong').map((r) => r.transferCode)).toEqual(['B'])
    expect(filterFlow(rows, 'huy').map((r) => r.requestCode || r.transferCode).sort()).toEqual(['C', 'DN5'])
  })
})

// ── Màn trên kế toán giả ────────────────────────────────────────────────────────────────────────────────────────────────

const wrap = (ui: ReactNode) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>{ui}</QueryClientProvider>)

const phieuCk = { id: '12', docNo: 'CK2600004', docDate: '', fromBranchCode: '08028', fromWarehouse: 'K08028', toBranchCode: '08004', toWarehouse: 'K08004', note: '', status: 'shipped',
  totalQty: 5, totalReceived: 0, short: false, lines: [{ lineKey: 'L1', sku: 'SUA01', name: 'Sữa 01', unit: 'Hộp', qty: 3 }, { lineKey: 'L2', sku: 'SUA02', name: 'Sữa 02', unit: 'Lon', qty: 2 }] }
const deNghi = { id: '7', docNo: 'DN2600007', docDate: '', branchCode: '08028', warehouseCode: 'K08028', toBranchCode: '08004', toBranchName: 'Shop 08004', partner: null,
  reasonCode: 'XCKho', staffName: 'A', note: '', totalItems: 2, totalQty: 5, status: 'converted', statusLabel: 'Đã chuyển', version: 1, transfer: { id: '12', docNo: 'CK2600004' },
  createdByName: 'A', createdAt: '', lines: [{ lineKey: 'a', sku: 'SUA01', name: 'Sữa 01', unit: 'Hộp', qty: 3, stock: 9, unitPrice: null, note: '', lotNo: '', expDate: null }] }

describe('màn Chuyển kho nối kế toán', () => {
  beforeEach(() => {
    calls.length = 0
    useSession.setState({ branchCode: '08004', branches: [{ code: '08004', name: 'Shop 08004' }, { code: '08028', name: 'Shop 08028' }] } as never)
  })

  it('đề nghị + phiếu KHO01 đang về shop = một dòng "Chờ nhận"; mở thấy cả đề nghị và phiếu; nhận thiếu gửi số thực nhận', async () => {
    const today = new Date()
    const pad = (n: number) => String(n).padStart(2, '0')
    const iso = `${today.getFullYear()}-${pad(today.getMonth() + 1)}-${pad(today.getDate())}`
    let received: unknown = null
    reply = (path, opts) => {
      if (path === '/de-nghi-dieu-chuyen/phieu') return { items: [{ ...deNghi, docDate: iso, createdAt: `${iso}T08:00:00Z` }] }
      if (path.startsWith('/de-nghi-dieu-chuyen/phieu/')) return { ...deNghi, docDate: iso, createdAt: `${iso}T08:00:00Z` }
      if (path === '/kho/transfers') return [{ ...phieuCk, docDate: iso }]
      if (path === '/kho/transfers/12') return { ...phieuCk, docDate: iso }
      if (path === '/kho/transfers/12/receive') {
        received = opts.body
        return { ...phieuCk, status: 'received', totalReceived: 4, short: true }
      }
      throw new Error(`không giả ${path}`)
    }
    wrap(<ChuyenKhoPage />)
    const row = (await screen.findByText('DN2600007')).closest('tr')!
    expect(within(row).getByText('CK2600004')).toBeTruthy()
    expect(within(row).getByText('Chờ nhận')).toBeTruthy()
    expect(within(screen.getByRole('button', { name: /Chờ nhận/ })).getByText('1')).toBeTruthy()
    expect(screen.queryByRole('button', { name: /Xóa toàn bộ đề nghị/ })).toBeNull()
    expect(screen.queryByRole('button', { name: /Nhật ký thay đổi/ })).toBeNull()
    fireEvent.click(row)
    expect(await screen.findByRole('region', { name: 'Đề nghị điều chuyển' })).toBeTruthy()
    const got = await screen.findByLabelText('Thực nhận dòng 1')
    fireEvent.change(got, { target: { value: '2' } })
    fireEvent.click(screen.getByRole('button', { name: 'Duyệt nhận hàng' }))
    const dialog = await screen.findByRole('dialog')
    expect(within(dialog).getByText(/Nhận THIẾU 1 dòng/)).toBeTruthy()
    fireEvent.click(within(dialog).getByRole('button', { name: 'Duyệt nhận hàng' }))
    await waitFor(() => expect(received).toEqual({ lines: [{ lineKey: 'L1', receivedQty: 2 }], note: '' }))
    expect(await screen.findByText('Phiếu chuyển kho', { selector: 'h1' })).toBeTruthy()
  })
})
