// [2026-11-25 Võ Hoàng] Kiểm màn "Tạo / sửa đề nghị chuyển kho" trên REST giả tgs-pos/v1 (wpDeNghi + wpKhoChuyen) (đóng góp)
import { MemoryRouter } from 'react-router-dom'
import type { ReactNode } from 'react'
import { act, fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { http, HttpResponse } from 'msw'
import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import * as XLSX from 'xlsx'
import { wpRestUrl } from '@/api/wpRest'
import { LegacyPageTabs } from '@/features/sale/legacy/LegacyHeader'
import { PageTabHost } from '@/features/sale/legacy/PageTabHost'
import { PageTabContext, pageTabs, type PageTab } from '@/features/sale/legacy/pageTabs'
import { resetKhoChuyenFake } from '@/mocks/handlers/group-b/wpKhoChuyen'
import { resetWpDeNghiFake, savedRequests } from '@/mocks/handlers/group-b/wpDeNghi'
import { server } from '@/mocks/node'
import {
  filterBranches, headerFromDetail, importDate, importNumber, newLine, openFormTab, parseImportSheet, pickProduct, requestInput, resolveBranch, resolveImport,
  collectItems, linePrice, maxQty, setQty, setUnit, submitProblem, type FormHeader,
} from './requestForm'
import TransferRequestFormPage from './TransferRequestFormPage'
import ChuyenKhoPage from './ChuyenKhoPage'

const toast = vi.hoisted(() => ({ success: vi.fn(), error: vi.fn(), info: vi.fn() }))
vi.mock('sonner', () => ({ toast }))

beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
afterAll(() => server.close())
beforeEach(() => {
  resetKhoChuyenFake()
  resetWpDeNghiFake()
  pageTabs.reset()
})
afterEach(() => {
  server.resetHandlers()
  vi.clearAllMocks()
  document.querySelector('div#pos-page-tab-host')?.remove() // chỉ khung giả; khung thật (section) do React gỡ
})

const wrap = (ui: ReactNode, path = '/') =>
  render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter initialEntries={[path]}>{ui}</MemoryRouter></QueryClientProvider>)

/** Giả khung tab của máy bán (lưu xong thì đóng tab form, mở tab danh sách). */
function inTabHost() {
  const host = document.createElement('div')
  host.id = 'pos-page-tab-host'
  document.body.appendChild(host)
}

