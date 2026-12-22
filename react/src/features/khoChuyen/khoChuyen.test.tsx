import { dmyOf } from '@/shared/ui/dateUtils'
import { fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { http, HttpResponse } from 'msw'
import { MemoryRouter } from 'react-router-dom'
import type { ReactNode } from 'react'
import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import { wpRestUrl } from '@/api/wpRest'
import { tabTarget } from '@/features/sale/legacy/pageTabs'
import { FAKE_KHO_PASSWORD, resetKhoChuyenFake } from '@/mocks/handlers/group-b/wpKhoChuyen'
import { server } from '@/mocks/node'
import InternalTransferReportPage from './InternalTransferReportPage'
import ChuyenKhoPage from './ChuyenKhoPage'
import { transferFocus } from './transferFocus'
import { diffValues, logMatches, receiveLabel, requestItemSheetRows, requestStatus } from './khoChuyen'
import TransferLogPage from './TransferLogPage'

// Các màn kho trên REST giả tgs-pos/v1 (wpKhoChuyen): phiếu chuyển kho (60 phiếu, ±3 ngày), nhật ký, đề nghị, báo cáo.

const excel = vi.hoisted(() => ({ downloadXlsx: vi.fn(async () => {}), fileStamp: () => 'test' }))
vi.mock('@/shared/excel', () => excel)

beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
afterAll(() => server.close())
afterEach(() => {
  server.resetHandlers()
  excel.downloadXlsx.mockClear()
})
beforeEach(() => resetKhoChuyenFake())

const wrap = (ui: ReactNode, path = '/') =>
  render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
    <MemoryRouter initialEntries={[path]}>{ui}</MemoryRouter>
  </QueryClientProvider>)

describe('hàm thuần', () => {
  it('menu "Nhật ký thay đổi" (pos-internal-transfers#nhat-ky) mở màn React riêng; các trang kho có route', () => {
    const O = 'http://localhost'
    expect(tabTarget(`${O}/pos-internal-transfers/#nhat-ky`, O)).toEqual({ route: 'transfer-log' })
    expect(tabTarget(`${O}/pos-internal-transfers/`, O)).toEqual({ route: 'internal-transfers' })
    // [2026-12-02 Võ Hoàng] màn gộp "Chuyển kho": link cũ Đề nghị chuyển kho mở cùng tab với Phiếu chuyển kho
    expect(tabTarget(`${O}/pos-transfer-request/`, O)).toEqual({ route: 'internal-transfers' })
    expect(tabTarget(`${O}/pos-internal-transfer-report`, O)).toEqual({ route: 'internal-transfer-report' })
    // Trang tạo / sửa phiếu đề nghị: màn React, mỗi phiếu một tab (tham số tab = phiếu sửa, phiếu mới = "new").
    expect(tabTarget(`${O}/pos-transfer-request-create/?edit_po_id=7`, O)).toEqual({ route: 'transfer-request-form', param: '7' })
    expect(tabTarget(O + '/pos-transfer-request-create/?edit_po_id=7.2', O)).toEqual({ route: 'transfer-request-form', param: '7.2' })
    expect(tabTarget(`${O}/pos-transfer-request-create/`, O)).toEqual({ route: 'transfer-request-form', param: 'new' })
  })

  it('nhật ký: thay đổi trước → sau như trang cũ, lọc theo nguồn', () => {
    expect(diffValues({ k: 'qty', from: 3, to: 2.5 })).toEqual(['3', '2,5'])
    expect(diffValues({ k: 'add', from: 1, to: 4 })).toEqual(['—', '4'])
    expect(diffValues({ k: 'remove', from: 4, to: null })).toEqual(['4', '0 (bỏ)'])
    expect(diffValues({ k: 'note', from: '', to: 'x' })).toEqual(['(trống)', 'x'])
    const row = { icon: '', tone: 'amber', title: '', actor: 'shop' }
    expect(logMatches(row, 'shop')).toBe(true)
    expect(logMatches(row, 'htsoft')).toBe(false)
    expect(logMatches(row, 'alert')).toBe(true)
  })

  it('đề nghị: nhãn trạng thái, nơi nhận ưu tiên chi nhánh HTsoft', () => {
    expect(requestStatus('PENDING').label).toBe('Chờ duyệt')
    expect(requestStatus('xyz').label).toBe('xyz')
    expect(receiveLabel({ htsoft_branch_to_code: '2001', htsoft_branch_to_name: 'CN A', receive_blog_name: 'Shop' })).toBe('2001 - CN A')
    expect(receiveLabel({ htsoft_branch_to_code: null, htsoft_branch_to_name: '', receive_blog_name: 'Shop' })).toBe('Shop')
  })

  // [2026-12-04 04:56 PM Võ Hoàng] Excel chi tiết đề nghị không có cột / số tồn (tồn shop gửi) — kể cả khi dữ liệu cũ còn mang (đóng góp)
  it('Excel chi tiết đề nghị: không cột "Tồn lúc tạo", không số tồn', () => {
    const rows = requestItemSheetRows([{ item_id: 1, product_sku: 'A1', product_name: 'Sữa A', unit: 'Hộp', quantity: 3, current_stock: 373, note: '', lot_no: '', exp_date: null }])
    expect(rows[0]).toEqual(['#', 'SKU', 'Tên sản phẩm', 'ĐVT CB', 'SL ĐVT CB', 'Ghi chú', 'Số lô', 'Hạn dùng'])
    expect(rows[1]).toEqual([1, 'A1', 'Sữa A', 'Hộp', 3, '', '', ''])
    expect(rows.flat()).not.toContain(373)
  })
})

