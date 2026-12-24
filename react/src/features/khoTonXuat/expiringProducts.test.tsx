// [2026-12-22] Màn "Theo dõi sản phẩm": so với bản chạy thật trang PHP cũ (pos-expiring.php + pos-smart-grid + pos-table-excel-tools)
// trên CÙNG tệp mẫu. legacy = docs/view-framework/evidence/pos-expiring/legacy-capture.json (chép vào mocks/fixtures).
import type { ReactNode } from 'react'
import { act, fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { http, HttpResponse } from 'msw'
import { MemoryRouter } from 'react-router-dom'
import { afterAll, afterEach, beforeAll, describe, expect, it, vi } from 'vitest'
import type { ExpiringPayload, ExpiringProduct } from '@/api/expiringProducts'
import { wpRestUrl } from '@/api/wpRest'
import { filterByColumns } from '@/shared/table/columnFilter'
import { sortRows } from '@/shared/table/grid'
import { server } from '@/mocks/node'
import payloadJson from '@/mocks/fixtures/expiring-products.json'
import legacyJson from '@/mocks/fixtures/expiring-products.legacy.json'
import ExpiringProductsPage from './ExpiringProductsPage'
import {
  EXPIRING_FILTER_COLUMNS, EXPIRING_SORT_COLUMNS, daysMeta, detailRows, displayOrder, expiringFileName, expiringSheetRows, expiringTotals,
  filterGroups, groupOptions, hsdCell, num, price,
} from './expiringRows'

const xlsx = vi.hoisted(() => ({ downloadXlsx: vi.fn(async () => {}), fileStamp: () => '202612220900' }))
vi.mock('@/shared/excel', () => xlsx)
const toast = vi.hoisted(() => ({ success: vi.fn(), error: vi.fn(), info: vi.fn() }))
vi.mock('sonner', () => ({ toast }))

const payload = payloadJson as unknown as ExpiringPayload
type LegacyView = {
  rows: string[][]; headers: string[]; footer: string[][]; meta: string; chips: string[]; badgeClasses: string[]
  exportName: string; exportSheet: string; exportRows: (string | number)[][]; filtered: Record<string, string[]>
  chipFiltered: string[]; chipMeta: string; details: Record<string, { type: string; title: string; summary: string; list: string[]; closedByEsc: boolean }>
  sortedByPriceAsc: string[]; sortedByHsdAsc: string[]; hasHsdRows: string[]
}
const legacy = (legacyJson as unknown as { requests: string[]; views: Record<string, LegacyView> })
const old = legacy.views['1366']!
const ordered = displayOrder(payload.products)
const skus = (rows: readonly ExpiringProduct[]) => rows.map((p) => p.sku)
const NO_MATCH = 'Không có sản phẩm phù hợp bộ lọc đang chọn.'
const filterBy = (key: string, value: string) => skus(filterByColumns(ordered, EXPIRING_FILTER_COLUMNS, { [key]: value }))
const TONE_OF: Record<string, string> = { 'tgs-days-critical': 'critical', 'tgs-days-warning': 'warning', 'tgs-days-normal': 'normal' }

beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
afterAll(() => server.close())
afterEach(() => {
  server.resetHandlers()
  vi.clearAllMocks()
})

const mount = (el: ReactNode = <ExpiringProductsPage />) =>
  render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <MemoryRouter>{el}</MemoryRouter>
    </QueryClientProvider>,
  )

