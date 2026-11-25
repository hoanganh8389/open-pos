// [2026-11-25 Võ Hoàng] Kiểm màn "Tạo / sửa đề nghị chuyển kho" trên REST giả tgs-pos/v1 (wpDeNghi + wpKhoChuyen) (đóng góp)
import type { ReactNode } from 'react'
import { fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { http, HttpResponse } from 'msw'
import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import * as XLSX from 'xlsx'
import { wpRestUrl } from '@/api/wpRest'
import { pageTabs } from '@/features/sale/legacy/pageTabs'
import { resetKhoChuyenFake } from '@/mocks/handlers/group-b/wpKhoChuyen'
import { resetWpDeNghiFake, savedRequests } from '@/mocks/handlers/group-b/wpDeNghi'
import { server } from '@/mocks/node'
import {
  importDate, importNumber, newLine, parseImportSheet, pickProduct, requestFormTarget, resolveImport, setQty, submitProblem, type FormHeader,
} from './requestForm'
import TransferRequestFormPage from './TransferRequestFormPage'
import TransferRequestsPage from './TransferRequestsPage'

const toast = vi.hoisted(() => ({ success: vi.fn(), error: vi.fn(), info: vi.fn() }))
vi.mock('sonner', () => ({ toast }))

beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
afterAll(() => server.close())
beforeEach(() => {
  resetKhoChuyenFake()
  resetWpDeNghiFake()
  requestFormTarget.reset()
  pageTabs.reset()
})
afterEach(() => {
  server.resetHandlers()
  vi.clearAllMocks()
  document.getElementById('pos-page-tab-host')?.remove()
})

const wrap = (ui: ReactNode) =>
  render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>{ui}</QueryClientProvider>)

/** Giả khung tab của máy bán (lưu xong thì đóng tab form, mở tab danh sách). */
function inTabHost() {
  const host = document.createElement('div')
  host.id = 'pos-page-tab-host'
  document.body.appendChild(host)
}

const P = (sku: string, qty: number, extra: Record<string, unknown> = {}) => ({ sku, name: `Hàng ${sku}`, unit: 'Hộp', unit_price: 1000, qty, ...extra })
const H = (p: Partial<FormHeader> = {}): FormHeader => ({ branchText: 'HOTGS - Kho tổng', branch: { srid: 'SR01', code: 'HOTGS', name: 'Kho tổng' }, khCode: 'KH001', khName: 'A', reason: 'XCKho', note: '', ...p })

