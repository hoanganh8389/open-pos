// [2026-11-25 Võ Hoàng] Kiểm Excel của 2 màn đăng ký max: xuất danh sách / chi tiết, mẫu + nhập sản phẩm hàng mới (đóng góp)
import type { ReactNode } from 'react'
import { fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { MemoryRouter } from 'react-router-dom'
import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import * as XLSX from 'xlsx'
import type { ExDetail, NwDetail } from '@/api/thietLap'
import { resetWpThietLapMock, setThietLapRole, thietLapCalls } from '@/mocks/handlers/group-b/wpThietLap'
import { server } from '@/mocks/node'
import type { SheetSpec } from '@/shared/excel'
import StockMaxExistingPage from './StockMaxExistingPage'
import StockMaxNewPage from './StockMaxNewPage'
import {
  EX_DETAIL_HEADERS, EX_LIST_HEADERS, NW_LIST_HEADERS, NW_TEMPLATE_HEADERS, exDetailSheets, exListSheet, nwDetailSheets, nwListSheet, nwTemplateSheets,
  parseNwProductSheet, parseNwShopSheet, resolveNwImport,
} from './stockMaxExcel'

const toast = vi.hoisted(() => ({ success: vi.fn(), error: vi.fn(), info: vi.fn() }))
vi.mock('sonner', () => ({ toast }))
const book = vi.hoisted(() => ({ download: vi.fn<(name: string, sheets: SheetSpec[]) => Promise<void>>(async () => {}) }))
vi.mock('@/shared/excel', async (orig) => ({ ...(await orig<typeof import('@/shared/excel')>()), downloadXlsxBook: book.download }))

beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
afterAll(() => server.close())
beforeEach(() => resetWpThietLapMock())
afterEach(() => {
  server.resetHandlers()
  vi.clearAllMocks()
})

const page = (el: ReactNode) =>
  render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <MemoryRouter>{el}</MemoryRouter>
    </QueryClientProvider>,
  )
const lastDownload = () => book.download.mock.calls.at(-1) as [string, SheetSpec[]]
const SHOPS = [
  { blog_id: 2, name: 'Shop Hoàn Kiếm', code: 'SHOP2', site_url: null },
  { blog_id: 3, name: 'Shop Cầu Giấy', code: 'SHOP3', site_url: null },
]
const GLOBAL = { global_product_name_id: 501, global_product_sku: 'MEIJI-01', global_product_name: 'Meiji Step 800g', global_product_thumbnail: 'https://example.com/meiji.png', global_product_barcode_main: '4902705', global_product_price_after_tax: 520000 }

function xlsxFile(sheets: Record<string, unknown[][]>): File {
  const wb = XLSX.utils.book_new()
  for (const [name, rows] of Object.entries(sheets)) XLSX.utils.book_append_sheet(wb, XLSX.utils.aoa_to_sheet(rows), name)
  return new File([XLSX.write(wb, { type: 'array', bookType: 'xlsx' }) as ArrayBuffer], 'nhap.xlsx')
}