describe('phép tính khớp trang cũ (cùng tệp mẫu)', () => {
  it('thứ tự mặc định và chữ từng ô như bảng cũ', () => {
    expect(old.headers).toEqual(['#', 'SKU', 'Sản phẩm', 'Giá', 'SL', 'Tồn max', 'HSD'])
    const mine = ordered.map((p, i) => [String(i + 1), p.sku, p.product_name, price(p.sale_price), num(p.total_qty), num(p.max_qty), hsdCell(p).text])
    expect(mine).toEqual(old.rows)
  })

  it('mốc màu số ngày: ≤ 7 đỏ (kể cả quá hạn, hôm nay), ≤ 15 vàng, còn lại / không HSD xanh', () => {
    expect(ordered.map((p) => hsdCell(p).tone)).toEqual(old.badgeClasses.map((c) => TONE_OF[c.split(' ').pop()!]))
    expect(daysMeta(-3)).toEqual({ tone: 'critical', text: 'Đã quá hạn 3 ngày' })
    expect(daysMeta(0)).toEqual({ tone: 'critical', text: 'Còn 0 ngày' })
    expect(daysMeta(7)).toEqual({ tone: 'critical', text: 'Còn 7 ngày' })
    expect(daysMeta(8)).toEqual({ tone: 'warning', text: 'Còn 8 ngày' })
    expect(daysMeta(15)).toEqual({ tone: 'warning', text: 'Còn 15 ngày' })
    expect(daysMeta(16)).toEqual({ tone: 'normal', text: 'Còn 16 ngày' })
    expect(daysMeta(null)).toEqual({ tone: 'normal', text: 'Chưa có date' })
  })

  it('chip tổng hợp và chân bảng như trang cũ (không cộng cột Giá)', () => {
    const t = expiringTotals(ordered)
    expect(`Tổng SKU: ${num(t.products)}Có theo dõi: ${num(t.tracking)}Không theo dõi: ${num(t.nonTracking)}Tổng hàng: ${num(t.qty)}`).toBe(old.meta)
    const [count, , , , qty, max] = old.footer[0]!
    expect([num(t.products), num(t.qty), num(t.max)]).toEqual([count, qty, max])
  })

  it('lọc từng cột cho cùng kết quả (chữ thường, ngày, số đã định dạng, "Còn N ngày", "Không HSD")', () => {
    for (const [k, want] of Object.entries(old.filtered)) {
      const [id = '', value = ''] = k.split('=')
      const key = id.replace('#tgs-filter-', '')
      const got = filterBy(key, value)
      if (key === 'product' && value === 'bot') {
        // Khác có chủ đích: lọc chữ của khung bảng chung bỏ dấu (trang cũ phân biệt dấu nên "bot" không ra "Bột").
        expect(want).toEqual([NO_MATCH])
        expect(got).toEqual(filterBy('product', 'bột'))
        continue
      }
      expect(got, k).toEqual(want[0] === NO_MATCH ? [] : want)
    }
  })

  it('nhóm chiến lược: nhãn + số, chọn nhiều, xếp theo thứ tự nhóm', () => {
    const opts = groupOptions(ordered)
    expect(opts.map((o) => `${o.name}${o.count}`)).toEqual(old.chips)
    const only = filterGroups(ordered, [opts[0]!.name])
    expect(skus(only)).toEqual(old.chipFiltered)
    const t = expiringTotals(only)
    expect(`Tổng SKU: ${t.products}Có theo dõi: ${t.tracking}Không theo dõi: ${t.nonTracking}Tổng hàng: ${num(t.qty)}`).toBe(old.chipMeta)
    expect(filterGroups(ordered, opts.map((o) => o.name)).length).toBe(3)
    expect(filterGroups(ordered, []).length).toBe(ordered.length)
  })

  it('hộp chi tiết cộng số lượng theo mốc HSD; mốc 0 ngày xếp đúng chỗ (trang cũ đẩy xuống cuối)', () => {
    for (const [sku, want] of Object.entries(old.details)) {
      const p = ordered.find((x) => x.sku === sku)!
      const rows = detailRows(p)
      const total = rows.reduce((s, r) => s + r.quantity, 0)
      expect(`${num(total)} sản phẩm trên ${rows.length} mốc HSD`).toBe(want.summary)
      const mine = rows.map((r) => `Hạn dùng: ${r.exp || 'Không HSD'}Số lượng: ${num(r.quantity)}${daysMeta(r.days).text}`)
      if (sku === '160219002') expect(mine).toEqual([...want.list].reverse())
      else expect(mine).toEqual(want.list)
      expect(p.is_tracking ? 'Có theo dõi' : 'Không theo dõi').toBe(want.type)
    }
  })

  it('sắp xếp theo tiêu đề: Giá như trang cũ; HSD tăng dần, sản phẩm không có ngày nằm cuối', () => {
    expect(skus(sortRows(ordered, EXPIRING_SORT_COLUMNS, { key: 'price', direction: 'ascending' }))).toEqual(old.sortedByPriceAsc)
    const hsd = skus(sortRows(ordered, EXPIRING_SORT_COLUMNS, { key: 'expiry', direction: 'ascending' }))
    const noDate = old.sortedByHsdAsc[0]
    expect(hsd).toEqual([...old.sortedByHsdAsc.slice(1), noDate])
    const desc = skus(sortRows(ordered, EXPIRING_SORT_COLUMNS, { key: 'expiry', direction: 'descending' }))
    expect(desc.at(-1)).toBe(noDate)
    expect(desc[0]).toBe('200005')
  })

  it('Excel: cùng tiêu đề, dòng, kiểu số / chữ (SKU giữ số 0 đầu), tên tệp; dòng tổng bỏ tổng đơn giá', () => {
    const rows = expiringSheetRows(ordered)
    expect(rows.slice(0, -1)).toEqual(old.exportRows.slice(0, -1))
    const legacyFoot = old.exportRows.at(-1)!
    expect(rows.at(-1)).toEqual([legacyFoot[0], '', '', '', legacyFoot[4], legacyFoot[5], ''])
    expect(typeof rows[4]![1]).toBe('string')
    expect(rows[4]![1]).toBe('0089000123')
    expect(expiringFileName('2026-12-22')).toBe(old.exportName)
    expect(old.exportSheet).toBe('Dữ liệu')
  })

  it('trang cũ gửi days=0 + hsd_filter; REST nhận cùng hsd_filter', () => {
    expect(legacy.requests[0]).toContain('days=0&hsd_filter=all')
    expect(legacy.requests[1]).toContain('hsd_filter=has_hsd')
  })
})