describe('hàm thuần (như trang cũ)', () => {
  it('chọn hàng: hết tồn / chạm tồn báo lỗi; không cho trùng mã thì cộng 1 vào dòng cũ; cho trùng thì thêm dòng', () => {
    expect(pickProduct([], P('A', 0), true)).toEqual({ error: 'Sản phẩm này hiện đã hết tồn, không thể điều chuyển.' })
    const one = pickProduct([], P('A', 2), true)
    if (!one || 'error' in one) throw new Error('phải thêm được')
    expect(one.lines).toHaveLength(1)
    expect(one.lines[0]!.quantity).toBe('1')
    const merged = pickProduct(one.lines, P('A', 2), false)
    if (!merged || 'error' in merged) throw new Error('phải cộng được')
    expect(merged.lines).toHaveLength(1)
    expect(merged.lines[0]!.quantity).toBe('2')
    expect(pickProduct(merged.lines, P('A', 2), true)).toEqual({ error: 'Tổng số lượng của các dòng cùng mã hàng đã đạt mức tồn hiện tại.' })
    const dup = pickProduct(one.lines, P('A', 2), true)
    if (!dup || 'error' in dup) throw new Error('phải thêm dòng')
    expect(dup.lines).toHaveLength(2)
  })

  it('số lượng không vượt tồn trừ các dòng cùng mã', () => {
    const a = newLine({ ...P('A', 10), quantity: 4 })
    const b = newLine({ ...P('A', 10), quantity: 1 })
    expect(setQty([a, b], b.key, '9')[1]!.quantity).toBe('6')
    expect(setQty([a, b], b.key, '5')[1]!.quantity).toBe('5')
  })

  it('kiểm trước khi lưu: đúng thứ tự và câu của trang cũ', () => {
    const line = newLine({ ...P('A', 5), quantity: 1 })
    expect(submitProblem(H({ branch: null, branchText: 'xyz' }), [line])).toBe('Chi nhánh không hợp lệ — chọn lại từ gợi ý.')
    expect(submitProblem(H({ branch: null, branchText: '' }), [line])).toBe('Vui lòng chọn chi nhánh nhận.')
    expect(submitProblem(H({ khCode: '' }), [line])).toBe('Vui lòng chọn Khách hàng cho phiếu.')
    expect(submitProblem(H(), [{ ...line, quantity: '0' }])).toBe('Vui lòng thêm ít nhất 1 sản phẩm hợp lệ.')
    expect(submitProblem(H(), [{ ...line, quantity: '6' }])).toBe('Số lượng điều chuyển không được vượt quá tồn hiện tại.')
    expect(submitProblem(H(), [line])).toBeNull()
  })

  it('Excel: số / ngày kiểu Việt, thiếu cột bắt buộc, dòng lỗi, gộp dòng trùng mã, vượt tồn', async () => {
    expect(importNumber('1.234,5')).toBe(1234.5)
    expect(importNumber('2,5')).toBe(2.5)
    expect(importDate('5/6/2027')).toBe('2027-06-05')
    expect(importDate('2027-06-05')).toBe('2027-06-05')
    expect(importDate('06-05-2027')).toBe('')
    expect(parseImportSheet([['Tên hàng', 'Số lượng']]).error).toBe('Mẫu phải có hai cột: Mã hàng và Số lượng.')
    const { rows } = parseImportSheet([['Mã hàng', 'Số lượng', 'Ghi chú'], ['A', '2', 'x'], ['', '', ''], ['', '3', ''], ['A', '0', ''], ['A', '1', 'y']])
    expect(rows.map((r) => [r.row_number, r.error])).toEqual([[2, ''], [4, 'Thiếu Mã hàng'], [5, 'Số lượng phải lớn hơn 0'], [6, '']])
    const search = async (sku: string) => [P(sku, 5)]
    const added = await resolveImport(rows, [], false, search)
    expect(added).toHaveLength(1)
    expect(added[0]).toMatchObject({ sku: 'A', quantity: '3', note: 'x; y' })
    expect(await resolveImport(rows, [], true, search)).toHaveLength(2)
    await expect(resolveImport(rows, [newLine({ ...P('A', 5), quantity: 3 })], true, search)).rejects.toThrow('A: yêu cầu 6, tồn 5.')
    await expect(resolveImport(rows, [], true, async () => [])).rejects.toThrow('Dòng 2: không tìm được một sản phẩm khớp chính xác mã A.')
  })
})

async function chooseCustomer() {
  fireEvent.change(screen.getByLabelText('Khách hàng *'), { target: { value: 'KH0' } })
  fireEvent.click(await screen.findByRole('option', { name: /KH001/ }))
  expect(screen.getByText('KH001 — Khách nội bộ', { selector: 'span' })).toBeTruthy()
}