// [2026-12-02 Võ Hoàng] Màn "Chuyển kho" (gộp, theo luồng) trên sổ website giả: shop chưa nối kế toán — đề nghị và phiếu là hai loại
// dòng riêng (sổ website không có khoá nối), thao tác như hai màn cũ.
describe('màn Chuyển kho (shop chưa nối kế toán)', () => {
  const row = async (code: string) => (await screen.findByText(code)).closest('tr')!

  it('một danh sách: đề nghị (Phiếu CK = —) + phiếu (Đề nghị = —), ±3 ngày; thẻ lọc nhanh đếm và lọc', async () => {
    wrap(<ChuyenKhoPage />)
    expect(await screen.findByText('Phiếu chuyển kho', { selector: 'h1' })).toBeTruthy()
    const dn = await row('DN2611-0001')
    expect(within(dn).getAllByText('—')).toHaveLength(1)
    expect(within(dn).getByText('Chờ duyệt')).toBeTruthy()
    expect(within(dn).getByText('2001 - CN Vĩnh Tường')).toBeTruthy()
    const ck = await row('CK2611-0002')
    expect(within(ck).getByText('—')).toBeTruthy()
    expect(within(ck).getByText('Chờ nhận')).toBeTruthy()
    expect(screen.queryByText('DN2610-0009')).toBeNull() // đề nghị 5 ngày trước, ngoài khoảng
    expect(screen.getByText('Tổng: 62 lần chuyển')).toBeTruthy()
    const nhan = screen.getByRole('button', { name: /Chờ nhận/ })
    expect(within(nhan).getByText('1')).toBeTruthy()
    fireEvent.click(nhan)
    await waitFor(() => expect(screen.getByText('Tổng: 1 lần chuyển')).toBeTruthy())
    expect(screen.getByText('CK2611-0002')).toBeTruthy()
    fireEvent.click(screen.getByRole('button', { name: /Chờ duyệt/ }))
    await waitFor(() => expect(screen.getByText('Tổng: 2 lần chuyển')).toBeTruthy())
    expect(screen.getByText('DN2611-0001')).toBeTruthy()
    expect(screen.getByText('CK2611-0001')).toBeTruthy()
    fireEvent.click(screen.getByRole('button', { name: /Đã xong/ }))
    await waitFor(() => expect(screen.getByText('Tổng: 57 lần chuyển')).toBeTruthy())
    // [2026-12-02 Võ Hoàng] thẻ riêng "Từ chối / Huỷ": phiếu nhận CK2611-0003 bị từ chối
    const huy = screen.getByRole('button', { name: /Từ chối \/ Huỷ/ })
    expect(within(huy).getByText('1')).toBeTruthy()
    fireEvent.click(huy)
    await waitFor(() => expect(screen.getByText('Tổng: 1 lần chuyển')).toBeTruthy())
    expect(screen.getByText('CK2611-0003')).toBeTruthy()
    fireEvent.click(screen.getByRole('button', { name: /Đã xong/ }))
    await waitFor(() => expect(screen.getByText('Tổng: 57 lần chuyển')).toBeTruthy())
    fireEvent.change(screen.getByLabelText('Tìm số phiếu / shop'), { target: { value: 'ck2611-0004' } })
    await waitFor(() => expect(screen.getByText('Tổng: 1 lần chuyển')).toBeTruthy())
  })

  it('mở phiếu → Duyệt xuất hàng (xác nhận) → về danh sách, dòng thành "Đã xuất · chờ nhận"', async () => {
    wrap(<ChuyenKhoPage />)
    fireEvent.click(await screen.findByText('CK2611-0001'))
    expect(await screen.findByText(/Phiếu xuất hàng CK2611-0001/)).toBeTruthy()
    expect(screen.getByText('Sữa bột A 800g')).toBeTruthy()
    fireEvent.change(screen.getByLabelText('Ghi chú dòng 1'), { target: { value: 'Thiếu 1 hộp' } })
    fireEvent.click(screen.getByRole('button', { name: 'Duyệt xuất hàng' }))
    const dialog = await screen.findByRole('dialog')
    expect(within(dialog).getByText(/hàng bị trừ khỏi tồn kho/)).toBeTruthy()
    fireEvent.click(within(dialog).getByRole('button', { name: 'Duyệt xuất hàng' }))
    expect(await screen.findByText('Phiếu chuyển kho', { selector: 'h1' })).toBeTruthy()
    await waitFor(async () => expect(within(await row('CK2611-0001')).getByText('Đã xuất · chờ nhận')).toBeTruthy())
  })

  it('Hủy phiếu: thiếu / sai mật khẩu báo ngay trong hộp, đúng mật khẩu mới hủy', async () => {
    wrap(<ChuyenKhoPage />)
    fireEvent.click(await screen.findByText('CK2611-0002'))
    fireEvent.click(await screen.findByRole('button', { name: 'Hủy phiếu' }))
    const dialog = await screen.findByRole('dialog')
    const ok = within(dialog).getByRole('button', { name: 'Hủy phiếu' })
    fireEvent.click(ok)
    expect(await within(dialog).findByText('Nhập mật khẩu để xác nhận.')).toBeTruthy()
    fireEvent.change(within(dialog).getByLabelText('Mật khẩu hủy phiếu'), { target: { value: 'sai' } })
    fireEvent.click(ok)
    expect(await within(dialog).findByText('Sai mật khẩu hủy phiếu. Nhập đúng mật khẩu để hủy.')).toBeTruthy()
    fireEvent.change(within(dialog).getByLabelText('Mật khẩu hủy phiếu'), { target: { value: FAKE_KHO_PASSWORD } })
    fireEvent.click(ok)
    await waitFor(async () => expect(within(await row('CK2611-0002')).getByText('Đã từ chối')).toBeTruthy())
  })

  it('mở đề nghị → phần đề nghị (dòng hàng, lý do, Sửa phiếu) + báo chưa có phiếu ghép', async () => {
    wrap(<ChuyenKhoPage />)
    fireEvent.click(await screen.findByText('DN2611-0001'))
    const part = await screen.findByRole('region', { name: 'Đề nghị điều chuyển' })
    expect(await within(part).findByText('Sữa bột A 800g')).toBeTruthy()
    expect(within(part).getByText('XCKho — Xuất chuyển kho')).toBeTruthy()
    // [2026-12-04 04:56 PM Võ Hoàng] Không cột "Tồn lúc tạo" / số tồn shop gửi (giả: 25, 120, tổng 145) ở phần đề nghị (đóng góp)
    expect(within(part).queryByText('Tồn lúc tạo')).toBeNull()
    expect(within(part).queryByText('25')).toBeNull()
    expect(within(part).queryByText('145')).toBeNull()
    expect((within(part).getByRole('button', { name: /Sửa phiếu/ }) as HTMLButtonElement).disabled).toBe(false)
    expect(screen.getByText(/phiếu chuyển kho \(HTsoft\) hiện thành dòng riêng/)).toBeTruthy()
    // [2026-12-02 Võ Hoàng] Sửa phiếu ở chi tiết → form sửa trong modal (không rời màn chi tiết); X đóng modal (đóng góp)
    fireEvent.click(within(part).getByRole('button', { name: /Sửa phiếu/ }))
    const dlg = await screen.findByRole('dialog', { name: 'Sửa phiếu đề nghị điều chuyển DN2611-0001' })
    expect(await within(dlg).findByRole('button', { name: 'Lưu thay đổi' })).toBeTruthy()
    fireEvent.click(within(dlg).getByRole('button', { name: 'Close' }))
    await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull())
    fireEvent.click(screen.getByRole('button', { name: /Danh sách phiếu chuyển kho/ }))
    expect(await screen.findByText('Phiếu chuyển kho', { selector: 'h1' })).toBeTruthy()
  })

  // [2026-12-17 Võ Hoàng] bấm tab đang nháy → chế độ "Cần xử lý": mọi ngày, chỉ phiếu về shop chờ nhận; "Xem tất cả" trở lại (đóng góp)
  it('bấm tab đang nháy: chỉ hiện các dòng gây nháy (mọi ngày); "Xem tất cả" trở lại danh sách', async () => {
    transferFocus.reset()
    transferFocus.set()
    wrap(<ChuyenKhoPage />)
    expect(await screen.findByText(/Cần xử lý/)).toBeTruthy()
    await screen.findByText('CK2611-0002')
    expect(screen.queryByText('DN2611-0001')).toBeNull()
    expect(screen.queryByText('CK2611-0001')).toBeNull()
    expect(screen.getByLabelText('Từ ngày')).toHaveValue('')
    fireEvent.click(screen.getByRole('button', { name: 'Xem tất cả' }))
    expect(await screen.findByText('DN2611-0001')).toBeTruthy()
    expect(screen.queryByText(/Cần xử lý/)).toBeNull()
  })

  it('"Từ ngày" > "Đến ngày" → báo lỗi, khoá nút lọc', async () => {
    wrap(<ChuyenKhoPage />)
    await screen.findByText('CK2611-0001')
    fireEvent.change(screen.getByLabelText('Từ ngày'), { target: { value: '02/01/2030' } })
    fireEvent.change(screen.getByLabelText('Đến ngày'), { target: { value: '01/01/2030' } })
    expect(screen.getByText(/"Từ ngày" phải nhỏ hơn hoặc bằng "Đến ngày"/)).toBeTruthy()
    expect((screen.getByRole('button', { name: /Lọc theo ngày/ }) as HTMLButtonElement).disabled).toBe(true)
  })

  it('Xóa toàn bộ đề nghị: sai mật khẩu → "Mật khẩu không đúng.", đúng → đề nghị biến khỏi danh sách', async () => {
    wrap(<ChuyenKhoPage />)
    await screen.findByText('DN2611-0001')
    fireEvent.click(screen.getByRole('button', { name: /Xóa toàn bộ đề nghị/ }))
    const dialog = await screen.findByRole('dialog')
    const pass = within(dialog).getByLabelText('Mật khẩu làm sạch')
    fireEvent.change(pass, { target: { value: 'sai' } })
    fireEvent.click(within(dialog).getByRole('button', { name: 'Xóa vĩnh viễn' }))
    expect(await within(dialog).findByText('Mật khẩu không đúng.')).toBeTruthy()
    fireEvent.change(pass, { target: { value: FAKE_KHO_PASSWORD } })
    fireEvent.click(within(dialog).getByRole('button', { name: 'Xóa vĩnh viễn' }))
    await waitFor(() => expect(screen.queryByText('DN2611-0001')).toBeNull())
    expect(screen.getByText('Tổng: 60 lần chuyển')).toBeTruthy()
  })
})

