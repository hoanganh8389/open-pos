// [2026-11-25 Võ Hoàng] Kiểm 2 màn Đăng ký max trên phiếu MH17 kế toán (API giả coreMaxRequests) + phiếu cũ website chỉ xem (đóng góp)
import type { ReactNode } from 'react'
import { act, fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { MemoryRouter } from 'react-router-dom'
import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import * as XLSX from 'xlsx'
import { useSession } from '@/api/session'
import { maxRequestCalls, resetMaxRequestMock } from '@/mocks/handlers/group-b/coreMaxRequests'
import { resetWpThietLapMock, thietLapCalls } from '@/mocks/handlers/group-b/wpThietLap'
import { db } from '@/mocks/db'
import { server } from '@/mocks/node'
import type { SheetSpec } from '@/shared/excel'
import StockMaxExistingPage from './StockMaxExistingPage'
import StockMaxNewPage from './StockMaxNewPage'
import {
  EXISTING_DETAIL_HEADERS, EXISTING_TEMPLATE_HEADERS, MH17_LIST_HEADERS, NEW_TEMPLATE_HEADERS, dropdownRows, existingPayload, isOwnDraft, mh17DetailSheet, newPayload, parseExistingSheet, parseNewSheet, upsertTyped,
  type ExistingRow, type NewRow,
} from './maxRequest'

const toast = vi.hoisted(() => ({ success: vi.fn(), error: vi.fn(), info: vi.fn() }))
vi.mock('sonner', () => ({ toast }))
const book = vi.hoisted(() => ({ download: vi.fn<(name: string, sheets: SheetSpec[]) => Promise<void>>(async () => {}) }))
vi.mock('@/shared/excel', async (orig) => ({ ...(await orig<typeof import('@/shared/excel')>()), downloadXlsxBook: book.download }))

beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
afterAll(() => server.close())
beforeEach(() => {
  resetMaxRequestMock()
  resetWpThietLapMock()
  db.tokens.set('t-max', { userId: 'u1', expiresAt: Date.now() + 60_000 })
  useSession.setState({ accessToken: 't-max', branchCode: 'CN02', branches: [{ code: 'CN02', name: 'CN02' }], user: { id: 'u1', name: 'Thu ngân A', roles: ['viewer'] } })
})
afterEach(() => {
  server.resetHandlers()
  vi.clearAllMocks()
  useSession.setState({ accessToken: null, branchCode: null, branches: [], user: null })
})

const page = (el: ReactNode) =>
  render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <MemoryRouter>{el}</MemoryRouter>
    </QueryClientProvider>,
  )
const writes = () => maxRequestCalls.map((c) => ({ method: c.method, path: c.path, body: c.body }))

function xlsxFile(rows: unknown[][]): File {
  const wb = XLSX.utils.book_new()
  XLSX.utils.book_append_sheet(wb, XLSX.utils.aoa_to_sheet(rows), 'Sheet1')
  return new File([XLSX.write(wb, { type: 'array', bookType: 'xlsx' }) as ArrayBuffer], 'nhap.xlsx')
}