describe('màn tạo phiếu', () => {
  it('nạp chi nhánh nguồn + nhân viên; chặn khi chưa chọn chi nhánh / chi nhánh gõ sai / chưa có khách / chưa có hàng', async () => {
    wrap(<TransferRequestFormPage />)
    expect(await screen.findByDisplayValue('CN Shop thử — kho K02')).toBeTruthy()
    expect(screen.getByDisplayValue('Nguyễn Văn A')).toBeTruthy()
    const save = screen.getByRole('button', { name: 'Tạo phiếu đề nghị điều chuyển' })
    fireEvent.click(save)
    expect(toast.error).toHaveBeenLastCalledWith('Vui lòng chọn chi nhánh nhận.')
    fireEvent.change(screen.getByLabelText('Gửi tới chi nhánh *'), { target: { value: 'HOT' } })
    expect(screen.getByText('⚠ chưa khớp chi nhánh — chọn từ gợi ý')).toBeTruthy()
    fireEvent.click(save)
    expect(toast.error).toHaveBeenLastCalledWith('Chi nhánh không hợp lệ — chọn lại từ gợi ý.')
    fireEvent.change(screen.getByLabelText('Gửi tới chi nhánh *'), { target: { value: 'HOTGS - Kho tổng' } })
    expect(screen.getByText('Kho tổng — mã "HOTGS" (sẽ hiện ở "Gửi đến")')).toBeTruthy()
    fireEvent.click(save)
    expect(toast.error).toHaveBeenLastCalledWith('Vui lòng chọn Khách hàng cho phiếu.')
    await chooseCustomer()
    fireEvent.click(save)
    expect(toast.error).toHaveBeenLastCalledWith('Vui lòng thêm ít nhất 1 sản phẩm hợp lệ.')
    expect(savedRequests).toHaveLength(0)
  })

  it('quét mã vạch khớp duy nhất → thêm ngay; tìm tên → danh sách xếp tồn giảm dần; hàng hết tồn báo lỗi; SL kéo về tồn', async () => {
    wrap(<TransferRequestFormPage />)
    const search = await screen.findByLabelText('Ô tìm sản phẩm')
    fireEvent.change(search, { target: { value: '8930001' } })
    await waitFor(() => expect(screen.getByText('Sữa bột A 800g')).toBeTruthy())
    expect(screen.getByText('Tổng số dòng:').textContent).toContain('1')
    expect((screen.getByLabelText('Số lượng dòng 1') as HTMLInputElement).value).toBe('1')
    fireEvent.change(screen.getByLabelText('Số lượng dòng 1'), { target: { value: '99' } })
    expect((screen.getByLabelText('Số lượng dòng 1') as HTMLInputElement).value).toBe('25')

    fireEvent.change(search, { target: { value: 'sữa' } })
    const list = await screen.findByRole('listbox', { name: 'Kết quả tìm sản phẩm' })
    const names = within(list).getAllByRole('option').map((o) => o.textContent ?? '')
    expect(names[0]).toContain('Sữa nước B 180ml') // tồn 120 đứng đầu
    fireEvent.change(search, { target: { value: 'bỉm' } })
    fireEvent.click(await screen.findByRole('option', { name: /Bỉm C size M/ }))
    expect(toast.error).toHaveBeenLastCalledWith('Sản phẩm này hiện đã hết tồn, không thể điều chuyển.')
  })

  it('lưu: gửi đúng thân phiếu như trang cũ, báo "Đã tạo phiếu …", đóng tab form và mở tab danh sách', async () => {
    inTabHost()
    pageTabs.open('Tạo / sửa đề nghị chuyển kho', { route: 'transfer-request-form' })
    wrap(<TransferRequestFormPage />)
    fireEvent.change(await screen.findByLabelText('Gửi tới chi nhánh *'), { target: { value: 'CNTEST - Chi nhánh thử' } })
    await chooseCustomer()
    fireEvent.change(screen.getByLabelText('Ghi chú phiếu'), { target: { value: ' Gấp ' } })
    fireEvent.change(screen.getByLabelText('Ô tìm sản phẩm'), { target: { value: '100021002' } })
    await screen.findByText('Sữa nước B 180ml')
    fireEvent.change(screen.getByLabelText('Số lượng dòng 1'), { target: { value: '12' } })
    fireEvent.change(screen.getByLabelText('Số lô dòng 1'), { target: { value: 'L9' } })
    fireEvent.change(screen.getByLabelText('Hạn dùng dòng 1'), { target: { value: '2027-01-31' } })
    fireEvent.click(screen.getByRole('button', { name: 'Tạo phiếu đề nghị điều chuyển' }))
    await waitFor(() => expect(toast.success).toHaveBeenCalledWith('Đã tạo phiếu PCSH-261125-T900'))
    expect(savedRequests[0]!.body).toEqual({
      htsoft_srid_to: 'SR02', htsoft_branch_to_code: 'CNTEST', htsoft_branch_to_name: 'Chi nhánh thử', htsoft_kh_code: 'KH001', htsoft_kh_name: 'Khách nội bộ',
      htsoft_reason_code: 'XCKho', note: 'Gấp',
      items: [{ sku: '100021002', name: 'Sữa nước B 180ml', unit: 'Hộp', unit_price: 9000, amount: 108000, quantity: 12, note: '', lot_no: 'L9', exp_date: '2027-01-31' }],
    })
    const tabs = pageTabs.get().tabs
    expect(tabs.map((t) => t.route)).toEqual(['transfer-requests'])
    expect(pageTabs.get().active).toBe(tabs[0]!.id)
  })

  it('máy chủ từ chối (kiểm lại tồn) → hiện đúng câu của handler, không rời form', async () => {
    server.use(http.post(wpRestUrl('/transfer-requests'), () => HttpResponse.json({ code: 'transfer_request_create_failed', message: 'Sản phẩm 100021001 chỉ còn 0, không thể điều chuyển 1.', data: { status: 422 } }, { status: 422 })))
    wrap(<TransferRequestFormPage />)
    fireEvent.change(await screen.findByLabelText('Gửi tới chi nhánh *'), { target: { value: 'HOTGS - Kho tổng' } })
    await chooseCustomer()
    fireEvent.change(screen.getByLabelText('Ô tìm sản phẩm'), { target: { value: '100021001' } })
    await screen.findByText('Sữa bột A 800g')
    fireEvent.click(screen.getByRole('button', { name: 'Tạo phiếu đề nghị điều chuyển' }))
    await waitFor(() => expect(toast.error).toHaveBeenCalledWith('Sản phẩm 100021001 chỉ còn 0, không thể điều chuyển 1.'))
    expect(screen.getByRole('button', { name: 'Tạo phiếu đề nghị điều chuyển' })).not.toBeDisabled()
  })

  it('nhập Excel: đọc file, xem trước, đồng ý nhập → thêm dòng theo danh mục', async () => {
    wrap(<TransferRequestFormPage />)
    fireEvent.click(await screen.findByRole('button', { name: /Nhập Excel/ }))
    const dialog = await screen.findByRole('dialog')
    const ws = XLSX.utils.aoa_to_sheet([['Mã hàng', 'Tên hàng', 'Số lượng', 'Ghi chú', 'Số lô', 'Hạn dùng'], ['100021013', '', 2, 'nhập file', 'L5', '30/06/2027']])
    const wb = XLSX.utils.book_new()
    XLSX.utils.book_append_sheet(wb, ws, 'Nhap lieu')
    const buf = XLSX.write(wb, { type: 'array', bookType: 'xlsx' }) as ArrayBuffer
    fireEvent.change(within(dialog).getByLabelText('Chọn file Excel'), { target: { files: [new File([buf], 'nhap.xlsx')] } })
    expect(await within(dialog).findByText('Đã đọc 1 dòng. Bấm Đồng ý nhập để đối chiếu tồn kho.')).toBeTruthy()
    expect(within(dialog).getByText('Sẵn sàng nhập')).toBeTruthy()
    fireEvent.click(within(dialog).getByRole('button', { name: 'Đồng ý nhập' }))
    await waitFor(() => expect(toast.success).toHaveBeenCalledWith('Đã nhập 1 dòng sản phẩm từ Excel.'))
    expect(screen.getByText('Sữa bột A 400g')).toBeTruthy()
    expect((screen.getByLabelText('Số lượng dòng 1') as HTMLInputElement).value).toBe('2')
    expect((screen.getByLabelText('Hạn dùng dòng 1') as HTMLInputElement).value).toBe('2027-06-30')
  })
})

