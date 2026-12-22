// [2026-11-25 Võ Hoàng] Kiểm 4 màn kho trên REST giả tgs-pos/v1 (wpKhoTonXuat): tồn kho, sổ kho, thẻ kho, phiếu xuất điều chỉnh (đóng góp)
import type { ReactNode } from 'react'
import { act, fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { http, HttpResponse } from 'msw'
import { wpRestUrl } from '@/api/wpRest'
import { MemoryRouter } from 'react-router-dom'
import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import { PageTabHost } from '@/features/sale/legacy/PageTabHost'
import { pageTabs } from '@/features/sale/legacy/pageTabs'
import { createdAdjDrafts, resetWpKhoTonXuatMock } from '@/mocks/handlers/group-b/wpKhoTonXuat'
import { server } from '@/mocks/node'
import AdjustmentExportPage from './AdjustmentExportPage'
import StockCardPage from './StockCardPage'
import StockLedgerPage from './StockLedgerPage'
import StockReportPage from './StockReportPage'
import { adjDateTime, groupOptions, specialFileName, viDateTime } from './khoRows'
import { stockCardTarget } from './stockCardTarget'

const xlsx = vi.hoisted(() => ({ downloadXlsx: vi.fn(async () => {}), fileStamp: () => '202611250900' }))
vi.mock('@/shared/excel', () => xlsx)
const toast = vi.hoisted(() => ({ success: vi.fn(), error: vi.fn(), info: vi.fn() }))
vi.mock('sonner', () => ({ toast }))

beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
afterAll(() => server.close())
beforeEach(() => {
  resetWpKhoTonXuatMock()
  stockCardTarget.reset()
  pageTabs.reset()
})
afterEach(() => {
  server.resetHandlers()
  vi.clearAllMocks()
})

const page = (el: ReactNode, at = '/') =>
  render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <MemoryRouter initialEntries={[at]}>{el}</MemoryRouter>
    </QueryClientProvider>,
  )

describe('hàm dùng chung', () => {
  it('định dạng ngày như trang cũ', () => {
    expect(viDateTime('2026-11-25 09:15:00')).toBe('25/11/2026 09:15')
    expect(adjDateTime('2026-11-25 09:15:07')).toBe('25/11/2026 (09:15:07)')
    expect(specialFileName('2026-11-20', '2026-11-25')).toBe('kiem-dac-biet-20261120-20261125.xlsx')
    expect(specialFileName('2026-11-25', '2026-11-25')).toBe('kiem-dac-biet-20261125.xlsx')
  })
  it('nhóm hàng xếp theo thứ tự nhóm', () => {
    const g = groupOptions([
      { sku: 'a', name: '', qty: 0, unit: '', strategic_groups: ['B'], strategic_sort_order: 2 },
      { sku: 'b', name: '', qty: 0, unit: '', strategic_groups: ['A'], strategic_sort_order: 1 },
      { sku: 'c', name: '', qty: 0, unit: '', strategic_groups: ['B'], strategic_sort_order: 2 },
    ])
    expect(g.map((x) => `${x.name}:${x.count}`)).toEqual(['A:1', 'B:2'])
  })
})

it('stock card opened from a legacy tab link reads its SKU and dates from that tab', async () => {
  page(<PageTabHost />, '/?sku=100021001&from=2020-01-01&to=2020-01-02')
  act(() => void pageTabs.open('Stock card', '/pos-stock-card?sku=160219002&from=2026-11-24&to=2026-11-25'))
  expect(await screen.findByText('Đã chọn: 160219002')).toBeTruthy()
  expect(screen.getByLabelText('Từ ngày')).toHaveValue('24/11/2026')
  expect(screen.getByLabelText('Đến ngày')).toHaveValue('25/11/2026')
  expect(await screen.findByText('BT-CN01-10001')).toBeTruthy()
})