describe('hàm thuần phiếu MH17', () => {
  const row = (sku: string, raw: string, currentMax?: number): ExistingRow => ({ key: sku, sku, name: sku, unit: '', currentMax, raw, note: '' })

  it('hàng có sẵn: bỏ dòng trống / không đổi, chặn số sai, thân đúng khuôn maxRequestSchema', () => {
    expect(existingPayload([row('A', '')], { branchCode: 'CN02', title: '', note: '' }, true)).toEqual({ errors: ['Chưa có dòng nào có Max đề nghị khác Max hiện tại.'] })
    expect(existingPayload([row('A', '-3')], { branchCode: 'CN02', title: '', note: '' }, true).errors).toEqual(['Mã A: max đề nghị không hợp lệ.'])
    const res = existingPayload([row('A', '30', 30), row('B', '12', 5), { ...row('C', '7'), note: ' Tết ' }], { branchCode: 'CN02', title: ' Max 12 ', note: '' }, false)
    expect(res.body).toEqual({
      kind: 'existing', branchCode: 'CN02', title: 'Max 12', note: '', submit: false, source: 'pos',
      items: [{ key: 'B', sku: 'B', name: 'B', proposedMax: 12 }, { key: 'C', sku: 'C', name: 'C', proposedMax: 7, note: 'Tết' }],
    })
  })

  it('hàng mới: gửi mã shop, chỉ mang max của shop ở maxByShop, giữ mã kế toán đã gắn khi sửa', () => {
    const r: NewRow = { key: 'k1', name: 'Sữa mới', nccSku: '893', unit: 'Hộp', pack: '24', raw: '6', note: '' }
    const base = { key: 'k2', sku: 'SM-01', name: 'Cũ', maxByShop: { CN03: 4 } }
    const res = newPayload([r, { key: 'k2', name: 'Cũ', nccSku: '', unit: '', pack: '', raw: '3', note: '', base }, { key: 'k3', name: '', nccSku: '', unit: '', pack: '', raw: '', note: '' }],
      { shop: 'CN02', title: '', note: '' }, true)
    expect(res.body?.branchCode).toBe('CN02')
    expect(res.body?.items).toEqual([
      { key: 'k1', sku: '', name: 'Sữa mới', unit: 'Hộp', pack: 24, nccSku: '893', maxByShop: { CN02: 6 }, proposedMax: 6 },
      { key: 'k2', sku: 'SM-01', name: 'Cũ', maxByShop: { CN02: 3 }, proposedMax: 3 },
    ])
    expect(newPayload([{ ...r, name: '', raw: '2' }], { shop: 'CN02', title: '', note: '' }, true).errors).toEqual(['Dòng 1: thiếu tên hàng.'])
    expect(newPayload([{ ...r, raw: '' }], { shop: 'CN02', title: '', note: '' }, true).errors).toEqual(['Dòng 1 (Sữa mới): thiếu max của shop.'])
    // Xuất chi tiết phiếu hàng mới: cột "Max shop" là max của shop đang xem.
    const sheet = mh17DetailSheet({ id: '9', code: 'DKM-9', kind: 'new_item', branchCode: 'CN01', branchName: '', parentCode: 'CN01', status: 'draft', title: 'T', note: '', source: 'pos',
      items: [{ ...base, nccSku: '893', maxByShop: { CN02: 3, CN03: 4 } }], itemCount: 1, unlinked: 0, pendingApply: 0, createdBy: 'A', approvedBy: '', approvedAt: null, createdAt: '', updatedAt: '' }, 'CN02')
    expect(sheet.rows[4]).toEqual(['Cũ', '893', '', '', 3, 'SM-01', '', ''])
  })

  it('quyền nút: chỉ nháp do chính người này lập từ máy bán', () => {
    expect(isOwnDraft({ status: 'draft', source: 'pos', createdBy: 'Thu ngân A' }, 'Thu ngân A')).toBe(true)
    expect(isOwnDraft({ status: 'draft', source: 'pos', createdBy: 'Thu ngân B' }, 'Thu ngân A')).toBe(false)
    expect(isOwnDraft({ status: 'submitted', source: 'pos', createdBy: 'Thu ngân A' }, 'Thu ngân A')).toBe(false)
    expect(isOwnDraft({ status: 'draft', source: 'erp', createdBy: 'Thu ngân A' }, 'Thu ngân A')).toBe(false)
  })

  it('đọc file Excel: thiếu cột, mã trùng, số sai', () => {
    expect(parseExistingSheet([['Tên hàng'], ['x']]).error).toMatch(/Thiếu cột bắt buộc: "Mã hàng", "Max đề nghị"/)
    const ex = parseExistingSheet([EXISTING_TEMPLATE_HEADERS, ['A', '', '5', ''], ['A', '', '6', ''], ['B', '', 'x', ''], ['', '', '', '']])
    expect(ex.rows.map((r) => r.errors)).toEqual([[], ['Mã A trùng dòng trên'], ['Max đề nghị không hợp lệ']])
    const nw = parseNewSheet([NEW_TEMPLATE_HEADERS, ['Sữa A', '', 'Hộp', '0', '3', ''], ['', '', '', '', '2', '']])
    expect(nw.rows.map((r) => r.errors)).toEqual([['Quy cách phải là số > 0'], ['Thiếu tên hàng']])
  })
})