describe('nội dung tệp xuất (hàm thuần)', () => {
  it('hàng có sẵn: danh sách + chi tiết (đầu phiếu, cột như PHP, cảnh báo lệch max) + sheet Lịch sử', () => {
    const list = exListSheet([{ request_id: 1, request_code: 'DK1', request_title: 'Max 11', status: 'submitted', status_label: 'Chờ kho duyệt', shop_blog_name_cache: 'Shop A', item_count: 3, changed_count: 2, summary: 'tóm tắt', created_at: '2026-11-20' }])
    expect(list.name).toBe('Phiếu đăng ký max')
    expect(list.rows[0]).toEqual(EX_LIST_HEADERS)
    expect(list.rows[1]).toEqual(['DK1', 'Max 11', 'Shop A', 'Chờ kho duyệt', 2, 'tóm tắt', '', '2026-11-20', ''])
    const d = {
      request: { request_id: 1, request_code: 'DK1', status: 'approved', status_label: 'Đã duyệt', shop_blog_name_cache: 'Shop A', note: 'n shop', warehouse_note: 'n kho' },
      items: [{ item_id: 11, product_sku: 'A', product_name: 'Hàng A', current_max_qty: '30.0000', latest_max_qty: '32', proposed_max_qty: '45', warehouse_max_qty: null, shop_note: 'Tết', warehouse_note: '', snapshot_changed: true }],
      logs: [{ action: 'approve', created_at: '2026-11-21 08:00', actor_user_id: 5, actor_blog_id: 1, note: 'Kho duyệt', new_value: null }],
    } as unknown as ExDetail
    const [detail, logs] = exDetailSheets(d)
    expect(detail!.name).toBe('Chi tiết')
    expect(detail!.rows[0]).toEqual(['Mã phiếu', 'DK1', 'Shop', 'Shop A', 'Trạng thái', 'Đã duyệt'])
    expect(detail!.rows[3]).toEqual(EX_DETAIL_HEADERS)
    expect(detail!.rows[4]).toEqual(['A', 'Hàng A', 30, 32, 45, '', 'Tết', '', 'Max hiện tại đã khác max lúc tạo phiếu'])
    expect(logs!.name).toBe('Lịch sử')
    expect(logs!.rows[1]).toEqual(['2026-11-21 08:00', 'approve', 5, 1, 'Kho duyệt'])
  })

  it('hàng mới: danh sách + ma trận sản phẩm × shop (tổng cộng), ghi chú shop, lịch sử có nhãn thao tác', () => {
    const list = nwListSheet([{ request_id: 7, request_code: 'DKMAX-7', request_title: 'Meiji', status: 'open', status_label: 'Đang đăng ký', item_count: 2, real_shop_count: 2, filled_cells: 3 }])
    expect(list.rows).toEqual([NW_LIST_HEADERS, ['DKMAX-7', 'Meiji', 'Đang đăng ký', 2, 2, 3]])
    const d = {
      request: { request_id: 7, request_code: 'DKMAX-7', status: 'open' },
      items: [{ request_item_id: 71, product_sku: 'MEIJI-01', product_name: 'Meiji Step', thumbnail_url: 'https://x/a.png', suggested_price: '520000' }],
      shops: [
        { request_shop_id: 81, target_blog_id: 2, target_blog_code_cache: 'SHOP2', target_blog_name_cache: 'Shop 2' },
        { request_shop_id: 82, target_blog_id: 3, target_blog_code_cache: null, target_blog_name_cache: 'Shop 3' },
      ],
      values: { '71': { '81': { max_qty: '6', note: 'kệ nhỏ' }, '82': { max_qty: '4', note: null } } },
      logs: [{ action: 'create_request', created_at: '2026-11-21', note: 'Tạo' }],
    } as unknown as NwDetail
    const [matrix, notes, logs] = nwDetailSheets(d)
    expect(matrix!.name).toBe('Đăng ký max')
    expect(matrix!.rows[0]).toEqual(['Mã SKU', 'Tên hàng', 'Hình ảnh (URL)', 'Giá bán lẻ đề xuất', 'Tổng cộng', 'SHOP2', '3'])
    expect(matrix!.rows[1]).toEqual(['', '', '', '', '', 'Shop 2', 'Shop 3'])
    expect(matrix!.rows[2]).toEqual(['MEIJI-01', 'Meiji Step', 'https://x/a.png', 520000, 10, 6, 4])
    expect(notes!.rows).toEqual([['Mã SKU', 'Tên hàng', 'Shop', 'Max', 'Ghi chú'], ['MEIJI-01', 'Meiji Step', 'SHOP2 — Shop 2', 6, 'kệ nhỏ']])
    expect(logs!.rows[1]![1]).toBe('Tạo phiếu')
    // PHP trả values = [] khi chưa có ô nào.
    expect(nwDetailSheets({ ...d, values: [] })[0]!.rows[2]).toEqual(['MEIJI-01', 'Meiji Step', 'https://x/a.png', 520000, 0, '', ''])
  })
})