describe('Báo cáo tồn kho', () => {
  it('hiện tồn từng mã + chân bảng, lọc nhóm hàng', async () => {
    page(<StockReportPage />)
    expect(await screen.findByText('Biomil Plus 1 400g')).toBeTruthy()
    expect(screen.getByText('3 mặt hàng')).toBeTruthy()
    const header = screen.getByRole('button', { name: 'Số lượng (ĐVT nhỏ nhất)' })
    const quantities = () => screen.getAllByRole('row').slice(2, -1).map(row =>
      Number(within(row).getAllByRole('cell')[4]?.textContent?.replaceAll('.', '').replace(',', '.')),
    )
    const before = quantities()
    const footer = screen.getByText('Tổng cộng').closest('tr')?.textContent
    fireEvent.click(header)
    expect(quantities()).toEqual([...before].sort((a, b) => a - b))
    fireEvent.click(header)
    expect(quantities()).toEqual([...before].sort((a, b) => b - a))
    expect(screen.getByText('Tổng cộng').closest('tr')?.textContent).toBe(footer)
    fireEvent.click(header)
    expect(quantities()).toEqual(before)
    // ô SL theo ĐVT bán tách số / ĐVT
    expect(screen.getByTitle('25 - Lốc_4').textContent).toBe('25 - Lốc_4')
    fireEvent.click(screen.getByRole('checkbox', { name: 'Chọn nhóm Sữa bột' }))
    expect(await screen.findByText('1 mặt hàng')).toBeTruthy()
    expect(screen.queryByText('Mì DD Thịt Nướng 53gx24')).toBeNull()
  })

  it('bố cục: nhóm hàng ở cột trái (component chung với báo cáo bán hàng), bảng ở cột phải; tìm + chọn tất cả', async () => {
    page(<StockReportPage />)
    await screen.findByText('Biomil Plus 1 400g')
    const split = screen.getByTestId('report-split')
    const side = within(split).getByRole('complementary', { name: 'Nhóm hàng' })
    expect(split.firstElementChild).toBe(side)
    expect(within(split.lastElementChild as HTMLElement).getByText('Tổng cộng')).toBeTruthy()
    fireEvent.change(within(side).getByLabelText('Tìm tên nhóm hàng'), { target: { value: 'sua bot' } })
    expect(within(side).getByRole('checkbox', { name: 'Chọn nhóm Sữa bột' })).toBeTruthy()
    expect(within(side).getAllByRole('checkbox')).toHaveLength(1)
    fireEvent.change(within(side).getByLabelText('Tìm tên nhóm hàng'), { target: { value: '' } })
    fireEvent.click(within(side).getByRole('button', { name: 'Chọn tất cả' }))
    expect(within(side).getByRole('button', { name: 'Bỏ chọn tất cả' })).toBeTruthy()
    expect(within(side).getByText(/mục đã chọn/)).toBeTruthy()
  })

  it('Kiểm đặc biệt: lấy mới, chỉ giữ mã có phát sinh, tự tải Excel danh sách kiểm', async () => {
    page(<StockReportPage />)
    await screen.findByText('Biomil Plus 1 400g')
    fireEvent.click(screen.getByRole('button', { name: /Kiểm đặc biệt/ }))
    expect(await screen.findByText(/1 mã có phát sinh ở sổ kho/)).toBeTruthy()
    expect(screen.queryByText('Mì DD Thịt Nướng 53gx24')).toBeNull()
    await waitFor(() => expect(xlsx.downloadXlsx).toHaveBeenCalledTimes(1))
    const [name, , sheet] = xlsx.downloadXlsx.mock.calls[0] as unknown as [string, string, (string | number)[][]]
    expect(name).toMatch(/^kiem-dac-biet-\d{8}\.xlsx$/)
    expect(sheet[2]).toEqual([1, '100021001', 'Biomil Plus 1 400g', 22, '22 - Hộp', 'Nhập 5 · Bán 2 · Xuất ĐC 1', ''])
    fireEvent.click(screen.getByRole('button', { name: 'Xem tất cả mã' }))
    expect(await screen.findByText('Mì DD Thịt Nướng 53gx24')).toBeTruthy()
  })
})