describe('Đăng ký max hàng có sẵn (MH17)', () => {
  it('danh sách chỉ phiếu của shop; tạo phiếu từ gợi ý → Gửi duyệt sang MH17; không có nút duyệt', async () => {
    page(<StockMaxExistingPage />)
    expect(await screen.findByText('Max tháng 11')).toBeTruthy()
    expect(screen.getByText('Nháp của tôi')).toBeTruthy()
    expect(screen.queryByText('Max shop 3')).toBeNull()

    fireEvent.click(screen.getByRole('button', { name: /Tạo phiếu/ }))
    const form = screen.getByRole('region', { name: 'Soạn phiếu' })
    fireEvent.click(within(form).getByRole('button', { name: /Gửi duyệt/ }))
    expect(toast.error).toHaveBeenCalledWith('Chưa có dòng nào có Max đề nghị khác Max hiện tại.')
    expect(maxRequestCalls).toHaveLength(0)

    fireEvent.click(within(form).getByRole('button', { name: /Tải gợi ý của shop/ }))
    fireEvent.change(await within(form).findByLabelText('Max đề nghị 100021001'), { target: { value: '45' } })
    fireEvent.change(within(form).getByLabelText('Ghi chú 100021001'), { target: { value: 'Tết' } })
    fireEvent.change(within(form).getByLabelText('Max đề nghị 100021002'), { target: { value: '12' } })
    expect(within(form).getByText('Sẽ đề nghị: 30 → 45')).toBeTruthy()
    expect(within(form).getByText('Không đổi, sẽ bỏ qua')).toBeTruthy()
    fireEvent.change(within(form).getByLabelText('Tiêu đề phiếu'), { target: { value: 'Max Tết' } })
    fireEvent.click(within(form).getByRole('button', { name: /Gửi duyệt/ }))
    await waitFor(() => expect(toast.success).toHaveBeenCalledWith('Đã gửi phiếu cho kế toán duyệt.'))
    expect(writes()).toEqual([{
      method: 'POST', path: '/stock/max-requests',
      body: {
        kind: 'existing', branchCode: 'CN02', title: 'Max Tết', note: '', submit: true, source: 'pos',
        items: [{ key: '100021001', sku: '100021001', name: 'Biomil Plus 1 400g', unit: 'Lon', suggestedMax: 36, avgPerDay: 1.2, windowDays: 30, proposedMax: 45, note: 'Tết' }],
      },
    }])
    expect(maxRequestCalls[0]!.idempotencyKey).toBeTruthy()

    const detail = await screen.findByRole('region', { name: 'Chi tiết phiếu' })
    expect(within(detail).getByText('Max Tết · Chờ duyệt')).toBeTruthy()
    expect(within(detail).getByText('Chờ kế toán / mua hàng duyệt ở MH17.')).toBeTruthy()
    expect(within(detail).queryByRole('button', { name: /Sửa nháp|Huỷ nháp|Duyệt/ })).toBeNull()

    // Xuất Excel chi tiết phiếu MH17.
    fireEvent.click(within(detail).getByRole('button', { name: /Xuất Excel/ }))
    await waitFor(() => expect(book.download).toHaveBeenCalledTimes(1))
    const [file, sheets] = book.download.mock.calls[0]!
    expect(file).toBe('DKM2611-0006.xlsx')
    expect(sheets[0]!.rows[3]).toEqual(EXISTING_DETAIL_HEADERS)
    expect(sheets[0]!.rows[4]!.slice(0, 2)).toEqual(['100021001', 'Biomil Plus 1 400g'])
  })

  it('Gửi duyệt bấm hai lần liền chỉ lập một phiếu', async () => {
    page(<StockMaxExistingPage />)
    await screen.findByText('Max tháng 11')
    fireEvent.click(screen.getByRole('button', { name: /Tạo phiếu/ }))
    const form = screen.getByRole('region', { name: 'Soạn phiếu' })
    fireEvent.click(within(form).getByRole('button', { name: /Tải gợi ý của shop/ }))
    fireEvent.change(await within(form).findByLabelText('Max đề nghị 100021001'), { target: { value: '45' } })
    const send = within(form).getByRole('button', { name: /Gửi duyệt/ })
    act(() => {
      fireEvent.click(send)
      fireEvent.click(send)
    })
    await waitFor(() => expect(toast.success).toHaveBeenCalledWith('Đã gửi phiếu cho kế toán duyệt.'))
    expect(maxRequestCalls.filter((c) => c.method === 'POST')).toHaveLength(1)
  })

  it('lỗi kiểm của kế toán hiện nguyên câu (mã chưa có trong danh mục, nhập từ Excel)', async () => {
    page(<StockMaxExistingPage />)
    await screen.findByText('Max tháng 11')
    fireEvent.click(screen.getByRole('button', { name: /Tạo phiếu/ }))
    const form = screen.getByRole('region', { name: 'Soạn phiếu' })
    fireEvent.click(within(form).getByRole('button', { name: /Nhập Excel/ }))
    const dlg = await screen.findByRole('dialog')
    fireEvent.change(within(dlg).getByLabelText('Chọn file Excel'), { target: { files: [xlsxFile([EXISTING_TEMPLATE_HEADERS, ['KHONG-CO', '', '5', '']])] } })
    expect(await within(dlg).findByText('1/1 dòng hợp lệ, có thể nhập vào phiếu.')).toBeTruthy()
    fireEvent.click(within(dlg).getByRole('button', { name: 'Đồng ý nhập' }))
    expect(within(form).getByLabelText('Max đề nghị KHONG-CO')).toHaveProperty('value', '5')
    fireEvent.click(within(form).getByRole('button', { name: /Lưu nháp/ }))
    await waitFor(() => expect(toast.error).toHaveBeenCalledWith('Mã KHONG-CO chưa có trong danh mục mặt hàng'))
    expect(screen.getByRole('region', { name: 'Soạn phiếu' })).toBeTruthy()
  })

  it('nháp của mình: Sửa nháp → Gửi duyệt (PUT); Huỷ nháp phải xác nhận; danh sách xuất Excel', async () => {
    page(<StockMaxExistingPage />)
    await screen.findByText('Nháp của tôi')
    fireEvent.click(screen.getByRole('button', { name: /Xuất Excel/ }))
    await waitFor(() => expect(book.download).toHaveBeenCalledTimes(1))
    expect(book.download.mock.calls[0]![1][0]!.rows[0]).toEqual(MH17_LIST_HEADERS)

    fireEvent.click(screen.getByRole('button', { name: 'Mở phiếu DKM2611-0002' }))
    const detail = await screen.findByRole('region', { name: 'Chi tiết phiếu' })
    fireEvent.click(within(detail).getByRole('button', { name: /Huỷ nháp/ }))
    fireEvent.click(await screen.findByRole('button', { name: 'Huỷ phiếu' }))
    await waitFor(() => expect(toast.success).toHaveBeenCalledWith('Đã huỷ phiếu nháp.'))
    expect(writes()).toEqual([{ method: 'POST', path: '/stock/max-requests/2/cancel', body: {} }])
    expect(await within(screen.getByRole('region', { name: 'Chi tiết phiếu' })).findByText('Nháp của tôi · Đã huỷ')).toBeTruthy()
  })

  it('phiếu của người khác / đã gửi: chỉ xem', async () => {
    page(<StockMaxExistingPage />)
    await screen.findByText('Max tháng 11')
    fireEvent.click(screen.getByRole('button', { name: 'Mở phiếu DKM2611-0001' }))
    const detail = await screen.findByRole('region', { name: 'Chi tiết phiếu' })
    expect(within(detail).getByText('Max tháng 11 · Chờ duyệt')).toBeTruthy()
    expect(within(detail).queryByRole('button', { name: /Sửa nháp|Gửi duyệt|Huỷ nháp/ })).toBeNull()
  })

  it('tab Phiếu cũ (website): chỉ xem, không có nút sửa / duyệt / áp dụng, không ghi gì', async () => {
    page(<StockMaxExistingPage />)
    await screen.findByText('Nháp của tôi')
    fireEvent.click(screen.getByRole('tab', { name: 'Phiếu cũ (website)' }))
    fireEvent.click(await screen.findByRole('button', { name: 'Xem phiếu cũ DKMAXSKU-2-20261120-090000' }))
    const old = await screen.findByRole('region', { name: 'Phiếu cũ đang xem' })
    expect(within(old).getByText('Biomil Plus 1 400g')).toBeTruthy()
    expect(within(old).queryByRole('textbox')).toBeNull()
    expect(within(old).queryByRole('spinbutton')).toBeNull()
    expect(screen.queryByRole('button', { name: /Lưu phiếu|Duyệt|Hủy|Cập nhật max/ })).toBeNull()
    expect(thietLapCalls).toHaveLength(0)
    expect(maxRequestCalls).toHaveLength(0)
  })
})