describe('màn nhật ký thay đổi', () => {
  it('lọc "Cần chú ý", mở chi tiết thay đổi trước → sau', async () => {
    wrap(<TransferLogPage />)
    expect(await screen.findByText('Kéo về phiếu chuyển kho mới từ HTsoft')).toBeTruthy()
    fireEvent.click(screen.getByRole('button', { name: 'Cần chú ý' }))
    expect(screen.queryByText('Kéo về phiếu chuyển kho mới từ HTsoft')).toBeNull()
    fireEvent.click(screen.getByRole('button', { name: /Chi tiết/ }))
    expect(screen.getByText('Đổi số lượng')).toBeTruthy()
    expect(screen.getByText('Bản ghi gốc (JSONL)')).toBeTruthy()
  })

  it('website lỗi → hiện câu báo', async () => {
    server.use(http.get(wpRestUrl('/internal-transfers/log'), () => HttpResponse.json({ code: 'ajax_unavailable', message: 'Chưa có chức năng này trên website.', data: { status: 503 } }, { status: 503 })))
    wrap(<TransferLogPage />)
    expect(await screen.findByText('Chưa có chức năng này trên website.')).toBeTruthy()
  })
})

describe('màn báo cáo chuyển kho nội bộ', () => {
  it('opens a linked report and exports the same counterparty and status it displays', async () => {
    const year = new Date().getFullYear()
    const from = year + '-01-01'
    const to = year + '-12-31'
    const search = '?from=' + from + '&to=' + to + '&direction=in&status=pending'
    const route = '/pos-internal-transfer-report' + search
    expect(tabTarget(route)).toEqual({ route: 'internal-transfer-report', search: search.slice(1) })
    wrap(<InternalTransferReportPage />, route)
    const row = (await screen.findByText('CK2611-0002')).closest('tr')!
    expect(row).toHaveTextContent('Kho tổng')
    expect(row).toHaveTextContent('Chờ nhận')
    expect(screen.getByLabelText('Từ ngày')).toHaveValue(dmyOf(from))
    expect(screen.getByLabelText('Đến ngày')).toHaveValue(dmyOf(to))
    expect(screen.queryByText('CK2611-0001')).toBeNull()
    fireEvent.click(screen.getByRole('button', { name: 'Xuất Excel' }))
    expect(excel.downloadXlsx).toHaveBeenCalledWith(expect.any(String), 'Chuyển kho', [
      expect.any(Array), expect.arrayContaining(['CK2611-0002', 'Kho tổng · Kho chính', 'Chờ nhận', 3200000]),
    ], expect.any(Array))
  })

  it('mở là hôm nay, dòng hàng + tổng; lọc hướng Nhập kho', async () => {
    wrap(<InternalTransferReportPage />)
    expect(await screen.findAllByText('CK2611-0001')).toHaveLength(2)
    expect(screen.getByText('Tổng trang này')).toBeTruthy()
    expect(screen.getByText('Hiển thị 1–2 / 2 phiếu')).toBeTruthy()
    fireEvent.change(screen.getByLabelText('Hướng'), { target: { value: 'in' } })
    fireEvent.click(screen.getByRole('button', { name: /^Lọc$/ }))
    await waitFor(() => expect(screen.queryByText('CK2611-0001')).toBeNull())
    expect(screen.getByText('Bỉm C size M')).toBeTruthy()
  })
})