describe('Sổ kho theo mặt hàng', () => {
  it('xếp theo mã, cộng chân bảng, bấm dòng mở Thẻ kho đã chọn mã', async () => {
    page(<StockLedgerPage />)
    expect(await screen.findByText('Shop Hoàn Kiếm (giả)')).toBeTruthy()
    const body = screen.getAllByRole('row')
    // tiêu đề + lọc cột + 2 dòng + chân bảng; dòng đầu là mã nhỏ hơn
    expect(body).toHaveLength(5)
    expect(within(body[2]!).getByText('100021001')).toBeTruthy()
    const foot = body[4]!
    expect(within(foot).getByText('Tổng cộng')).toBeTruthy()
    expect(within(foot).getByText('19')).toBeTruthy() // tồn cuối 22 + (-3)
    const sort = screen.getByRole('button', { name: 'Tồn cuối' })
    fireEvent.click(sort)
    expect(sort.closest('th')).toHaveAttribute('aria-sort', 'ascending')
    expect(screen.getAllByRole('row')[2]).toHaveTextContent('-3')
    expect(within(foot).getByText('19')).toBeTruthy()
    fireEvent.click(sort)
    expect(sort.closest('th')).toHaveAttribute('aria-sort', 'descending')
    expect(screen.getAllByRole('row')[2]).toHaveTextContent('100021001')
    fireEvent.click(sort)
    expect(sort.closest('th')).not.toHaveAttribute('aria-sort')
    fireEvent.keyDown(screen.getAllByRole('row')[2]!, { key: 'Enter' })
    expect(stockCardTarget.get()?.sku).toBe('100021001')
    expect(pageTabs.get().tabs.map((t) => t.route)).toEqual(['stock-card'])
  })
})

describe('Thẻ kho chi tiết', () => {
  it('mở từ sổ kho: tải ngay mã đã chọn, bấm dòng xem phiếu', async () => {
    stockCardTarget.set('100021001', { from: '2026-11-24', to: '2026-11-25' })
    page(<StockCardPage />)
    expect(screen.getByLabelText('Từ ngày')).toHaveValue('24/11/2026')
    expect(screen.getByLabelText('Đến ngày')).toHaveValue('25/11/2026')
    expect(await screen.findByText('Tồn đầu kỳ')).toBeTruthy()
    expect(screen.getByText('Xuất điều chỉnh · XSD1')).toBeTruthy()
    fireEvent.click(screen.getByText('BT-CN01-10001'))
    expect(await screen.findByText('Hóa đơn bán')).toBeTruthy()
    expect(screen.getByText('HD0001', { selector: 'b' })).toBeTruthy()
  })

  it('?sku= trên đường dẫn; tìm mã rồi chọn', async () => {
    stockCardTarget.set('100021001')
    page(<StockCardPage />, '/stock-card?sku=160219002')
    expect(await screen.findByText('Đã chọn: 160219002')).toBeTruthy()
    fireEvent.change(screen.getByLabelText('Mã hàng'), { target: { value: 'Biomil' } })
    fireEvent.click(await screen.findByRole('option', { name: /Biomil Plus 1 400g/ }))
    expect(await screen.findByText('Đã chọn: 100021001')).toBeTruthy()
  })

  it('chưa chọn mã thì nhắc chọn', () => {
    page(<StockCardPage />)
    expect(screen.getByText('Chọn mã hàng để xem lịch sử.')).toBeTruthy()
  })
})