describe('Đăng ký max hàng mới (MH17)', () => {
  it('danh sách phiếu có max của shop; tạo phiếu gửi mã shop (kế toán chuyển lên chi nhánh cha), max của shop ở maxByShop; thiếu tên bị chặn', async () => {
    page(<StockMaxNewPage />)
    expect(await screen.findByText('Hàng Meiji mới')).toBeTruthy()
    expect(screen.queryByText('Hàng shop 3')).toBeNull()

    fireEvent.click(await screen.findByRole('button', { name: /Tạo phiếu/ }))
    const form = screen.getByRole('region', { name: 'Soạn phiếu' })
    fireEvent.change(within(form).getByLabelText('Max dòng 1'), { target: { value: '5' } })
    fireEvent.click(within(form).getByRole('button', { name: /Lưu nháp/ }))
    expect(toast.error).toHaveBeenCalledWith('Dòng 1: thiếu tên hàng.')
    fireEvent.change(within(form).getByLabelText('Tên hàng dòng 1'), { target: { value: 'Sữa mới 400g' } })
    fireEvent.change(within(form).getByLabelText('Mã NCC dòng 1'), { target: { value: '893111' } })
    fireEvent.click(within(form).getByRole('button', { name: /Lưu nháp/ }))
    await waitFor(() => expect(toast.success).toHaveBeenCalledWith('Đã lưu nháp phiếu đăng ký max.'))
    expect(writes()).toEqual([{
      method: 'POST', path: '/stock/max-requests',
      body: { kind: 'new_item', branchCode: 'CN02', title: '', note: '', submit: false, source: 'pos', items: [{ key: expect.any(String), sku: '', name: 'Sữa mới 400g', nccSku: '893111', maxByShop: { CN02: 5 }, proposedMax: 5 }] },
    }])
    const detail = await screen.findByRole('region', { name: 'Chi tiết phiếu' })
    expect(within(detail).getByText('Chờ gắn mã')).toBeTruthy()
    expect(within(detail).getByRole('button', { name: /Sửa nháp/ })).toBeTruthy()
  })

  it('không gọi phân cấp chi nhánh (thu ngân không có quyền đọc) — vẫn tạo được phiếu hàng mới', async () => {
    page(<StockMaxNewPage />)
    expect(await screen.findByText('Hàng Meiji mới')).toBeTruthy()
    expect(await screen.findByRole('button', { name: /Tạo phiếu/ })).toBeTruthy()
    expect(maxRequestCalls.some((c) => c.path.includes('/stock/hierarchy'))).toBe(false)
  })
})