describe('màn sửa phiếu', () => {
  it('nạp phiếu 71 (đầu phiếu + dòng, tồn hiện tại), lưu thay đổi → POST /transfer-requests/71', async () => {
    requestFormTarget.set(71)
    wrap(<TransferRequestFormPage />)
    expect(await screen.findByText('Sửa phiếu đề nghị điều chuyển')).toBeTruthy()
    expect(await screen.findByText('Sữa nước B 180ml')).toBeTruthy()
    expect((screen.getByLabelText('Số lượng dòng 2') as HTMLInputElement).value).toBe('20')
    expect(screen.getByText('KH001 — Khách nội bộ', { selector: 'span' })).toBeTruthy()
    // Chi nhánh đã lưu (2001 - CN Vĩnh Tường) không còn trong danh mục → như trang cũ: phải chọn lại.
    expect(screen.getByDisplayValue('2001 - CN Vĩnh Tường')).toBeTruthy()
    const save = screen.getByRole('button', { name: 'Lưu thay đổi' })
    fireEvent.click(save)
    expect(toast.error).toHaveBeenLastCalledWith('Chi nhánh không hợp lệ — chọn lại từ gợi ý.')
    fireEvent.change(screen.getByLabelText('Gửi tới chi nhánh *'), { target: { value: 'HOTGS - Kho tổng' } })
    fireEvent.change(screen.getByLabelText('Số lượng dòng 1'), { target: { value: '5' } })
    fireEvent.click(save)
    await waitFor(() => expect(toast.success).toHaveBeenCalledWith('Đã cập nhật phiếu.'))
    expect(savedRequests[0]!.id).toBe(71)
    expect(savedRequests[0]!.body.items.map((i) => [i.sku, i.quantity, i.lot_no, i.exp_date])).toEqual([
      ['100021001', 5, 'L01', '2027-06-30'],
      ['100021002', 20, '', ''],
    ])
  })

  it('phiếu không còn sửa được → báo lỗi, khoá nút lưu', async () => {
    requestFormTarget.set(72)
    wrap(<TransferRequestFormPage />)
    expect(await screen.findByText('Phiếu không còn đủ điều kiện để sửa.')).toBeTruthy()
    expect(screen.getByRole('button', { name: 'Lưu thay đổi' })).toBeDisabled()
  })
})