/** Mở tab form của phiếu (0 = phiếu mới) rồi vẽ màn trong tab đó (như PageTabHost). */
function formInTab(editId: number, code?: string) {
  inTabHost()
  openFormTab(editId, code)
  const tab = pageTabs.get().tabs.find((t) => t.key === `react:transfer-request-form:${editId || 'new'}`) as PageTab
  wrap(
    <PageTabContext.Provider value={tab}>
      <TransferRequestFormPage />
    </PageTabContext.Provider>,
  )
  return tab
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

  // [2026-12-03 Võ Hoàng] Chọn ĐVT như bảng bán (chốt 03/12): SL theo ĐVT đang chọn, tồn / giới hạn quy đổi, gửi máy chủ theo đơn vị nhỏ nhất (đóng góp)
  it('ĐVT: đơn vị nhỏ nhất đứng đầu; đổi sang Lốc thì tối đa = tồn / tỉ lệ; giá trọn ĐVT; lưu quy SL về đơn vị nhỏ nhất', () => {
    const units = [{ unit: 'Thùng', ratio: 48, price: 1_000_000 }, { unit: 'Lốc', ratio: 4, price: null }, { unit: 'Hộp', ratio: 1, price: 25_000 }]
    const line = newLine({ sku: 'S1', name: 'Sữa', unit: 'Hộp', unit_price: 25_000, qty: 30, units, quantity: 1 })
    expect(line.units.map((u) => u.unit)).toEqual(['Hộp', 'Lốc', 'Thùng'])
    expect(line).toMatchObject({ unit: 'Hộp', ratio: 1, baseUnit: 'Hộp' })
    let ls = setUnit([line], line.key, 'Lốc')
    expect(ls[0]).toMatchObject({ unit: 'Lốc', ratio: 4, quantity: '1' })
    expect(maxQty(ls, ls[0]!)).toBe(7)
    expect(linePrice(ls[0]!)).toBe(100_000)
    ls = setQty(ls, line.key, '9')
    expect(ls[0]!.quantity).toBe('7')
    expect(collectItems(ls)).toEqual([expect.objectContaining({ sku: 'S1', unit: 'Hộp', quantity: 28, unit_price: 25_000, amount: 700_000 })])
    // Đổi sang Thùng (48 > tồn 30): SL kéo về 0
    ls = setUnit(ls, line.key, 'Thùng')
    expect(ls[0]).toMatchObject({ ratio: 48, quantity: '0' })
    expect(linePrice(ls[0]!)).toBe(1_000_000)
    // Dòng thứ hai cùng mã: giới hạn trừ phần dòng đầu đã lấy (theo đơn vị nhỏ nhất)
    const a = setQty(setUnit([line], line.key, 'Lốc'), line.key, '5')[0]!
    const b = newLine({ sku: 'S1', unit: 'Hộp', qty: 30, units })
    expect(maxQty([a, b], b)).toBe(10)
    // Không có ĐVT trong danh mục (POS cũ / website) → chỉ một ĐVT
    expect(newLine({ sku: 'S2', unit: 'Gói', qty: 3 }).units).toEqual([{ unit: 'Gói', ratio: 1, price: null }])
  })

  it('kiểm trước khi lưu: đúng thứ tự và câu của trang cũ', () => {
    const line = newLine({ ...P('A', 5), quantity: 1 })
    expect(submitProblem(H({ branch: null, branchText: 'xyz' }), [line])).toBe('Chi nhánh không hợp lệ — chọn lại từ gợi ý.')
    expect(submitProblem(H({ branch: null, branchText: '' }), [line])).toBe('Vui lòng chọn chi nhánh nhận.')
    expect(submitProblem(H({ khCode: '', khName: '' }), [line])).toBeNull() // khách không bắt buộc (26/11)
    expect(submitProblem(H(), [{ ...line, quantity: '0' }])).toBe('Vui lòng thêm ít nhất 1 sản phẩm hợp lệ.')
    expect(submitProblem(H(), [{ ...line, quantity: '6' }])).toBe('Số lượng điều chuyển không được vượt quá tồn hiện tại.')
    expect(submitProblem(H(), [line])).toBeNull()
  })

  it('chi nhánh nhận: khớp nhãn hoặc đúng mã, lọc không dấu theo tên / mã, phiếu sửa khớp theo mã khi tên đổi, gửi website nhận', () => {
    const list = [
      { srid: 'SR01', code: 'CN01', name: 'Chi nhánh 01', blog_id: 0, is_parent: true },
      { srid: 'TEST-CN03', code: 'CN03', name: 'Shop Đống Đa', blog_id: 3 },
    ]
    expect(resolveBranch(list, 'CN03 - Shop Đống Đa')?.srid).toBe('TEST-CN03')
    expect(resolveBranch(list, ' cn03 ')?.srid).toBe('TEST-CN03')
    expect(resolveBranch(list, 'CN0')).toBeNull()
    expect(filterBranches(list, 'dong').map((b) => b.code)).toEqual(['CN03'])
    expect(filterBranches(list, 'chi 01').map((b) => b.code)).toEqual(['CN01'])
    expect(filterBranches(list, '')).toHaveLength(2)
    const h = headerFromDetail({ header: { htsoft_branch_to_code: 'CN03', htsoft_branch_to_name: 'Tên cũ', htsoft_kh_code: '' }, items: [] } as never, list)
    expect([h.branchText, h.branch?.srid]).toEqual(['CN03 - Shop Đống Đa', 'TEST-CN03'])
    expect(requestInput(h, [newLine({ ...P('A', 5), quantity: 1 })])).toMatchObject({ htsoft_srid_to: 'TEST-CN03', receive_blog_id: 3, htsoft_kh_code: '' })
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
  fireEvent.change(screen.getByLabelText('Khách hàng'), { target: { value: 'KH0' } })
  fireEvent.click(await screen.findByRole('option', { name: /KH001/ }))
  expect(screen.getByText('KH001 — Khách nội bộ', { selector: 'span' })).toBeTruthy()
}

describe('màn tạo phiếu', () => {
  it('nạp chi nhánh nguồn + nhân viên; chặn khi chưa chọn chi nhánh / chi nhánh gõ sai / chưa có hàng (khách không bắt buộc)', async () => {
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
    expect(screen.getByText('Kho tổng — mã "HOTGS"')).toBeTruthy()
    fireEvent.click(save)
    expect(toast.error).toHaveBeenLastCalledWith('Vui lòng thêm ít nhất 1 sản phẩm hợp lệ.')
    expect(savedRequests).toHaveLength(0)
  })

  it('quét mã vạch khớp duy nhất → thêm ngay; tìm tên → danh sách xếp tồn giảm dần; hàng hết tồn báo lỗi; SL kéo về tồn', async () => {
    wrap(<TransferRequestFormPage />)
    const search = await screen.findByLabelText('Ô tìm sản phẩm')
    fireEvent.change(search, { target: { value: '8930001' } })
    await waitFor(() => expect(screen.getByText('Sữa bột A 800g')).toBeTruthy())
    expect(screen.getAllByLabelText(/^Số lượng dòng/)).toHaveLength(1)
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
    pageTabs.open('Đơn hàng', { route: 'orders' })
    formInTab(0)
    fireEvent.change(await screen.findByLabelText('Gửi tới chi nhánh *'), { target: { value: 'CNTEST - Chi nhánh thử' } })
    await chooseCustomer()
    fireEvent.change(screen.getByLabelText('Ghi chú phiếu'), { target: { value: ' Gấp ' } })
    fireEvent.change(screen.getByLabelText('Ô tìm sản phẩm'), { target: { value: '100021002' } })
    await screen.findByText('Sữa nước B 180ml')
    fireEvent.change(screen.getByLabelText('Số lượng dòng 1'), { target: { value: '12' } })
    // NT-BH-131: không còn ô gõ số lô / hạn dùng — chưa nối kế toán thì Tự động (sổ lấy lô hạn gần trước).
    expect(screen.queryByLabelText('Số lô dòng 1')).toBeNull()
    expect(screen.getByRole('button', { name: 'Chọn lô dòng 1' })).toBeDisabled()
    fireEvent.click(screen.getByRole('button', { name: 'Tạo phiếu đề nghị điều chuyển' }))
    await waitFor(() => expect(toast.success).toHaveBeenCalledWith('Đã tạo phiếu PCSH-261125-T900'))
    expect(savedRequests[0]!.body).toEqual({
      htsoft_srid_to: 'SR02', htsoft_branch_to_code: 'CNTEST', htsoft_branch_to_name: 'Chi nhánh thử', htsoft_kh_code: 'KH001', htsoft_kh_name: 'Khách nội bộ',
      htsoft_reason_code: 'XCKho', note: 'Gấp', receive_blog_id: 0,
      items: [{ sku: '100021002', name: 'Sữa nước B 180ml', unit: 'Hộp', unit_price: 9000, amount: 108000, quantity: 12, note: '', lot_no: '', exp_date: '' }],
    })
    // Chỉ đóng tab form của chính nó; tab khác giữ nguyên.
    const tabs = pageTabs.get().tabs
    expect(tabs.map((t) => t.route)).toEqual(['orders', 'internal-transfers'])
    expect(pageTabs.get().active).toBe(tabs[1]!.id)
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

  // [2026-11-26 Võ Hoàng] Chốt 26/11: hộp chọn chi nhánh có tìm, khách không bắt buộc, tồn kế toán không đọc được thì báo lỗi (đóng góp)
  it('"Gửi tới chi nhánh": bấm mở danh sách (tên + mã), gõ không dấu để lọc, ↑↓ Enter chọn, Esc đóng; lưu không cần khách, gửi website nhận', async () => {
    wrap(<TransferRequestFormPage />)
    const box = await screen.findByRole('combobox', { name: 'Gửi tới chi nhánh *' })
    // [2026-12-03 Võ Hoàng] bỏ câu giải thích cơ cấu dưới ô (chốt 03/12) (đóng góp)
    expect(screen.queryByText(/Theo cơ cấu tổ chức bên kế toán/)).toBeNull()
    fireEvent.click(box)
    let list = screen.getByRole('listbox', { name: 'Danh sách chi nhánh nhận' })
    expect(within(list).getAllByRole('option').map((o) => o.textContent)).toEqual(['Kho tổng(cấp trên)HOTGS', 'Chi nhánh thửCNTEST', 'Cửa hàng Đống ĐaCN03'])
    fireEvent.keyDown(box, { key: 'Escape' })
    expect(screen.queryByRole('listbox', { name: 'Danh sách chi nhánh nhận' })).toBeNull()
    fireEvent.change(box, { target: { value: 'dong da' } })
    list = screen.getByRole('listbox', { name: 'Danh sách chi nhánh nhận' })
    expect(within(list).getAllByRole('option').map((o) => o.textContent)).toEqual(['Cửa hàng Đống ĐaCN03'])
    fireEvent.change(box, { target: { value: 'cn' } })
    expect(within(screen.getByRole('listbox', { name: 'Danh sách chi nhánh nhận' })).getAllByRole('option')).toHaveLength(2)
    fireEvent.keyDown(box, { key: 'ArrowDown' })
    expect(within(screen.getByRole('listbox', { name: 'Danh sách chi nhánh nhận' })).getByRole('option', { selected: true }).textContent).toContain('CN03')
    fireEvent.keyDown(box, { key: 'Enter' })
    expect((box as HTMLInputElement).value).toBe('CN03 - Cửa hàng Đống Đa')
    expect(screen.queryByRole('listbox', { name: 'Danh sách chi nhánh nhận' })).toBeNull()
    // [2026-12-03 Võ Hoàng] chọn xong chi nhánh → con trỏ sang ô tìm sản phẩm (đóng góp)
    await waitFor(() => expect(document.activeElement).toBe(screen.getByLabelText('Ô tìm sản phẩm')))
    expect(screen.getByText('Cửa hàng Đống Đa — mã "CN03"')).toBeTruthy()
    fireEvent.change(screen.getByLabelText('Ô tìm sản phẩm'), { target: { value: '100021013' } })
    await screen.findByText('Sữa bột A 400g')
    fireEvent.click(screen.getByRole('button', { name: 'Tạo phiếu đề nghị điều chuyển' }))
    await waitFor(() => expect(toast.success).toHaveBeenCalledWith('Đã tạo phiếu PCSH-261125-T900'))
    expect(savedRequests[0]!.body).toMatchObject({ htsoft_srid_to: 'SR03', htsoft_branch_to_code: 'CN03', htsoft_branch_to_name: 'Cửa hàng Đống Đa', receive_blog_id: 3, htsoft_kh_code: '', htsoft_kh_name: '' })
  })

  it('bấm chuột chọn chi nhánh; kế toán không trả lời cơ cấu → máy chủ trả danh mục website kèm câu báo', async () => {
    server.use(
      http.get(wpRestUrl('/transfer-requests/form-options'), () =>
        HttpResponse.json({
          current_blog_id: 2, current_shop_name: 'Shop thử', source_branch: 'CN Shop thử', source_kho: 'K02', nv_mapped: true, nv_name: 'Nguyễn Văn A',
          branches: [{ srid: 'SR09', code: '2001', name: 'CN Vĩnh Tường', blog_id: 0 }], branches_source: 'website',
          branches_note: 'Không đọc được cơ cấu chi nhánh bên kế toán (hết giờ chờ) — đang dùng danh mục chi nhánh của website.', stock_source: 'ketoan',
          reasons: [{ code: 'XCKho', label: 'Xuất chuyển kho' }],
        }),
      ),
    )
    wrap(<TransferRequestFormPage />)
    const box = await screen.findByRole('combobox', { name: 'Gửi tới chi nhánh *' })
    expect(screen.getByText(/đang dùng danh mục chi nhánh của website/)).toBeTruthy()
    expect(screen.queryByText(/Theo cơ cấu tổ chức bên kế toán/)).toBeNull()
    fireEvent.click(box)
    fireEvent.click(screen.getByRole('option', { name: /CN Vĩnh Tường/ }))
    expect((box as HTMLInputElement).value).toBe('2001 - CN Vĩnh Tường')
  })

  it('tồn kế toán không đọc được → ô tìm hàng báo rõ lỗi, không thêm dòng', async () => {
    server.use(http.get(wpRestUrl('/transfer-requests/products'), () => HttpResponse.json({ code: 'transfer_request_products_failed', message: 'Không đọc được tồn kho bên kế toán. Không kết nối được phần mềm kế toán: hết giờ chờ', data: { status: 503 } }, { status: 503 })))
    wrap(<TransferRequestFormPage />)
    fireEvent.change(await screen.findByLabelText('Ô tìm sản phẩm'), { target: { value: '100021001' } })
    expect((await screen.findByRole('alert')).textContent).toBe('Không đọc được tồn kho bên kế toán. Không kết nối được phần mềm kế toán: hết giờ chờ')
    expect(screen.queryAllByLabelText(/^Số lượng dòng/)).toHaveLength(0)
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
    expect(screen.getByTestId('lo-cell').textContent).toBe('L5 · HSD 30/06/2027')
  })
})

describe('màn sửa phiếu', () => {
  it('nạp phiếu 71 (đầu phiếu + dòng, tồn hiện tại), lưu thay đổi → POST /transfer-requests/71', async () => {
    formInTab(71, 'DN2611-0001')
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

  it('sửa phiếu: không đọc được tồn (kế toán) → không mở form sửa, khoá nút lưu', async () => {
    server.use(http.get(wpRestUrl('/transfer-requests/products'), () => HttpResponse.json({ code: 'transfer_request_products_failed', message: 'Không đọc được tồn kho bên kế toán.', data: { status: 503 } }, { status: 503 })))
    formInTab(71, 'DN2611-0001')
    expect(await screen.findByText('Không đọc được tồn kho bên kế toán.')).toBeTruthy()
    expect(screen.getByRole('button', { name: 'Lưu thay đổi' })).toBeDisabled()
  })

  it('phiếu không còn sửa được → báo lỗi, khoá nút lưu', async () => {
    formInTab(72)
    expect(await screen.findByText('Phiếu không còn đủ điều kiện để sửa.')).toBeTruthy()
    expect(screen.getByRole('button', { name: 'Lưu thay đổi' })).toBeDisabled()
  })
})

// [2026-12-02 Võ Hoàng] Màn "Phiếu chuyển kho": "Tạo đề nghị" / "Sửa" mở form trong MODAL (như "Tạo phiếu xuất điều chỉnh mới"), không mở
// tab form; lưu xong đóng modal, danh sách làm mới. Tab / đường dẫn transfer-request-form cũ vẫn chạy (các test ở trên) (đóng góp)
describe('màn Phiếu chuyển kho mở form đề nghị trong modal', () => {
  it('"Tạo đề nghị" → modal "Tạo phiếu đề nghị điều chuyển" (không mở tab); nút X đóng modal', async () => {
    inTabHost()
    wrap(<ChuyenKhoPage />)
    fireEvent.click(await screen.findByRole('button', { name: /Tạo đề nghị/ }))
    const dlg = await screen.findByRole('dialog', { name: 'Tạo phiếu đề nghị điều chuyển' })
    expect(await within(dlg).findByDisplayValue('CN Shop thử — kho K02')).toBeTruthy()
    expect(pageTabs.get().tabs).toHaveLength(0)
    // Esc trong ô nhập (đóng gợi ý) không đóng modal — không mất phần đang soạn.
    fireEvent.keyDown(within(dlg).getByLabelText('Ô tìm sản phẩm'), { key: 'Escape' })
    expect(screen.getByRole('dialog', { name: 'Tạo phiếu đề nghị điều chuyển' })).toBeTruthy()
    fireEvent.click(within(dlg).getByRole('button', { name: 'Close' }))
    await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull())
    expect(savedRequests).toHaveLength(0)
  })

  // [2026-12-03 Võ Hoàng] form chung với Tạo phiếu xuất điều chỉnh: 2 block, ô chỉ đọc xám, mở hộp không focus ô đầu (đóng góp)
  it('modal tạo đề nghị: 2 block "Thông tin phiếu" | "Tìm sản phẩm"; ô chỉ đọc nền xám; mở không đặt con trỏ vào ô nào; chọn chi nhánh → con trỏ sang ô tìm', async () => {
    inTabHost()
    wrap(<ChuyenKhoPage />)
    fireEvent.click(await screen.findByRole('button', { name: /Tạo đề nghị/ }))
    const dlg = await screen.findByRole('dialog', { name: 'Tạo phiếu đề nghị điều chuyển' })
    const src = (await within(dlg).findByDisplayValue('CN Shop thử — kho K02')) as HTMLInputElement
    const info = within(dlg).getByRole('region', { name: 'Thông tin phiếu' })
    const search = within(dlg).getByRole('region', { name: 'Tìm sản phẩm' })
    expect(within(search).getByLabelText('Ô tìm sản phẩm')).toBeTruthy()
    expect(within(search).getByRole('button', { name: /Nhập Excel/ })).toBeTruthy()
    expect(within(search).getByText(/Cho phép trùng mã hàng/)).toBeTruthy()
    for (const label of ['Chi nhánh gửi (nguồn)', 'Nhân viên']) {
      const el = within(info).getByLabelText(label) as HTMLInputElement
      expect(el.readOnly).toBe(true)
      expect(el.className).toContain('bg-muted')
    }
    expect(within(info).getByLabelText('Gửi tới chi nhánh *').className).not.toContain('bg-muted')
    expect(document.activeElement).toBe(dlg)
    expect(document.activeElement).not.toBe(src)
    fireEvent.click(within(info).getByLabelText('Gửi tới chi nhánh *'))
    fireEvent.click(await within(dlg).findByRole('option', { name: /Kho tổng/ }))
    await waitFor(() => expect(document.activeElement).toBe(within(search).getByLabelText('Ô tìm sản phẩm')))
  })

  it('lưu trong modal → báo "Đã tạo phiếu …", đóng modal, danh sách tải lại; không mở tab nào', async () => {
    inTabHost()
    let lists = 0
    server.events.on('request:start', ({ request }) => {
      if (request.method === 'GET' && /\/transfer-requests(\?|$)/.test(request.url)) lists++
    })
    wrap(<ChuyenKhoPage />)
    fireEvent.click(await screen.findByRole('button', { name: /Tạo đề nghị/ }))
    const dlg = await screen.findByRole('dialog', { name: 'Tạo phiếu đề nghị điều chuyển' })
    fireEvent.change(await within(dlg).findByLabelText('Gửi tới chi nhánh *'), { target: { value: 'HOTGS - Kho tổng' } })
    fireEvent.change(within(dlg).getByLabelText('Ô tìm sản phẩm'), { target: { value: '100021002' } })
    await within(dlg).findByText('Sữa nước B 180ml')
    fireEvent.change(within(dlg).getByLabelText('Ghi chú phiếu'), { target: { value: 'Giữ khi lưu lỗi' } })
    const before = lists
    let failSave!: () => void
    const pending = new Promise<void>(resolve => { failSave = resolve })
    server.use(http.post(wpRestUrl('/transfer-requests'), async () => {
      await pending
      return HttpResponse.json({ code: 'invalid_stock', message: 'Dữ liệu tồn kho đã thay đổi.' }, { status: 422 })
    }, { once: true }))
    const submit = within(dlg).getByRole('button', { name: 'Tạo phiếu đề nghị điều chuyển' })
    act(() => {
      fireEvent.click(submit)
      fireEvent.click(submit)
    })
    expect(submit).toBeDisabled()
    fireEvent.click(within(dlg).getByRole('button', { name: 'Close' }))
    expect(dlg).toBeInTheDocument()
    failSave()
    await waitFor(() => expect(toast.error).toHaveBeenCalledWith('Dữ liệu tồn kho đã thay đổi.'))
    expect(submit).toBeEnabled()
    expect(savedRequests).toHaveLength(0)
    expect(within(dlg).getByLabelText('Ghi chú phiếu')).toHaveValue('Giữ khi lưu lỗi')
    expect(within(dlg).getByText('Sữa nước B 180ml')).toBeInTheDocument()
    fireEvent.click(submit)
    await waitFor(() => expect(toast.success).toHaveBeenCalledWith('Đã tạo phiếu PCSH-261125-T900'))
    await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull())
    expect(savedRequests).toHaveLength(1)
    await waitFor(() => expect(lists).toBeGreaterThan(before))
    expect(pageTabs.get().tabs).toHaveLength(0)
    server.events.removeAllListeners()
  })

  it('"Sửa" ở dòng đề nghị → modal sửa phiếu đã nạp sẵn; lưu thay đổi → POST /transfer-requests/71, đóng modal', async () => {
    inTabHost()
    wrap(<ChuyenKhoPage />)
    fireEvent.click(await screen.findByRole('button', { name: /^Sửa$/ }))
    const dlg = await screen.findByRole('dialog', { name: 'Sửa phiếu đề nghị điều chuyển DN2611-0001' })
    expect(await within(dlg).findByText('Sữa nước B 180ml')).toBeTruthy()
    fireEvent.change(within(dlg).getByLabelText('Gửi tới chi nhánh *'), { target: { value: 'HOTGS - Kho tổng' } })
    fireEvent.click(within(dlg).getByRole('button', { name: 'Lưu thay đổi' }))
    await waitFor(() => expect(toast.success).toHaveBeenCalledWith('Đã cập nhật phiếu.'))
    expect(savedRequests[0]!.id).toBe(71)
    await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull())
    expect(pageTabs.get().tabs).toHaveLength(0)
  })

  it('mở thẳng /pos/transfer-request-form?edit_po_id=71 (ngoài máy bán) → nạp phiếu 71', async () => {
    wrap(<TransferRequestFormPage />, '/pos/transfer-request-form/?edit_po_id=71')
    expect(await screen.findByText('Sửa phiếu đề nghị điều chuyển')).toBeTruthy()
    expect(await screen.findByText('Sữa nước B 180ml')).toBeTruthy()
  })

  it('an invalid transfer edit link cannot open a new draft', async () => {
    wrap(<TransferRequestFormPage />, '/pos/transfer-request-form/?edit_po_id=71.2')
    expect(await screen.findByRole('alert')).toHaveTextContent('Mã phiếu đề nghị điều chuyển không hợp lệ.')
    expect(screen.queryByRole('button', { name: 'Tạo phiếu đề nghị điều chuyển' })).toBeNull()
  })
})

// Mỗi phiếu một tab trong máy bán: phần đang soạn của từng tab tách riêng; đóng tab còn thay đổi thì hỏi lại.
// [2026-12-10 Võ Hoàng] thanh tab có tab ghim "Phiếu chuyển kho" (chốt 09/12 đợt 2 mục 3) — đếm tab trang con bỏ qua tab ghim
const unpinned = () => pageTabs.get().tabs.filter((t) => !t.pinned)

describe('form nhiều tab', () => {
  const editable72 = () =>
    server.use(
      http.get(wpRestUrl('/transfer-requests/72'), () =>
        HttpResponse.json({
          header: { po_id: 72, po_code: 'DN2611-0002', status: 'pending', editable: true, htsoft_kh_code: 'KH001', htsoft_kh_name: 'Khách nội bộ', htsoft_reason_code: 'XCKho' },
          items: [{ item_id: 9, product_sku: '100021013', product_name: 'Sữa bột A 400g', unit: 'Hộp', quantity: 3, current_stock: 50, note: '', lot_no: '', exp_date: null }],
        }),
      ),
    )
  const shell = () =>
    wrap(
      <>
        <LegacyPageTabs />
        <PageTabHost />
      </>,
    )
  const tabEl = (label: string) => screen.getByRole('tab', { name: new RegExp(label) })
  const activePanel = () => document.querySelector('.pos-page-tab-host__react.is-active') as HTMLElement

  it('blocks malformed legacy edit links opened as POS tabs', async () => {
    shell()
    act(() => void pageTabs.open('Sửa phiếu', '/pos-transfer-request-create/?edit_po_id=71.2'))
    expect(await within(activePanel()).findByRole('alert')).toHaveTextContent('Mã phiếu đề nghị điều chuyển không hợp lệ.')
    expect(within(activePanel()).queryByRole('button', { name: 'Lưu thay đổi' })).toBeNull()
  })

  it('hai phiếu sửa ở hai tab giữ riêng phần đang sửa khi chuyển qua lại', async () => {
    editable72()
    shell()
    act(() => void openFormTab(71, 'DN2611-0001'))
    const qty71 = await within(activePanel()).findByLabelText('Số lượng dòng 1', {}, { timeout: 3000 })
    fireEvent.change(qty71, { target: { value: '7' } })
    act(() => void openFormTab(72, 'DN2611-0002'))
    await waitFor(() => expect(within(activePanel()).getByText('Sữa bột A 400g')).toBeTruthy())
    fireEvent.change(within(activePanel()).getByLabelText('Số lượng dòng 1'), { target: { value: '2' } })
    fireEvent.click(tabEl('Sửa phiếu DN2611-0001'))
    expect((within(activePanel()).getByLabelText('Số lượng dòng 1') as HTMLInputElement).value).toBe('7')
    fireEvent.click(tabEl('Sửa phiếu DN2611-0002'))
    expect((within(activePanel()).getByLabelText('Số lượng dòng 1') as HTMLInputElement).value).toBe('2')
    const [t71, t72] = unpinned()
    expect(pageTabs.isDirty(t71!.id)).toBe(true)
    expect(pageTabs.isDirty(t72!.id)).toBe(true)
  })

  it('lưu ở một tab chỉ đóng tab đó, tab phiếu kia còn nguyên; danh sách mở ra', async () => {
    editable72()
    shell()
    act(() => void openFormTab(72, 'DN2611-0002'))
    await waitFor(() => expect(within(activePanel()).getByText('Sữa bột A 400g')).toBeTruthy(), { timeout: 3000 })
    fireEvent.change(within(activePanel()).getByLabelText('Số lượng dòng 1'), { target: { value: '3' } })
    act(() => void openFormTab(71, 'DN2611-0001'))
    await within(activePanel()).findByText('Sữa nước B 180ml')
    fireEvent.change(within(activePanel()).getByLabelText('Gửi tới chi nhánh *'), { target: { value: 'HOTGS - Kho tổng' } })
    fireEvent.click(within(activePanel()).getByRole('button', { name: 'Lưu thay đổi' }))
    await waitFor(() => expect(toast.success).toHaveBeenCalledWith('Đã cập nhật phiếu.'))
    expect(savedRequests.map((r) => r.id)).toEqual([71])
    await waitFor(() => expect(pageTabs.get().tabs.map((t) => t.label)).toEqual(['Phiếu chuyển kho', 'Chính sách bán hàng', 'Sửa phiếu DN2611-0002']))
    fireEvent.click(tabEl('Sửa phiếu DN2611-0002'))
    expect((within(activePanel()).getByLabelText('Số lượng dòng 1') as HTMLInputElement).value).toBe('3')
  })

  it('đóng tab chưa sửa gì → đóng luôn; đóng tab còn thay đổi → hỏi lại, Huỷ thì giữ, đồng ý mới đóng', async () => {
    shell()
    act(() => void openFormTab(0))
    const search = await within(activePanel()).findByLabelText('Ô tìm sản phẩm', {}, { timeout: 3000 })
    act(() => void openFormTab(71, 'DN2611-0001'))
    await within(activePanel()).findByText('Sữa nước B 180ml')
    fireEvent.click(screen.getByTitle('Đóng Sửa phiếu DN2611-0001'))
    expect(unpinned().map((t) => t.label)).toEqual(['Phiếu mới'])
    expect(screen.queryByRole('alertdialog')).toBeNull()
    fireEvent.change(search, { target: { value: '8930001' } })
    await waitFor(() => expect(within(activePanel()).getByText('Sữa bột A 800g')).toBeTruthy())
    await waitFor(() => expect(pageTabs.isDirty(unpinned()[0]!.id)).toBe(true))
    fireEvent.click(screen.getByTitle('Đóng Phiếu mới'))
    let ask = await screen.findByRole('alertdialog', { name: 'Đóng Phiếu mới?' })
    fireEvent.click(within(ask).getByRole('button', { name: 'Huỷ' }))
    await waitFor(() => expect(screen.queryByRole('alertdialog')).toBeNull())
    expect(unpinned()).toHaveLength(1)
    fireEvent.click(screen.getByTitle('Đóng Phiếu mới'))
    ask = await screen.findByRole('alertdialog', { name: 'Đóng Phiếu mới?' })
    fireEvent.click(within(ask).getByRole('button', { name: 'Đóng, bỏ thay đổi' }))
    await waitFor(() => expect(unpinned()).toHaveLength(0))
  })
})