// [2026-11-27 Võ Hoàng] Bảng xổ xuống khi tìm mã như POS cũ: đủ cột, gõ Max mới thẳng, dòng vào phiếu (đóng góp)
describe('bảng xổ xuống tìm mã (như POS cũ)', () => {
  const sug = [
    { key: 'B', sku: 'B', name: 'Hàng B', unit: 'Lon', currentMax: 10, suggestedMax: 12, avgPerDay: 0.5, windowDays: 30, proposedMax: 12 },
    { key: 'C', sku: 'C', name: 'Hàng C', unit: 'Lon', currentMax: 4, suggestedMax: 6, avgPerDay: 2, windowDays: 30, proposedMax: 6 },
  ]
  const found = [{ sku: 'A', name: 'Hàng A' }, { sku: 'B', name: 'Hàng B' }, { sku: 'C', name: 'Hàng C' }, { sku: 'D', name: 'Hàng D' }]

  it('thứ tự: dòng đã gõ → có bán (bán / ngày nhiều trước) → chưa bán; mã không có gợi ý: max 0, đo theo số ngày của shop', () => {
    const typed: ExistingRow[] = [{ key: 'D', sku: 'D', name: 'Hàng D', unit: '', raw: '5', note: '' }]
    const v = dropdownRows(found, sug, typed)
    expect(v.map((r) => r.sku)).toEqual(['D', 'C', 'B', 'A'])
    expect(v[3]).toMatchObject({ sku: 'A', currentMax: 0, avgPerDay: 0, windowDays: 30 })
    expect(dropdownRows([{ sku: 'A', name: 'A' }], undefined, [])[0]!.windowDays).toBe(7)
  })

  it('gõ thêm / sửa dòng; xoá trắng thì bỏ dòng, trừ dòng tải từ gợi ý', () => {
    const r: ExistingRow = { key: 'A', sku: 'A', name: 'A', unit: '', currentMax: 0, raw: '9', note: '' }
    let cur = upsertTyped([], r, false)
    expect(cur).toHaveLength(1)
    cur = upsertTyped(cur, { ...r, raw: '', note: '' }, false)
    expect(cur).toHaveLength(0)
    expect(upsertTyped([{ ...r, raw: '3' }], { ...r, raw: '' }, true)).toEqual([{ ...r, raw: '' }])
  })

  it('màn: gõ ô Tìm mã xổ bảng đủ cột, gõ Max mới vào bảng → dòng vào phiếu và gửi được', async () => {
    page(<StockMaxExistingPage />)
    fireEvent.click(await screen.findByRole('button', { name: /Tạo phiếu/ }))
    const form = screen.getByRole('region', { name: 'Soạn phiếu' })
    fireEvent.change(within(form).getByLabelText('Tìm mã hàng để thêm'), { target: { value: '1000210' } })
    const box = await within(form).findByRole('dialog', { name: 'Kết quả tìm mã hàng' })
    for (const h of ['STT', 'Mã hàng', 'Tên hàng', 'Max hiện tại', 'Đang đo (ngày)', 'Tốc bán / ngày', 'Max mới', 'Ghi chú dòng', 'Cảnh báo']) {
      expect(within(box).getByRole('columnheader', { name: h })).toBeTruthy()
    }
    const max = await within(box).findByLabelText('Max mới 100021001')
    await waitFor(() => expect(within(box).getAllByText('30').length).toBeGreaterThan(0)) // max hiện tại từ gợi ý của shop
    fireEvent.change(max, { target: { value: '50' } })
    fireEvent.change(within(box).getByLabelText('Ghi chú 100021001'), { target: { value: 'Tết' } })
    expect(within(box).getByText('Sẽ đề nghị: 30 → 50')).toBeTruthy()
    // Dòng đã vào bảng phiếu bên dưới.
    expect((within(form).getByLabelText('Max đề nghị 100021001') as HTMLInputElement).value).toBe('50')
    fireEvent.keyDown(within(form).getByLabelText('Tìm mã hàng để thêm'), { key: 'Escape' })
    expect(within(form).queryByRole('dialog', { name: 'Kết quả tìm mã hàng' })).toBeNull()
    fireEvent.click(within(form).getByRole('button', { name: /Gửi duyệt/ }))
    await waitFor(() => expect(toast.success).toHaveBeenCalledWith('Đã gửi phiếu cho kế toán duyệt.'))
    expect(writes()[0]!.body).toMatchObject({ items: [{ sku: '100021001', proposedMax: 50, note: 'Tết' }] })
  })
})