describe('mẫu + đọc file nhập sản phẩm hàng mới', () => {
  it('mẫu: sheet San pham đúng cột form, sheet Shop liệt kê shop con', () => {
    const [prod, shops] = nwTemplateSheets(SHOPS)
    expect(prod!.name).toBe('San pham')
    expect(prod!.rows[0]).toEqual(NW_TEMPLATE_HEADERS)
    expect(prod!.rows).toHaveLength(3)
    expect(shops!.rows).toEqual([['Chọn (x)', 'Mã shop', 'Tên shop', 'Blog ID'], ['', 'SHOP2', 'Shop Hoàn Kiếm', 2], ['', 'SHOP3', 'Shop Cầu Giấy', 3]])
  })

  it('thiếu cột bắt buộc; giá / URL sai; bỏ dòng trống; giá kiểu Việt', () => {
    expect(parseNwProductSheet([['Mã SKU', 'Giá']]).error).toBe('Thiếu cột bắt buộc: "Tên hàng", "URL hình ảnh". Dùng file mẫu để nhập cho đúng.')
    expect(parseNwProductSheet([['Tên hàng']]).error).toBe('Thiếu cột bắt buộc: "URL hình ảnh". Dùng file mẫu để nhập cho đúng.')
    const { rows } = parseNwProductSheet([
      ['Ghi chú: mẫu'],
      NW_TEMPLATE_HEADERS,
      ['', 'Hàng A', 'https://x/a.png', '380.000', '893', ''],
      ['', '', '', '', '', ''],
      ['', 'Hàng B', 'anh-b.png', 'abc', '', ''],
    ])
    expect(rows.map((r) => [r.row_number, r.product_name, r.suggested_price, r.errors])).toEqual([
      [3, 'Hàng A', '380000', []],
      [5, 'Hàng B', 'abc', ['Giá bán lẻ đề xuất không hợp lệ', 'URL hình ảnh phải bắt đầu bằng http:// hoặc https://']],
    ])
  })

  it('đối chiếu SKU global: khớp thì lấy id + tên / ảnh / giá; không khớp, thiếu tên / ảnh báo lỗi dòng', async () => {
    const { rows } = parseNwProductSheet([NW_TEMPLATE_HEADERS, ['meiji-01', '', '', '', '', ''], ['KHONG-CO', 'X', 'https://x/x.png', '', '', ''], ['', 'Y', '', '', '', '']])
    const search = vi.fn(async (sku: string) => (sku.toLowerCase().includes('meiji') ? [GLOBAL] : []))
    const out = await resolveNwImport(rows, search)
    expect(out[0]).toMatchObject({ global_product_name_id: '501', product_sku: 'MEIJI-01', product_name: 'Meiji Step 800g', thumbnail_url: 'https://example.com/meiji.png', suggested_price: '520000', supplier_barcode: '4902705', errors: [] })
    expect(out[1]!.errors).toEqual(['Không tìm thấy sản phẩm global có SKU KHONG-CO'])
    expect(out[2]!.errors).toEqual(['Thiếu URL hình ảnh'])
    expect(search).toHaveBeenCalledTimes(2)
  })

  it('sheet Shop: chỉ dòng đánh x; theo mã hoặc Blog ID; shop lạ báo lỗi; không có sheet → null', () => {
    expect(parseNwShopSheet(null, SHOPS)).toBeNull()
    expect(parseNwShopSheet([['Chọn (x)', 'Mã shop', 'Tên shop', 'Blog ID'], ['x', 'shop3', '', ''], ['', 'SHOP2', '', 2], ['X', 'SHOP9', 'Lạ', '']], SHOPS)).toEqual({
      ids: [3],
      errors: ['Dòng 4: shop SHOP9 không có trong danh sách shop con.'],
    })
    expect(parseNwShopSheet([['Blog ID'], [2], [3]], SHOPS)).toEqual({ ids: [2, 3], errors: [] })
    expect(parseNwShopSheet([['Tên shop']], SHOPS)!.errors).toEqual(['Sheet Shop thiếu cột "Mã shop" hoặc "Blog ID".'])
  })
})