describe('màn React', () => {
  it('đang tải → bảng 7 dòng, chip tổng, nhóm chiến lược, "Cập nhật lúc"', async () => {
    mount()
    expect(screen.getByText('Đang tổng hợp dữ liệu sản phẩm...')).toBeInTheDocument()
    const table = await screen.findByRole('table')
    const body = within(table).getAllByRole('row').slice(2, -1)
    expect(body.map((r) => within(r).getAllByRole('cell')[1]!.textContent)).toEqual(old.rows.map((r) => r[1]))
    expect(screen.getByText('Tổng SKU: 7')).toBeInTheDocument()
    expect(screen.getByText('Tổng hàng: 106,5')).toBeInTheDocument()
    expect(screen.getByTestId('tong-sl')).toHaveTextContent('106,5')
    expect(screen.getByTestId('tong-max')).toHaveTextContent('116')
    expect(screen.getByText(/^Cập nhật lúc \d{2}:\d{2} - \d{2}\/\d{2}\/\d{4}$/)).toBeInTheDocument()
    expect(screen.getByLabelText('Chọn nhóm SG01 - Sữa bột')).toBeInTheDocument()
  })

  it('lọc cột + nhóm, Xóa bộ lọc cột trả lại đủ dòng', async () => {
    mount()
    await screen.findByRole('table')
    fireEvent.change(screen.getByLabelText('Lọc HSD'), { target: { value: 'còn 0 ngày' } })
    expect(screen.getAllByRole('row')).toHaveLength(2 + 1 + 1)
    expect(screen.getByText('Bột ăn dặm Gerber')).toBeInTheDocument()
    fireEvent.change(screen.getByLabelText('Lọc HSD'), { target: { value: '' } })
    fireEvent.click(screen.getByLabelText('Chọn nhóm SG01 - Sữa bột'))
    expect(screen.getByText('Tổng SKU: 2')).toBeInTheDocument()
    fireEvent.change(screen.getByLabelText('Lọc SKU'), { target: { value: 'không có' } })
    expect(screen.getByText(NO_MATCH)).toBeInTheDocument()
    fireEvent.click(screen.getByRole('button', { name: /Xóa bộ lọc cột/ }))
    expect(screen.getByText('Tổng SKU: 7')).toBeInTheDocument()
    expect(screen.getByLabelText('Lọc SKU')).toHaveValue('')
    expect(screen.getByLabelText('Chọn nhóm SG01 - Sữa bột')).not.toBeChecked()
  })

  it('bấm tiêu đề Giá: tăng → giảm → bỏ (về thứ tự mặc định)', async () => {
    mount()
    await screen.findByRole('table')
    const firstSku = () => within(screen.getAllByRole('row')[2]!).getAllByRole('cell')[1]!.textContent
    const head = screen.getByRole('button', { name: /Giá/ })
    fireEvent.click(head)
    expect(firstSku()).toBe(old.sortedByPriceAsc[0])
    fireEvent.click(head)
    expect(firstSku()).toBe(old.sortedByPriceAsc.at(-1))
    fireEvent.click(head)
    expect(firstSku()).toBe(old.rows[0]![1])
  })

  it('Bộ lọc HSD = Có HSD gọi lại máy chủ với hsd_filter=has_hsd', async () => {
    const seen: string[] = []
    server.events.on('request:start', ({ request }) => {
      if (request.url.includes('/expiring-products')) seen.push(new URL(request.url).searchParams.get('hsd_filter') ?? '')
    })
    mount()
    await screen.findByRole('table')
    fireEvent.change(screen.getByLabelText('Bộ lọc HSD'), { target: { value: 'has_hsd' } })
    await waitFor(() => expect(screen.getByText('Tổng SKU: 6')).toBeInTheDocument())
    expect(screen.queryByText('Khăn giấy Pulppy')).not.toBeInTheDocument()
    const body = screen.getAllByRole('row').slice(2, -1).map((r) => within(r).getAllByRole('cell')[1]!.textContent)
    expect([...body].sort()).toEqual([...old.hasHsdRows].sort())
    expect(seen).toEqual(['all', 'has_hsd'])
    server.events.removeAllListeners()
  })

  it('hộp chi tiết: mở từ nút kính lúp, Esc đóng, focus về nút', async () => {
    mount()
    await screen.findByRole('table')
    const opener = screen.getByRole('button', { name: 'Xem chi tiết hạn dùng Sữa Biomil Plus 1 400g' })
    opener.focus()
    fireEvent.click(opener)
    const dialog = await screen.findByRole('dialog')
    expect(within(dialog).getByText('Có theo dõi')).toBeInTheDocument()
    expect(dialog).toHaveTextContent(old.details['100021001']!.summary)
    expect(within(dialog).getAllByRole('listitem').map((li) => li.textContent)).toEqual(old.details['100021001']!.list)
    fireEvent.keyDown(dialog, { key: 'Escape' })
    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument())
    await waitFor(() => expect(opener).toHaveFocus())
  })

  it('Xuất Excel: các dòng đang hiện, đúng tên tệp; bấm đôi chỉ xuất một lần', async () => {
    let release!: () => void
    xlsx.downloadXlsx.mockImplementationOnce(() => new Promise<void>((r) => { release = r }))
    mount()
    await screen.findByRole('table')
    fireEvent.change(screen.getByLabelText('Lọc SKU'), { target: { value: '2000' } })
    const btn = screen.getByRole('button', { name: /Xuất Excel/ })
    fireEvent.click(btn)
    fireEvent.click(btn)
    expect(xlsx.downloadXlsx).toHaveBeenCalledTimes(1)
    const [name, sheet, rows] = xlsx.downloadXlsx.mock.calls[0] as unknown as [string, string, (string | number)[][]]
    expect(name).toMatch(/^thong-ke-san-pham-han-dung-\d{2}-\d{2}-\d{4}\.xlsx$/)
    expect(sheet).toBe('Dữ liệu')
    expect(rows.slice(1, -1).map((r) => r[1])).toEqual(old.filtered['#tgs-filter-sku=2000'])
    await act(async () => release())
  })

  it('không có dòng nào thì không xuất, báo câu', async () => {
    mount()
    await screen.findByRole('table')
    fireEvent.change(screen.getByLabelText('Lọc SKU'), { target: { value: 'zzz' } })
    fireEvent.click(screen.getByRole('button', { name: /Xuất Excel/ }))
    expect(xlsx.downloadXlsx).not.toHaveBeenCalled()
    expect(toast.info).toHaveBeenCalledWith('Không có sản phẩm nào để xuất.')
  })

  it('rỗng: máy chủ trả không sản phẩm → câu trống, không lỗi', async () => {
    server.use(http.get(wpRestUrl('/expiring-products'), () => HttpResponse.json({ ...payload, products: [], summary: { total_products: 0, tracking_products: 0, non_tracking_products: 0 } })))
    mount()
    expect(await screen.findByText(NO_MATCH)).toBeInTheDocument()
    expect(screen.queryAllByRole('alert')).toHaveLength(0)
  })

  it('lỗi 503 (nguồn global chưa sẵn sàng) và 403 (chưa được cấp quyền) hiện câu của máy chủ, có Thử lại', async () => {
    server.use(http.get(wpRestUrl('/expiring-products'), () => HttpResponse.json({ code: 'not_ready', message: 'Nguon san pham global chua san sang', data: { status: 503 } }, { status: 503 })))
    const view = mount()
    expect(await screen.findByRole('alert')).toHaveTextContent('Nguon san pham global chua san sang')
    expect(screen.getByRole('button', { name: /Thử lại/ })).toBeInTheDocument()
    view.unmount()
    server.use(http.get(wpRestUrl('/expiring-products'), () => HttpResponse.json({ code: 'rest_forbidden', message: 'Tài khoản chưa được cấp quyền POS ở cửa hàng này.', data: { status: 403 } }, { status: 403 })))
    mount()
    expect(await screen.findByRole('alert')).toHaveTextContent('Tài khoản chưa được cấp quyền POS ở cửa hàng này.')
  })
})
