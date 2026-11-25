import { fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { http, HttpResponse } from 'msw'
import type { ReactNode } from 'react'
import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it } from 'vitest'
import { wpRestUrl } from '@/api/wpRest'
import { tabTarget } from '@/features/sale/legacy/pageTabs'
import { FAKE_KHO_PASSWORD, resetKhoChuyenFake } from '@/mocks/handlers/group-b/wpKhoChuyen'
import { server } from '@/mocks/node'
import InternalTransferReportPage from './InternalTransferReportPage'
import InternalTransfersPage from './InternalTransfersPage'
import { diffValues, logMatches, receiveLabel, requestStatus } from './khoChuyen'
import TransferLogPage from './TransferLogPage'
import TransferRequestsPage from './TransferRequestsPage'

// Các màn kho trên REST giả tgs-pos/v1 (wpKhoChuyen): phiếu chuyển kho (60 phiếu, ±3 ngày), nhật ký, đề nghị, báo cáo.

beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
afterAll(() => server.close())
afterEach(() => server.resetHandlers())
beforeEach(() => resetKhoChuyenFake())

const wrap = (ui: ReactNode) =>
  render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>{ui}</QueryClientProvider>)

describe('hàm thuần', () => {
  it('menu "Nhật ký thay đổi" (pos-internal-transfers#nhat-ky) mở màn React riêng; các trang kho có route', () => {
    const O = 'http://localhost'
    expect(tabTarget(`${O}/pos-internal-transfers/#nhat-ky`, O)).toEqual({ route: 'transfer-log' })
    expect(tabTarget(`${O}/pos-internal-transfers/`, O)).toEqual({ route: 'internal-transfers' })
    expect(tabTarget(`${O}/pos-transfer-request/`, O)).toEqual({ route: 'transfer-requests' })
    expect(tabTarget(`${O}/pos-internal-transfer-report`, O)).toEqual({ route: 'internal-transfer-report' })
    // Trang tạo / sửa phiếu đề nghị: màn React, mỗi phiếu một tab (tham số tab = phiếu sửa, phiếu mới = "new").
    expect(tabTarget(`${O}/pos-transfer-request-create/?edit_po_id=7`, O)).toEqual({ route: 'transfer-request-form', param: '7' })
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
})

describe('màn phiếu chuyển kho', () => {
  it('mở là tải ±3 ngày, ô tổng hợp, phân trang 50; bấm "Chờ duyệt" lọc, bấm lại bỏ lọc', async () => {
    wrap(<InternalTransfersPage />)
    expect(await screen.findByText('CK2611-0001')).toBeTruthy()
    expect(screen.getByText(/Hiển thị 1–50 \/ 60 phiếu/)).toBeTruthy()
    expect(screen.getByText('Tổng trang: 50 phiếu')).toBeTruthy()
    const pending = screen.getByRole('button', { name: /Chờ duyệt/ })
    expect(within(pending).getByText('2')).toBeTruthy()
    fireEvent.click(pending)
    await waitFor(() => expect(screen.getByText('Tổng trang: 2 phiếu')).toBeTruthy())
    expect(pending.getAttribute('aria-pressed')).toBe('true')
    fireEvent.click(pending)
    await waitFor(() => expect(screen.getByText('Tổng trang: 50 phiếu')).toBeTruthy())
  })

  it('chi tiết → Duyệt xuất hàng (xác nhận) → về danh sách, phiếu thành "Đã xuất · chờ nhận"', async () => {
    wrap(<InternalTransfersPage />)
    fireEvent.click(await screen.findByText('CK2611-0001'))
    expect(await screen.findByText('Phiếu xuất hàng CK2611-0001')).toBeTruthy()
    expect(screen.getByText('Sữa bột A 800g')).toBeTruthy()
    fireEvent.change(screen.getByLabelText('Ghi chú dòng 1'), { target: { value: 'Thiếu 1 hộp' } })
    fireEvent.click(screen.getByRole('button', { name: 'Duyệt xuất hàng' }))
    const dialog = await screen.findByRole('dialog')
    expect(within(dialog).getByText(/hàng bị trừ khỏi tồn kho/)).toBeTruthy()
    fireEvent.click(within(dialog).getByRole('button', { name: 'Duyệt xuất hàng' }))
    expect(await screen.findByText('Phiếu chuyển kho', { selector: 'h1' })).toBeTruthy()
    const row = (await screen.findByText('CK2611-0001')).closest('tr')!
    await waitFor(() => expect(within(row).getByText('Đã xuất · chờ nhận')).toBeTruthy())
  })

  it('Hủy phiếu: thiếu / sai mật khẩu báo ngay trong hộp, đúng mật khẩu mới hủy', async () => {
    wrap(<InternalTransfersPage />)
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
    const row = (await screen.findByText('CK2611-0002')).closest('tr')!
    await waitFor(() => expect(within(row).getByText('Đã từ chối')).toBeTruthy())
  })

  it('"Từ ngày" > "Đến ngày" → báo lỗi, khoá nút lọc', async () => {
    wrap(<InternalTransfersPage />)
    await screen.findByText('CK2611-0001')
    fireEvent.change(screen.getByLabelText('Từ ngày'), { target: { value: '2030-01-02' } })
    fireEvent.change(screen.getByLabelText('Đến ngày'), { target: { value: '2030-01-01' } })
    expect(screen.getByText(/"Từ ngày" phải nhỏ hơn hoặc bằng "Đến ngày"/)).toBeTruthy()
    expect((screen.getByRole('button', { name: /Lọc theo ngày/ }) as HTMLButtonElement).disabled).toBe(true)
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

describe('màn đề nghị chuyển kho', () => {
  it('mở là lọc ngày tạo hôm nay; bấm phiếu → chi tiết; Xóa lọc ngày thấy cả phiếu cũ', async () => {
    wrap(<TransferRequestsPage />)
    expect(await screen.findByText('DN2611-0001')).toBeTruthy()
    expect(screen.queryByText('DN2610-0009')).toBeNull()
    expect(screen.getByText('2001 - CN Vĩnh Tường')).toBeTruthy()
    fireEvent.click(screen.getByText('DN2611-0001'))
    const dialog = await screen.findByRole('dialog')
    expect(await within(dialog).findByText('Sữa bột A 800g')).toBeTruthy()
    expect(within(dialog).getByText('XCKho — Xuất chuyển kho')).toBeTruthy()
    expect((within(dialog).getByRole('button', { name: /Sửa phiếu/ }) as HTMLButtonElement).disabled).toBe(false)
    fireEvent.keyDown(dialog, { key: 'Escape' })
    fireEvent.click(screen.getByRole('button', { name: /Xóa lọc ngày/ }))
    expect(await screen.findByText('DN2610-0009')).toBeTruthy()
  })

  it('lọc trạng thái gửi lên máy chủ', async () => {
    wrap(<TransferRequestsPage />)
    await screen.findByText('DN2611-0001')
    fireEvent.change(screen.getByLabelText('Trạng thái'), { target: { value: 'approved' } })
    fireEvent.click(screen.getByRole('button', { name: /^Lọc$/ }))
    await waitFor(() => expect(screen.queryByText('DN2611-0001')).toBeNull())
    expect(screen.getByText('DN2611-0002')).toBeTruthy()
  })

  it('Xóa toàn bộ: sai mật khẩu → "Mật khẩu không đúng.", đúng → danh sách trống', async () => {
    wrap(<TransferRequestsPage />)
    await screen.findByText('DN2611-0001')
    fireEvent.click(screen.getByRole('button', { name: /Xóa toàn bộ/ }))
    const dialog = await screen.findByRole('dialog')
    const pass = within(dialog).getByLabelText('Mật khẩu làm sạch')
    fireEvent.change(pass, { target: { value: 'sai' } })
    fireEvent.click(within(dialog).getByRole('button', { name: 'Xóa vĩnh viễn' }))
    expect(await within(dialog).findByText('Mật khẩu không đúng.')).toBeTruthy()
    fireEvent.change(pass, { target: { value: FAKE_KHO_PASSWORD } })
    fireEvent.click(within(dialog).getByRole('button', { name: 'Xóa vĩnh viễn' }))
    expect(await screen.findByText('Chưa có phiếu chuyển hàng.')).toBeTruthy()
  })
})

describe('màn báo cáo chuyển kho nội bộ', () => {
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