describe('nút Excel trên màn', () => {
  it('hàng có sẵn: Xuất Excel danh sách đang lọc và phiếu đang rà soát (2 sheet)', async () => {
    page(<StockMaxExistingPage />)
    expect(await screen.findByText('Max tháng 11')).toBeTruthy()
    fireEvent.click(screen.getByRole('button', { name: /Xuất Excel/ }))
    await waitFor(() => expect(book.download).toHaveBeenCalledTimes(1))
    const [name, sheets] = lastDownload()
    expect(name).toMatch(/^dang-ky-max-hang-co-san-\d{12}\.xlsx$/)
    expect(sheets[0]!.rows[0]).toEqual(EX_LIST_HEADERS)
    expect(sheets[0]!.rows[1]![1]).toBe('Max tháng 11')
    fireEvent.click(screen.getByRole('button', { name: /Mở rà soát/ }))
    const review = await screen.findByRole('region', { name: 'Rà soát phiếu' })
    fireEvent.click(within(review).getByRole('button', { name: /Xuất Excel/ }))
    await waitFor(() => expect(book.download).toHaveBeenCalledTimes(2))
    const [file, detail] = lastDownload()
    expect(file).toBe('DKMAXSKU-2-20261120-090000.xlsx')
    expect(detail.map((s) => s.name)).toEqual(['Chi tiết', 'Lịch sử'])
    expect(detail[0]!.rows[3]).toEqual(EX_DETAIL_HEADERS)
    expect(detail[0]!.rows[4]![0]).toBe('100021001')
  })

  it('hàng mới: Xuất Excel danh sách + phiếu đang rà soát (ma trận, ghi chú, lịch sử)', async () => {
    setThietLapRole('warehouse')
    page(<StockMaxNewPage />)
    expect(await screen.findByText('Hàng Meiji mới')).toBeTruthy()
    fireEvent.click(screen.getByRole('button', { name: /Xuất Excel/ }))
    await waitFor(() => expect(book.download).toHaveBeenCalledTimes(1))
    expect(lastDownload()[1][0]!.rows.slice(0, 2)).toEqual([NW_LIST_HEADERS, ['DKMAX-1-20261121-1', 'Hàng Meiji mới', 'open', 2, 2, expect.any(Number)]])
    fireEvent.click(screen.getByRole('button', { name: /Mở rà soát/ }))
    const review = await screen.findByRole('region', { name: 'Rà soát phiếu' })
    fireEvent.click(within(review).getByRole('button', { name: /Xuất Excel/ }))
    await waitFor(() => expect(book.download).toHaveBeenCalledTimes(2))
    const [file, sheets] = lastDownload()
    expect(file).toBe('DKMAX-1-20261121-1.xlsx')
    expect(sheets.map((s) => s.name)).toEqual(['Đăng ký max', 'Ghi chú shop', 'Lịch sử'])
    expect(sheets[0]!.rows[0]!.slice(5)).toEqual(['SHOP2', 'SHOP3'])
  })

  it('hàng mới: Tải mẫu Excel; Nhập Excel xem trước lỗi (chặn nhập) → file đúng thì điền form + chọn shop → Tạo phiếu qua REST cũ', async () => {
    setThietLapRole('warehouse')
    page(<StockMaxNewPage />)
    await screen.findByText('Hàng Meiji mới')
    fireEvent.click(screen.getByRole('tab', { name: 'Tạo phiếu đăng ký' }))
    const form = screen.getByRole('region', { name: 'Tạo phiếu đăng ký' })
    await within(form).findByRole('checkbox', { name: 'Chọn Shop Cầu Giấy (giả)' })
    fireEvent.click(within(form).getByRole('button', { name: /Tải mẫu Excel/ }))
    await waitFor(() => expect(book.download).toHaveBeenCalledTimes(1))
    expect(lastDownload()[0]).toBe('mau-nhap-san-pham-dang-ky-max.xlsx')
    expect(lastDownload()[1][1]!.rows.map((r) => r[1])).toEqual(['Mã shop', 'SHOP2', 'SHOP3'])

    fireEvent.click(within(form).getByRole('button', { name: /Nhập Excel/ }))
    let dialog = await screen.findByRole('dialog')
    const bad = xlsxFile({ 'San pham': [NW_TEMPLATE_HEADERS, ['', 'Hàng thiếu ảnh', '', '', '', '']], Shop: [['Chọn (x)', 'Mã shop'], ['x', 'SHOP9']] })
    fireEvent.change(within(dialog).getByLabelText('Chọn file Excel'), { target: { files: [bad] } })
    expect(await within(dialog).findByText('Thiếu URL hình ảnh')).toBeTruthy()
    expect(within(dialog).getByText('Dòng 2: shop SHOP9 không có trong danh sách shop con.')).toBeTruthy()
    expect(within(dialog).getByRole('button', { name: 'Đồng ý nhập' })).toBeDisabled()

    const good = xlsxFile({
      'San pham': [NW_TEMPLATE_HEADERS, ['MEIJI-01', '', '', '', '', ''], ['', 'Sữa mới 400g', 'https://example.com/moi.png', '250000', '893111', 'hộp giấy']],
      Shop: [['Chọn (x)', 'Mã shop', 'Tên shop', 'Blog ID'], ['', 'SHOP2', '', 2], ['x', 'SHOP3', '', 3]],
    })
    dialog = screen.getByRole('dialog')
    fireEvent.change(within(dialog).getByLabelText('Chọn file Excel'), { target: { files: [good] } })
    expect(await within(dialog).findByText('2/2 dòng hợp lệ, có thể nhập vào phiếu.')).toBeTruthy()
    fireEvent.click(within(dialog).getByRole('button', { name: 'Đồng ý nhập' }))
    expect(toast.success).toHaveBeenCalledWith('Đã nhập 2 sản phẩm vào phiếu')
    const added = within(screen.getByRole('list', { name: 'Sản phẩm đã thêm' }))
    expect(added.getByText('Meiji Step 800g')).toBeTruthy()
    expect(added.getByText('Sữa mới 400g')).toBeTruthy()
    expect(screen.getByText(/đã chọn 1/)).toBeTruthy()

    fireEvent.click(within(form).getByRole('button', { name: /^Tạo phiếu$/ }))
    await waitFor(() => expect(toast.success).toHaveBeenCalledWith('Đã tạo phiếu'))
    expect(thietLapCalls.filter((c) => c.path === '/stock-max/new').map((c) => c.body)).toEqual([
      {
        request_title: '', note: '', shop_ids: [3],
        products: [
          { global_product_name_id: '501', product_name: 'Meiji Step 800g', thumbnail_url: 'https://example.com/meiji.png', suggested_price: '520000', supplier_barcode: '4902705', product_description: '' },
          { global_product_name_id: '', product_name: 'Sữa mới 400g', thumbnail_url: 'https://example.com/moi.png', suggested_price: '250000', supplier_barcode: '893111', product_description: 'hộp giấy' },
        ],
      },
    ])
  })
})