// [2026-12-22] Vòng đời form (VIEWS.md mục 4): chuyển tab khi đang soạn không mất bản nháp; việc bỏ bản nháp phải hỏi lại;
// tải lại / rời trang khi còn thay đổi thì trình duyệt hỏi. Trên mã cũ: chuyển tab gỡ bộ soạn, quay lại thì phiếu trống, không hỏi.
describe('vòng đời phiếu đang soạn', () => {
  // Chuyển tab gỡ danh sách đang tải lại → React Query huỷ yêu cầu. Trong Node, MSW 3 huỷ yêu cầu ở tầng socket; socket bị huỷ
  // làm hỏng yêu cầu đầu tiên của ca test SAU (abortPendingRequest ← #onRealSocketError, đo 22/12): danh sách ca sau hiện
  // "Không tải được". Vì vậy ca nào chuyển tab thì chờ hết yêu cầu đang chạy trước khi chuyển và trước khi kết thúc.
  let qc: QueryClient
  const pageIdle = (el: ReactNode) => {
    qc = new QueryClient({ defaultOptions: { queries: { retry: false } } })
    return render(
      <QueryClientProvider client={qc}>
        <MemoryRouter>{el}</MemoryRouter>
      </QueryClientProvider>,
    )
  }
  const idle = () => waitFor(() => expect(qc.isFetching()).toBe(0))
  const unloadBlocked = () => {
    const ev = new Event('beforeunload', { cancelable: true })
    window.dispatchEvent(ev)
    return ev.defaultPrevented
  }
  const tab = async (name: string) => {
    await idle()
    fireEvent.click(screen.getByRole('tab', { name }))
  }

  it('hàng có sẵn: chuyển sang Phiếu đăng ký / Phiếu cũ rồi quay lại vẫn giữ tiêu đề và dòng đang gõ, không hỏi gì, không ghi gì', async () => {
    pageIdle(<StockMaxExistingPage />)
    await screen.findByText('Max tháng 11')
    fireEvent.click(screen.getByRole('button', { name: /Tạo phiếu/ }))
    let form = screen.getByRole('region', { name: 'Soạn phiếu' })
    fireEvent.change(within(form).getByLabelText('Tiêu đề phiếu'), { target: { value: 'Max Tết' } })
    fireEvent.click(within(form).getByRole('button', { name: /Tải gợi ý của shop/ }))
    fireEvent.change(await within(form).findByLabelText('Max đề nghị 100021001'), { target: { value: '45' } })

    await tab('Phiếu đăng ký')
    expect(screen.queryByRole('region', { name: 'Soạn phiếu' })).toBeNull()
    expect(await screen.findByText('Max tháng 11')).toBeTruthy()
    await tab('Phiếu cũ (website)')
    expect(await screen.findByRole('button', { name: 'Xem phiếu cũ DKMAXSKU-2-20261120-090000' })).toBeTruthy()
    expect(screen.queryByRole('alertdialog')).toBeNull()

    await tab('Tạo phiếu')
    form = screen.getByRole('region', { name: 'Soạn phiếu' })
    expect((within(form).getByLabelText('Tiêu đề phiếu') as HTMLInputElement).value).toBe('Max Tết')
    expect((within(form).getByLabelText('Max đề nghị 100021001') as HTMLInputElement).value).toBe('45')
    expect(maxRequestCalls.filter((c) => c.method !== 'GET')).toHaveLength(0)
    await idle()
  })

  it('Đóng khi còn thay đổi: hỏi lại; Tiếp tục sửa giữ phiếu, Bỏ thay đổi đóng bộ soạn; chưa đổi gì thì đóng ngay', async () => {
    pageIdle(<StockMaxExistingPage />)
    await screen.findByText('Max tháng 11')
    fireEvent.click(screen.getByRole('button', { name: /Tạo phiếu/ }))
    let form = screen.getByRole('region', { name: 'Soạn phiếu' })
    fireEvent.click(within(form).getByRole('button', { name: /Đóng/ }))
    expect(screen.queryByRole('alertdialog')).toBeNull()
    expect(screen.queryByRole('region', { name: 'Soạn phiếu' })).toBeNull()
    expect(screen.queryByRole('tab', { name: 'Tạo phiếu' })).toBeNull()

    fireEvent.click(screen.getByRole('button', { name: /Tạo phiếu/ }))
    form = screen.getByRole('region', { name: 'Soạn phiếu' })
    fireEvent.change(within(form).getByLabelText('Ghi chú phiếu'), { target: { value: 'gấp' } })
    fireEvent.click(within(form).getByRole('button', { name: /Đóng/ }))
    const ask = await screen.findByRole('alertdialog')
    expect(within(ask).getByText('Bỏ thay đổi chưa lưu?')).toBeTruthy()
    fireEvent.click(within(ask).getByRole('button', { name: 'Tiếp tục sửa' }))
    await waitFor(() => expect(screen.queryByRole('alertdialog')).toBeNull())
    expect((within(screen.getByRole('region', { name: 'Soạn phiếu' })).getByLabelText('Ghi chú phiếu') as HTMLInputElement).value).toBe('gấp')

    fireEvent.click(within(screen.getByRole('region', { name: 'Soạn phiếu' })).getByRole('button', { name: /Đóng/ }))
    fireEvent.click(within(await screen.findByRole('alertdialog')).getByRole('button', { name: 'Bỏ thay đổi' }))
    await waitFor(() => expect(screen.queryByRole('region', { name: 'Soạn phiếu' })).toBeNull())
    expect(screen.queryByRole('tab', { name: 'Tạo phiếu' })).toBeNull()
    expect(maxRequestCalls.filter((c) => c.method !== 'GET')).toHaveLength(0)
    await idle()
  })

  it('đang sửa nháp có thay đổi mà bấm Tạo phiếu: hỏi trước khi thay bằng phiếu mới; Tiếp tục sửa giữ nháp', async () => {
    pageIdle(<StockMaxExistingPage />)
    fireEvent.click(await screen.findByRole('button', { name: 'Mở phiếu DKM2611-0002' }))
    const detail = await screen.findByRole('region', { name: 'Chi tiết phiếu' })
    fireEvent.click(within(detail).getByRole('button', { name: /Sửa nháp/ }))
    const form = screen.getByRole('region', { name: 'Soạn phiếu' })
    expect(within(form).getByText('Sửa nháp DKM2611-0002')).toBeTruthy()
    fireEvent.change(within(form).getByLabelText('Max đề nghị 100021002'), { target: { value: '20' } })

    fireEvent.click(screen.getByRole('button', { name: /Tạo phiếu/ }))
    fireEvent.click(within(await screen.findByRole('alertdialog')).getByRole('button', { name: 'Tiếp tục sửa' }))
    await waitFor(() => expect(screen.queryByRole('alertdialog')).toBeNull())
    expect((within(screen.getByRole('region', { name: 'Soạn phiếu' })).getByLabelText('Max đề nghị 100021002') as HTMLInputElement).value).toBe('20')

    fireEvent.click(screen.getByRole('button', { name: /Tạo phiếu/ }))
    fireEvent.click(within(await screen.findByRole('alertdialog')).getByRole('button', { name: 'Bỏ thay đổi' }))
    const fresh = await screen.findByRole('region', { name: 'Soạn phiếu' })
    await waitFor(() => expect(within(fresh).getByText('Tạo phiếu đăng ký max hàng có sẵn')).toBeTruthy())
    expect(within(fresh).queryByLabelText('Max đề nghị 100021002')).toBeNull()
    await idle()
  })

  it('rời trang khi còn thay đổi thì trình duyệt hỏi; lưu xong hoặc chưa gõ gì thì không', async () => {
    pageIdle(<StockMaxExistingPage />)
    await screen.findByText('Max tháng 11')
    fireEvent.click(screen.getByRole('button', { name: /Tạo phiếu/ }))
    const form = screen.getByRole('region', { name: 'Soạn phiếu' })
    expect(unloadBlocked()).toBe(false)
    fireEvent.click(within(form).getByRole('button', { name: /Tải gợi ý của shop/ }))
    fireEvent.change(await within(form).findByLabelText('Max đề nghị 100021001'), { target: { value: '45' } })
    await waitFor(() => expect(unloadBlocked()).toBe(true))
    await tab('Phiếu đăng ký')
    expect(unloadBlocked()).toBe(true)
    await tab('Tạo phiếu')
    fireEvent.click(within(screen.getByRole('region', { name: 'Soạn phiếu' })).getByRole('button', { name: /Lưu nháp/ }))
    await waitFor(() => expect(toast.success).toHaveBeenCalledWith('Đã lưu nháp phiếu đăng ký max.'))
    await screen.findByRole('region', { name: 'Chi tiết phiếu' })
    expect(unloadBlocked()).toBe(false)
    await idle()
  })

  it('hàng mới: chuyển tab giữ dòng đang gõ và Gửi duyệt vẫn gửi đúng phiếu', async () => {
    pageIdle(<StockMaxNewPage />)
    fireEvent.click(await screen.findByRole('button', { name: /Tạo phiếu/ }))
    let form = screen.getByRole('region', { name: 'Soạn phiếu' })
    fireEvent.change(within(form).getByLabelText('Tên hàng dòng 1'), { target: { value: 'Sữa mới 400g' } })
    fireEvent.change(within(form).getByLabelText('Max dòng 1'), { target: { value: '7' } })
    await tab('Phiếu cũ (website)')
    await tab('Tạo phiếu')
    form = screen.getByRole('region', { name: 'Soạn phiếu' })
    expect((within(form).getByLabelText('Tên hàng dòng 1') as HTMLInputElement).value).toBe('Sữa mới 400g')
    fireEvent.click(within(form).getByRole('button', { name: /Lưu nháp/ }))
    await waitFor(() => expect(toast.success).toHaveBeenCalledWith('Đã lưu nháp phiếu đăng ký max.'))
    expect(writes()).toEqual([{ method: 'POST', path: '/stock/max-requests', body: expect.objectContaining({ items: [expect.objectContaining({ name: 'Sữa mới 400g', maxByShop: { CN02: 7 } })] }) }])
    await idle()
  })

  it('tab Phiếu cũ: Xuất Excel qua ExcelExportButton — bấm hai lần liền xuất một tệp, đúng dữ liệu; chi tiết phiếu cũ cũng vậy', async () => {
    let release: () => void = () => {}
    book.download.mockImplementationOnce(() => new Promise<void>((r) => { release = r }))
    pageIdle(<StockMaxExistingPage />)
    await screen.findByText('Nháp của tôi')
    await tab('Phiếu cũ (website)')
    await screen.findByRole('button', { name: 'Xem phiếu cũ DKMAXSKU-2-20261120-090000' })
    const listExport = screen.getAllByRole('button', { name: /Xuất Excel/ })[0]!
    act(() => {
      fireEvent.click(listExport)
      fireEvent.click(listExport)
    })
    expect(book.download).toHaveBeenCalledTimes(1)
    const [name, sheets] = book.download.mock.calls[0]!
    expect(name).toMatch(/^dang-ky-max-hang-co-san-website-.*\.xlsx$/)
    expect(JSON.stringify(sheets)).toContain('DKMAXSKU-2-20261120-090000')
    await act(async () => release())

    fireEvent.click(screen.getByRole('button', { name: 'Xem phiếu cũ DKMAXSKU-2-20261120-090000' }))
    const old = await screen.findByRole('region', { name: 'Phiếu cũ đang xem' })
    fireEvent.click(within(old).getByRole('button', { name: /Xuất Excel/ }))
    await waitFor(() => expect(book.download).toHaveBeenCalledTimes(2))
    expect(book.download.mock.calls[1]![0]).toBe('DKMAXSKU-2-20261120-090000.xlsx')
    expect(JSON.stringify(book.download.mock.calls[1]![1])).toContain('Biomil Plus 1 400g')
    await idle()
  })

  it('tab Phiếu cũ không có phiếu: Xuất Excel báo không có gì để xuất, không tạo tệp', async () => {
    pageIdle(<StockMaxExistingPage />)
    await screen.findByText('Nháp của tôi')
    await tab('Phiếu cũ (website)')
    await screen.findByRole('button', { name: 'Xem phiếu cũ DKMAXSKU-2-20261120-090000' })
    fireEvent.change(screen.getByLabelText('Trạng thái phiếu cũ'), { target: { value: 'cancelled' } })
    await screen.findByText('Không có phiếu cũ.')
    fireEvent.click(screen.getAllByRole('button', { name: /Xuất Excel/ })[0]!)
    expect(toast.info).toHaveBeenCalledWith('Không có phiếu cũ nào để xuất.')
    expect(book.download).not.toHaveBeenCalled()
    await idle()
  })
})