describe('Phiếu xuất điều chỉnh', () => {
  it('danh sách + chi tiết phiếu', async () => {
    page(<AdjustmentExportPage />)
    const code = await screen.findByText(/^DCSHOP2-\d{6}-AB12C$/)
    expect(screen.getByText('Đã duyệt')).toBeTruthy()
    fireEvent.click(code)
    expect(await screen.findByText('Dùng tại quầy')).toBeTruthy()
    expect(screen.getByText('Tổng: 1 dòng')).toBeTruthy()
  })

  it('POS-TEST-05: Enter trên dòng mở chi tiết và chặn mặc định (Enter không kích hoạt nút Đóng vừa nhận focus trong hộp)', async () => {
    page(<AdjustmentExportPage />)
    const code = await screen.findByText(/^DCSHOP2-\d{6}-AB12C$/)
    const row = code.closest('tr')!
    // fireEvent trả false khi trình xử lý gọi preventDefault: phím Enter đã dùng để mở hộp, không còn hành vi mặc định (keypress / click).
    expect(fireEvent.keyDown(row, { key: 'Enter' })).toBe(false)
    expect(await screen.findByRole('dialog')).toBeTruthy()
    expect(fireEvent.keyDown(row, { key: 'a' })).toBe(true)
  })

  it('tạo phiếu: chưa có dòng → báo lỗi, có dòng → gửi đúng khuôn trang cũ và tải lại danh sách', async () => {
    page(<AdjustmentExportPage />)
    await screen.findByText(/AB12C$/)
    fireEvent.click(screen.getByRole('button', { name: /Tạo phiếu mới/ }))
    const dlg = await screen.findByRole('dialog')
    await waitFor(() => expect((within(dlg).getByLabelText('Mã phiếu') as HTMLInputElement).value).toMatch(/PREVW$/))
    expect((within(dlg).getByLabelText('Lý do xuất') as HTMLSelectElement).value).toBe('XSD1')
    fireEvent.click(within(dlg).getByRole('button', { name: 'Tạo phiếu xuất điều chỉnh' }))
    expect(toast.error).toHaveBeenCalledWith('Vui lòng thêm ít nhất 1 sản phẩm hợp lệ.')
    expect(createdAdjDrafts).toHaveLength(0)

    fireEvent.change(within(dlg).getByLabelText('Ô tìm sản phẩm'), { target: { value: 'túi' } })
    fireEvent.click(await within(dlg).findByRole('option', { name: /Túi nilon lớn/ }))
    // [2026-12-03 Võ Hoàng] cùng cột với màn tạo đề nghị điều chuyển; tồn theo ĐVT đang chọn; bỏ mô tả + dòng tổng (chốt 03/12) (đóng góp)
    expect(within(dlg).getAllByRole('columnheader').map((h) => h.textContent).slice(0, 6)).toEqual(['STT', 'SKU', 'Tên sản phẩm', 'SL', 'ĐVT', 'Tồn'])
    const row = within(dlg).getByRole('row', { name: /VT-TUI01/ })
    expect(within(row).getByText('500')).toBeTruthy()
    expect(within(dlg).queryByText(/Tổng số dòng/)).toBeNull()
    fireEvent.change(within(dlg).getByLabelText('ĐVT VT-TUI01'), { target: { value: 'Bó_100' } })
    expect(within(row).getByText('5')).toBeTruthy()
    fireEvent.change(within(dlg).getByLabelText('Số lượng VT-TUI01'), { target: { value: '2' } })
    fireEvent.change(within(dlg).getByLabelText('Lý do xuất'), { target: { value: 'XMKT1' } })
    fireEvent.change(within(dlg).getByLabelText('Ghi chú'), { target: { value: ' Phát mẫu ' } })
    let failSave!: () => void
    const pending = new Promise<void>(resolve => { failSave = resolve })
    server.use(http.post(wpRestUrl('/adjustment-export'), async () => {
      await pending
      return HttpResponse.json({ code: 'invalid_stock', message: 'Dữ liệu tồn kho đã thay đổi.' }, { status: 422 })
    }, { once: true }))
    const submit = within(dlg).getByRole('button', { name: 'Tạo phiếu xuất điều chỉnh' })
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
    expect(createdAdjDrafts).toHaveLength(0)
    expect(within(dlg).getByLabelText('Ghi chú')).toHaveValue(' Phát mẫu ')
    expect(within(dlg).getByLabelText('Số lượng VT-TUI01')).toHaveValue(2)
    fireEvent.click(submit)
    await waitFor(() => expect(toast.success).toHaveBeenCalledWith(expect.stringMatching(/^Đã tạo phiếu DCSHOP2-/)))
    expect(createdAdjDrafts).toEqual([
      { reason_key: 'XMKT1', note: 'Phát mẫu', items: [{ sku: 'VT-TUI01', name: 'Túi nilon lớn', unit: 'Bó_100', unit_ratio: 100, quantity: 2 }] },
    ])
    await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull())
    expect(await screen.findByText(/-N13$/)).toBeTruthy()
  })

  // [2026-12-03 Võ Hoàng] form chung với Tạo phiếu đề nghị điều chuyển: 2 block, ô chỉ đọc xám, mở hộp không focus ô đầu (đóng góp)
  it('hộp tạo phiếu: block "Thông tin phiếu" + block "Tìm sản phẩm"; Mã phiếu chỉ đọc nền xám; mở hộp không đặt con trỏ vào ô nào', async () => {
    page(<AdjustmentExportPage />)
    await screen.findByText(/AB12C$/)
    fireEvent.click(screen.getByRole('button', { name: /Tạo phiếu mới/ }))
    const dlg = await screen.findByRole('dialog')
    const info = within(dlg).getByRole('region', { name: 'Thông tin phiếu' })
    const search = within(dlg).getByRole('region', { name: 'Tìm sản phẩm' })
    expect(within(info).getByLabelText('Lý do xuất')).toBeTruthy()
    expect(within(search).getByLabelText('Ô tìm sản phẩm')).toBeTruthy()
    const code = within(info).getByLabelText('Mã phiếu') as HTMLInputElement
    expect(code.readOnly).toBe(true)
    expect(code.className).toContain('bg-muted')
    expect(within(info).getByLabelText('Lý do xuất').className).not.toContain('bg-muted')
    await waitFor(() => expect(code.value).toMatch(/PREVW$/))
    expect(document.activeElement).toBe(dlg)
    expect(['INPUT', 'SELECT', 'TEXTAREA']).not.toContain(document.activeElement?.tagName)
  })

  it('website từ chối (vượt tồn) → hiện câu báo của máy chủ, giữ hộp tạo phiếu', async () => {
    page(<AdjustmentExportPage />)
    await screen.findByText(/AB12C$/)
    fireEvent.click(screen.getByRole('button', { name: /Tạo phiếu mới/ }))
    const dlg = await screen.findByRole('dialog')
    fireEvent.change(within(dlg).getByLabelText('Ô tìm sản phẩm'), { target: { value: 'giấy' } })
    fireEvent.click(await within(dlg).findByRole('option', { name: /Giấy in bill K80/ }))
    fireEvent.change(within(dlg).getByLabelText('Số lượng VT-GIAY01'), { target: { value: '5' } })
    fireEvent.click(within(dlg).getByRole('button', { name: 'Tạo phiếu xuất điều chỉnh' }))
    await waitFor(() => expect(toast.error).toHaveBeenCalledWith('SKU VT-GIAY01 chỉ còn 3, không đủ để xuất 5.'))
    expect(screen.getByRole('dialog')).toBeTruthy()
    expect(createdAdjDrafts).toHaveLength(0)
  })
})