describe('danh sách đề nghị mở form React', () => {
  it('"Tạo phiếu mới" / "Sửa" mở tab màn React transfer-request-form, phiếu sửa qua requestFormTarget', async () => {
    inTabHost()
    wrap(<TransferRequestsPage />)
    fireEvent.click(await screen.findByRole('button', { name: /Tạo phiếu mới/ }))
    expect(pageTabs.get().tabs.map((t) => t.route)).toEqual(['transfer-request-form'])
    expect(requestFormTarget.get().editId).toBe(0)
    fireEvent.click(await screen.findByRole('button', { name: /Sửa/ }))
    expect(requestFormTarget.get().editId).toBe(71)
    expect(pageTabs.get().tabs).toHaveLength(1)
  })
})

// Một tab form dùng chung: form có thay đổi chưa lưu thì danh sách hỏi lại trước khi mở phiếu khác.
describe('cờ form chưa lưu', () => {
  it('mở form chưa sửa gì → không bật cờ; thêm hàng → bật cờ; đóng form → tắt cờ', async () => {
    const { unmount } = wrap(<TransferRequestFormPage />)
    const search = await screen.findByLabelText('Ô tìm sản phẩm')
    expect(requestFormTarget.isDirty()).toBe(false)
    fireEvent.change(search, { target: { value: '8930001' } })
    await waitFor(() => expect(screen.getByText('Sữa bột A 800g')).toBeTruthy())
    await waitFor(() => expect(requestFormTarget.isDirty()).toBe(true))
    unmount()
    expect(requestFormTarget.isDirty()).toBe(false)
  })

  it('danh sách: form đang dở → bấm "Tạo phiếu mới" hỏi lại, đồng ý mới mở', async () => {
    inTabHost()
    requestFormTarget.setDirty(true)
    wrap(<TransferRequestsPage />)
    fireEvent.click(await screen.findByRole('button', { name: /Tạo phiếu mới/ }))
    const ask = await screen.findByRole('alertdialog', { name: 'Bỏ phiếu đang soạn?' })
    expect(pageTabs.get().tabs.some((t) => t.key === 'react:transfer-request-form')).toBe(false)
    fireEvent.click(within(ask).getByRole('button', { name: 'Bỏ và mở phiếu khác' }))
    await waitFor(() => expect(pageTabs.get().tabs.some((t) => t.key === 'react:transfer-request-form')).toBe(true))
    expect(requestFormTarget.isDirty()).toBe(false)
  })
})
