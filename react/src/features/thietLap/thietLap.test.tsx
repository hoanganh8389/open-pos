// [2026-11-25 Võ Hoàng] Kiểm 3 màn Thiết lập trên REST giả tgs-pos/v1 (wpThietLap): đăng ký max hàng có sẵn / hàng mới, kệ kiểm kho (đóng góp)
import type { ReactNode } from 'react'
import { fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { MemoryRouter } from 'react-router-dom'
import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import { resetWpThietLapMock, setThietLapRole, thietLapCalls } from '@/mocks/handlers/group-b/wpThietLap'
import { server } from '@/mocks/node'
import ShelfLayoutPage from './ShelfLayoutPage'
import StockMaxExistingPage from './StockMaxExistingPage'
import StockMaxNewPage from './StockMaxNewPage'
import {
  applySellSpeed, collectCreateItems, mergeLoaded, moveShelf, moveSku, numberValue, parseShelfSheet, shelvesFromGroups, warningFor, type Change,
} from './thietLap'

const toast = vi.hoisted(() => ({ success: vi.fn(), error: vi.fn(), info: vi.fn() }))
vi.mock('sonner', () => ({ toast }))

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
const callsTo = (path: string) => thietLapCalls.filter((c) => c.path === path).map((c) => c.body)

describe('hàm dùng chung (chép phép tính JS trang cũ)', () => {
  it('cảnh báo dòng + dòng đem đi tạo phiếu', () => {
    expect(numberValue('')).toBeNull()
    expect(numberValue('1,5')).toBe(1.5)
    expect(numberValue('abc')).toBe(false)
    expect(warningFor(30, null).text).toBe('-')
    expect(warningFor(30, false).text).toBe('Max mới không hợp lệ')
    expect(warningFor(30, 30).text).toBe('Không đổi, sẽ bỏ qua')
    expect(warningFor(30, 45).text).toBe('Sẽ cập nhật: 30 → 45')
    const p = (sku: string, cur: string) => ({ product_sku: sku, product_name: sku, current_max_qty: cur })
    const changes: Record<string, Change> = {
      A: { product: p('A', '30'), raw: '30', proposed: 30, note: '' },
      B: { product: p('B', '0'), raw: '5', proposed: 5, note: 'x' },
      C: { product: p('C', '0'), raw: 'x', proposed: false, note: '' },
      D: { product: p('D', '0'), raw: '', proposed: null, note: 'chỉ ghi chú' },
    }
    expect(collectCreateItems(changes)).toEqual([{ product_sku: 'B', proposed_max_qty: 5, shop_note: 'x' }])
    // Dòng đã gõ lên đầu (kể cả không có trong kết quả tìm); tốc độ bán: đã điền → có bán (tổng giảm dần) → không bán.
    const merged = mergeLoaded([p('X', '0'), p('B', '0'), p('Y', '0')], { B: changes.B!, D: changes.D! })
    expect(merged.map((x) => x.product_sku)).toEqual(['D', 'B', 'X', 'Y'])
    const sorted = applySellSpeed([p('X', '0'), p('B', '0'), p('Y', '0'), p('Z', '0')], { Y: { total: 3, has_sales: true }, Z: { total: 9, has_sales: true } }, { B: changes.B! })
    expect(sorted.map((x) => x.product_sku)).toEqual(['B', 'Z', 'Y', 'X'])
  })

  it('đọc Excel kệ: tìm dòng tiêu đề, kệ trống lấy kệ trên, bỏ mã trùng, nhớ tên mã lạ', () => {
    const res = parseShelfSheet(
      [['Danh sách'], ['Mã hàng', 'Tên hàng', 'Kệ'], ['A1', '', 'Kệ sữa'], ['A2', '', ''], ['A1', '', ''], ['Z9', 'Hàng lạ', 'Kệ mì']],
      { A1: {}, A2: {} },
    )
    expect(res).toEqual({
      shelves: [{ name: 'Kệ sữa', skus: ['A1', 'A2'], collapsed: false }, { name: 'Kệ mì', skus: ['Z9'], collapsed: false }],
      count: 3, dup: 1, unknown: 1, fileNames: { Z9: 'Hàng lạ' },
    })
    expect(parseShelfSheet([['SKU'], ['A1']], {})).toMatchObject({ shelves: [{ name: 'Thứ tự kiểm', skus: ['A1'] }] })
    expect(parseShelfSheet([['Tên'], ['x']], {})).toEqual({ error: 'Không thấy cột "Mã hàng" ở dòng tiêu đề. Dùng file mẫu để nhập cho đúng.' })
    expect(parseShelfSheet([['Mã hàng']], {})).toEqual({ error: 'File không có mã hàng nào.' })
  })

  it('kéo thả: chèn mã trước dòng / cuối kệ, đổi chỗ kệ, nhóm hàng thành kệ', () => {
    const s = [{ name: 'A', skus: ['1', '2', '3'], collapsed: false }, { name: 'B', skus: ['4'], collapsed: false }]
    expect(moveSku(s, '3', 0, 0)[0]!.skus).toEqual(['3', '1', '2'])
    expect(moveSku(s, '1', 1)[1]!.skus).toEqual(['4', '1'])
    expect(moveSku(s, '9', 1, 0)[1]!.skus).toEqual(['9', '4'])
    expect(moveShelf(s, 1, 0).map((x) => x.name)).toEqual(['B', 'A'])
    expect(shelvesFromGroups(['a', 'b', 'c'], { a: { name: '', qty: 0, group: 'G1' }, b: { name: '', qty: 0, group: 'G2' }, c: { name: '', qty: 0, group: 'G1' } }))
      .toEqual([{ name: 'G1', skus: ['a', 'c'], collapsed: true }, { name: 'G2', skus: ['b'], collapsed: true }])
  })
})

describe('Đăng ký max hàng có sẵn', () => {
  it('shop: danh sách phiếu, tạo phiếu từ toàn bộ sản phẩm (bỏ dòng không đổi), mở rà soát', async () => {
    page(<StockMaxExistingPage />)
    expect(await screen.findByText('Max tháng 11')).toBeTruthy()
    expect(screen.getByText('Shop Hoàn Kiếm (giả) · Blog ID 2')).toBeTruthy()
    fireEvent.click(screen.getByRole('tab', { name: 'Tạo phiếu' }))
    fireEvent.click(screen.getByRole('button', { name: /Tham khảo toàn bộ sản phẩm/ }))
    // Xếp theo tốc độ bán: có bán (tổng giảm dần) lên trước.
    await waitFor(() => expect(screen.getByRole('button', { name: 'Chi tiết tốc độ bán 160219002' })).toBeTruthy())
    const skus = screen.getAllByRole('row').slice(1).map((r) => within(r).getAllByRole('cell')[0]!.textContent)
    expect(skus).toEqual(['160219002', '100021001', '100045001Z'])

    fireEvent.change(screen.getByLabelText('Max mới 100021001'), { target: { value: '30' } })
    expect(screen.getByText('Không đổi, sẽ bỏ qua')).toBeTruthy()
    fireEvent.click(screen.getByRole('button', { name: /^Tạo phiếu$/ }))
    expect(toast.error).toHaveBeenCalledWith('Chưa có dòng nào có Max mới khác Max hiện tại.')
    expect(callsTo('/stock-max/existing')).toHaveLength(0)

    fireEvent.change(screen.getByLabelText('Max mới 100021001'), { target: { value: '45' } })
    fireEvent.change(screen.getByLabelText('Ghi chú 100021001'), { target: { value: 'Tết' } })
    expect(screen.getByText('Sẽ cập nhật: 30 → 45')).toBeTruthy()
    expect(screen.getByText(/3 mã · sẽ gửi 1/)).toBeTruthy()
    fireEvent.change(screen.getByLabelText('Tiêu đề phiếu'), { target: { value: 'Max Tết' } })
    fireEvent.click(screen.getByRole('button', { name: /^Tạo phiếu$/ }))
    await waitFor(() => expect(toast.success).toHaveBeenCalledWith('Đã tạo phiếu đăng ký Max.'))
    expect(callsTo('/stock-max/existing')).toEqual([{ request_title: 'Max Tết', note: '', items: [{ product_sku: '100021001', proposed_max_qty: 45, shop_note: 'Tết' }] }])
    // Mở ngay phần rà soát phiếu vừa tạo; shop được sửa phiếu chờ duyệt.
    expect(await screen.findByRole('region', { name: 'Rà soát phiếu' })).toBeTruthy()
    expect(screen.getByText('Max Tết · Chờ kho duyệt')).toBeTruthy()
    expect(screen.getByRole('button', { name: 'Lưu phiếu' })).toBeTruthy()
    expect(screen.queryByRole('button', { name: 'Duyệt phiếu' })).toBeNull()
  })

  it('xem tốc độ bán theo ngày', async () => {
    page(<StockMaxExistingPage />)
    await screen.findByText('Max tháng 11')
    fireEvent.click(screen.getByRole('tab', { name: 'Tạo phiếu' }))
    fireEvent.click(screen.getByRole('button', { name: /Tham khảo toàn bộ sản phẩm/ }))
    fireEvent.click(await screen.findByRole('button', { name: 'Chi tiết tốc độ bán 160219002' }))
    const dlg = await screen.findByRole('dialog')
    expect(within(dlg).getByText('Chi tiết tốc độ bán - 160219002')).toBeTruthy()
    expect(await within(dlg).findByText('17.5')).toBeTruthy()
  })

  it('kho: nhập max kho chốt rồi Duyệt = lưu rà soát trước, đổi trạng thái sau; Cập nhật max cho shop', async () => {
    setThietLapRole('warehouse')
    page(<StockMaxExistingPage />)
    expect(await screen.findByText('Max tháng 11')).toBeTruthy()
    expect(screen.queryByRole('tab', { name: 'Tạo phiếu' })).toBeNull()
    fireEvent.click(screen.getByRole('button', { name: /Mở rà soát/ }))
    fireEvent.change(await screen.findByLabelText('Max kho chốt 100021001'), { target: { value: '38' } })
    fireEvent.change(screen.getByLabelText('Ghi chú kho', { selector: 'textarea' }), { target: { value: 'giảm nhẹ' } })
    fireEvent.click(screen.getByRole('button', { name: 'Duyệt phiếu' }))
    await waitFor(() => expect(toast.success).toHaveBeenCalledWith('Đã duyệt phiếu.'))
    expect(callsTo('/stock-max/existing/1/review')).toEqual([{ warehouse_note: 'giảm nhẹ', items: [{ item_id: '11', warehouse_max_qty: '38', warehouse_note: '' }] }])
    expect(callsTo('/stock-max/existing/1/status')).toEqual([{ status: 'approved' }])
    fireEvent.click(await screen.findByRole('button', { name: 'Cập nhật max cho shop' }))
    await waitFor(() => expect(toast.success).toHaveBeenCalledWith('Đã cập nhật max cho 1 SKU.'))
    expect(thietLapCalls.map((c) => c.path).slice(-2)).toEqual(['/stock-max/existing/1/review', '/stock-max/existing/1/apply'])
  })
})

describe('Đăng ký max hàng mới', () => {
  it('kho: thêm sản phẩm (kiểm tên + ảnh), lấy từ sản phẩm global, chọn shop, tạo phiếu', async () => {
    setThietLapRole('warehouse')
    page(<StockMaxNewPage />)
    expect(await screen.findByText('Hàng Meiji mới')).toBeTruthy()
    fireEvent.click(screen.getByRole('tab', { name: 'Tạo phiếu đăng ký' }))
    const form = screen.getByRole('region', { name: 'Tạo phiếu đăng ký' })
    fireEvent.click(within(form).getByRole('button', { name: /^Tạo phiếu$/ }))
    expect(toast.error).toHaveBeenCalledWith('Vui lòng thêm ít nhất 1 sản phẩm vào phiếu.')
    fireEvent.change(screen.getByLabelText('Tên hàng'), { target: { value: 'Sữa mới' } })
    fireEvent.click(screen.getByRole('button', { name: /Thêm vào phiếu/ }))
    expect(toast.error).toHaveBeenCalledWith('Vui lòng chọn hoặc dán URL ảnh sản phẩm.')

    fireEvent.change(screen.getByLabelText('Tìm sản phẩm global'), { target: { value: 'meiji' } })
    fireEvent.click(await screen.findByRole('option', { name: /Meiji Step 800g/ }))
    expect(screen.getByText('Đã chọn sản phẩm global')).toBeTruthy()
    fireEvent.click(screen.getByRole('button', { name: /Thêm vào phiếu/ }))
    expect(within(screen.getByRole('list', { name: 'Sản phẩm đã thêm' })).getByText('Meiji Step 800g')).toBeTruthy()

    fireEvent.click(await screen.findByRole('checkbox', { name: 'Chọn Shop Cầu Giấy (giả)' }))
    expect(screen.getByText(/đã chọn 1/)).toBeTruthy()
    fireEvent.click(within(form).getByRole('button', { name: /^Tạo phiếu$/ }))
    await waitFor(() => expect(toast.success).toHaveBeenCalledWith('Đã tạo phiếu'))
    expect(callsTo('/stock-max/new')).toEqual([
      {
        request_title: '', note: '', shop_ids: [3],
        products: [{ global_product_name_id: '501', product_name: 'Meiji Step 800g', thumbnail_url: 'https://example.com/meiji.png', suggested_price: '520000', supplier_barcode: '4902705', product_description: '' }],
      },
    ])
  })

  it('kho rà soát: Áp dụng bị chặn khi còn dòng chưa có SKU; Lưu SKU báo lỗi của máy chủ; lưu SKU đúng thì khớp global', async () => {
    setThietLapRole('warehouse')
    page(<StockMaxNewPage />)
    fireEvent.click(await screen.findByRole('button', { name: /Mở rà soát/ }))
    const review = await screen.findByRole('region', { name: 'Rà soát phiếu' })
    expect(within(review).getByText('Chưa có SKU')).toBeTruthy()
    expect(within(review).getByText('Đã khớp global')).toBeTruthy()
    fireEvent.change(within(review).getByLabelText('SKU dòng 72'), { target: { value: 'SAI' } })
    fireEvent.click(within(review).getAllByRole('button', { name: 'Lưu SKU' })[1]!)
    expect(await within(review).findByText('SKU SAI chưa tồn tại trong bảng sản phẩm global.')).toBeTruthy()
    fireEvent.change(within(review).getByLabelText('SKU dòng 72'), { target: { value: 'MEIJI-02' } })
    fireEvent.click(within(review).getAllByRole('button', { name: 'Lưu SKU' })[1]!)
    await waitFor(() => expect(toast.success).toHaveBeenCalledWith('Đã lưu SKU'))
    expect(within(review).getAllByText('Đã khớp global')).toHaveLength(2)
  })

  it('shop: chỉ thấy cột của mình, gõ max → tự lưu ô (source shop)', async () => {
    page(<StockMaxNewPage />)
    fireEvent.click(await screen.findByRole('button', { name: /Mở rà soát/ }))
    const review = await screen.findByRole('region', { name: 'Rà soát phiếu' })
    expect(within(review).queryByText('Shop Cầu Giấy (giả)')).toBeNull()
    expect(within(review).queryByRole('button', { name: 'Duyệt' })).toBeNull()
    fireEvent.change(within(review).getByLabelText('Max Meiji Kid 450g — Shop Hoàn Kiếm (giả)'), { target: { value: '5' } })
    await waitFor(() => expect(toast.success).toHaveBeenCalledWith('Đã lưu ô đăng ký'))
    expect(callsTo('/stock-max/new/7/cell')).toEqual([{ request_item_id: 72, request_shop_id: 81, max_qty: '5', note: '', source: 'shop' }])
  })
})

describe('Sắp xếp kệ kiểm kho', () => {
  it('hiện kệ đã lưu + mã lạ chữ xám, lưu cấu hình, xoá cấu hình phải xác nhận', async () => {
    page(<ShelfLayoutPage />)
    const shelf = await screen.findByRole('region', { name: 'Kệ Kệ sữa bột' })
    expect(within(shelf).getByText('Biomil Plus 1 400g')).toBeTruthy()
    expect(within(shelf).getByText(/shop chưa từng nhập\/bán mã này/)).toBeTruthy()
    expect(screen.getByRole('status').textContent).toMatch(/1 kệ · 1 mã đã xếp \/ 3 mã của shop · 2 mã chưa xếp/)

    fireEvent.click(screen.getByRole('button', { name: 'Mở' }))
    const un = screen.getByRole('region', { name: 'Mã chưa xếp kệ' })
    fireEvent.click(within(un).getByRole('button', { name: 'Chuyển kệ mã 160219002' }))
    fireEvent.click(await screen.findByRole('button', { name: '→ Kệ sữa bột' }))
    expect(screen.getByRole('status').textContent).toMatch(/CHƯA LƯU/)
    fireEvent.click(screen.getByRole('button', { name: 'Lưu cấu hình' }))
    await waitFor(() => expect(toast.success).toHaveBeenCalledWith('Đã lưu 3 mã / 1 kệ.'))
    expect(callsTo('/shelf-layout')).toEqual([{ shelves: [{ name: 'Kệ sữa bột', skus: ['100021001', 'X-KHONG-CO', '160219002'] }] }])

    fireEvent.click(screen.getByRole('button', { name: 'Xoá cấu hình' }))
    fireEvent.click(await screen.findByRole('button', { name: 'Xoá cấu hình', hidden: false }))
    await waitFor(() => expect(toast.success).toHaveBeenCalledWith('Đã xoá cấu hình kệ.'))
    expect(callsTo('/shelf-layout').at(-1)).toEqual({ shelves: [] })
  })

  it('bắt đầu từ thứ tự hiện tại (hỏi thay thế), tách kệ ✂, lấy mẫu shop khác', async () => {
    page(<ShelfLayoutPage />)
    await screen.findByRole('region', { name: 'Kệ Kệ sữa bột' })
    fireEvent.click(screen.getByRole('button', { name: 'Bắt đầu từ thứ tự hiện tại' }))
    fireEvent.click(await screen.findByRole('button', { name: 'Thay' }))
    expect(await screen.findByRole('region', { name: 'Kệ Sữa bột' })).toBeTruthy()
    expect(screen.getByRole('region', { name: 'Kệ Ăn dặm' })).toBeTruthy()

    fireEvent.click(screen.getByRole('button', { name: 'Lấy mẫu' }))
    fireEvent.click(await screen.findByRole('button', { name: 'Thay' }))
    const a = await screen.findByRole('region', { name: 'Kệ Kệ A' })
    await waitFor(() => expect(toast.success).toHaveBeenCalledWith(expect.stringMatching(/^Đã lấy mẫu của Shop Cầu Giấy \(giả\)\./)))
    fireEvent.click(within(a).getByRole('button', { name: 'Mở' }))
    fireEvent.click(within(a).getByRole('button', { name: 'Tách kệ mới từ mã 100045001Z' }))
    const dlg = await screen.findByRole('dialog')
    fireEvent.change(within(dlg).getByLabelText('Tên kệ mới'), { target: { value: 'Kệ B' } })
    fireEvent.click(within(dlg).getByRole('button', { name: 'Đồng ý' }))
    const b = await screen.findByRole('region', { name: 'Kệ Kệ B' })
    expect(within(b).getByText("(Z) Me n' Mil UHT 200ml")).toBeTruthy()
  })
})