describe('REST giả khớp openapi/pos.yaml', () => {
  it('mọi đường kho trả đúng khuôn khai trong hợp đồng', async () => {
    const { readFileSync } = await import('node:fs')
    const { parse } = await import('yaml')
    const { Ajv2020 } = await import('ajv/dist/2020.js')
    const addFormats = (await import('ajv-formats')).default
    const { wpRestUrl } = await import('@/api/wpRest')
    const ROOT = 'https://tgs.local/kho.yaml'
    const doc = parse(readFileSync('openapi/pos.yaml', 'utf8')) as Record<string, unknown>
    const ajv = new Ajv2020({ strict: false, allErrors: true })
    addFormats(ajv)
    ajv.addSchema({ ...doc, $id: ROOT })
    const check = async (schema: string, path: string, init?: RequestInit) => {
      const res = await fetch(wpRestUrl(path), init)
      const validate = ajv.compile({ $ref: `${ROOT}#/components/schemas/${schema}` })
      const ok = validate(await res.json())
      expect(ok, `${path}: ${ajv.errorsText(validate.errors)}`).toBe(true)
    }
    await check('KhoStockReport', '/stock-report')
    await check('KhoMovedSkus', '/stock-report/moved?from=2026-11-25&to=2026-11-25')
    await check('KhoLedgerReport', '/stock-ledger?from=2026-11-25&to=2026-11-25')
    await check('KhoStockCard', '/stock-card?sku=100021001&from=2026-11-25&to=2026-11-25')
    await check('KhoStockDoc', '/stock-card/doc/502')
    await check('KhoSkuSearch', '/stock-card/search?query=bio')
    await check('AdjExportContext', '/adjustment-export/context')
    await check('AdjExportProducts', '/adjustment-export/products?query=t')
    await check('AdjExportList', '/adjustment-export?page=1')
    await check('AdjExportDetail', '/adjustment-export/12')
    const body = JSON.stringify({ reason_key: 'XSD1', note: '', items: [{ sku: 'VT-TUI01', name: 'Túi', unit: 'Cái', unit_ratio: 1, quantity: 1 }] })
    await check('AdjExportCreated', '/adjustment-export', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body })
    await check('WpErrorBody', '/adjustment-export', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ reason_key: 'XSD1', items: [] }) })
  })
})
