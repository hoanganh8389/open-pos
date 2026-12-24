// [2026-12-24 10:02 AM Võ Hoàng] Góp ý 24/12: màn Chính sách bán hàng — không có bộ lọc ngày, chương trình hết hạn không hiện, thẻ hiện
// theo loại (bảng giảm giá, combo mua tặng, mức theo đơn), tìm theo tên sản phẩm (đóng góp)
import 'fake-indexeddb/auto'
import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { http } from 'msw'
import { MemoryRouter } from 'react-router-dom'
import { afterAll, afterEach, beforeAll, describe, expect, it, vi } from 'vitest'
import { exchangeTicket } from '@/api/auth'
import { CORE_BASE, apiUrl } from '@/api/client'
import type { CorePolicy, CorePolicyList } from '@/api/types'
import { localBusinessDate } from '@/features/checkout/checkout'
import { db, resetDb } from '@/mocks/db'
import { server } from '@/mocks/node'
import { ok } from '@/mocks/respond'
import SellingPoliciesPage from './SellingPoliciesPage'

vi.mock('@/shared/excel', () => ({ downloadXlsx: vi.fn(async () => {}), fileStamp: () => '202612240900' }))

const day = (offset: number) => localBusinessDate(new Date(Date.now() + offset * 86_400_000))

beforeAll(async () => {
  server.listen({ onUnhandledFrame: 'bypass' })
  resetDb()
  await exchangeTicket('test-ticket')
})
afterAll(() => server.close())
afterEach(() => {
  server.resetHandlers()
  cleanup()
})

const base = { policyId: 'P', version: 1, scope: {}, effectiveFrom: null, effectiveTo: null, contentHash: 'h', ownerModule: 'ban-hang', store: 'inline' } as const

function setup() {
  const [a, b, c] = db.products
  const policies: CorePolicy[] = [
    { ...base, policyKey: 'KM-GIAM', policyId: 'p1', ruleContract: 'sale.promo.price_lines@2', params: { validTo: day(20), lines: [{ sku: a!.sku, pct: 10 }, { sku: b!.sku, unitPrice: 90000 }, { sku: c!.sku, tiers: [{ min: 3, pct: 5 }, { min: 6, pct: 10 }] }] } },
    { ...base, policyKey: 'KM-TANG', policyId: 'p2', ruleContract: 'sale.promo.buy_x_get_y@2', params: { combos: [{ buy: { items: [{ sku: a!.sku, qty: 2 }] }, get: { options: [{ sku: b!.sku, qty: 1 }] } }] } },
    { ...base, policyKey: 'KM-HET-HAN', policyId: 'p3', ruleContract: 'sale.program.discount@1', params: { sku: a!.sku, discountPct: 5, validFrom: day(-30), validTo: day(-2) } },
    { ...base, policyKey: 'KM-DON', policyId: 'p4', ruleContract: 'sale.promo.order_gift@1', params: { tiers: [{ minOrder: 500000, gifts: [{ sku: c!.sku, qty: 1 }] }] } },
  ]
  // Core trả cả bản hết hạn (giả lập máy chủ cũ) — màn phải tự loại.
  server.use(http.get(apiUrl('/policies', CORE_BASE), () => ok<CorePolicyList>({ asOf: day(0), etag: 'x', items: policies })))
  render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <MemoryRouter>
        <SellingPoliciesPage />
      </MemoryRouter>
    </QueryClientProvider>,
  )
  return { a: a!, b: b!, c: c! }
}

const card = (key: string) => screen.getByRole('button', { name: `Xem chi tiết ${key}` })
/** Chờ thẻ hiện và tên sản phẩm (danh mục máy bán tải sau) đã ghép vào thẻ. */
async function ready(name: string) {
  await screen.findByRole('button', { name: 'Xem chi tiết KM-GIAM' })
  await within(card('KM-GIAM')).findAllByText(name)
}

describe('màn Chính sách bán hàng (góp ý 24/12)', () => {
  it('không có bộ lọc ngày, không có dòng chú thích; chương trình hết hạn không hiện', async () => {
    setup()
    await screen.findByRole('button', { name: 'Xem chi tiết KM-GIAM' })
    expect(screen.queryByLabelText('Hiệu lực tại ngày')).toBeNull()
    expect(screen.queryByText(/phần mềm kế toán phát hành/)).toBeNull()
    expect(screen.queryByRole('button', { name: 'Xem chi tiết KM-HET-HAN' })).toBeNull()
    expect(screen.getByText('3 chương trình đang chạy')).toBeInTheDocument()
  })

  it('giảm giá: bảng Sản phẩm | Mức giảm, tên sản phẩm trước, không còn câu dồn mã', async () => {
    const { a, b, c } = setup()
    await ready(a.name)
    const k = within(card('KM-GIAM'))
    expect(k.getByTestId('policy-headline')).toHaveTextContent('Giảm theo số lượng · 3 sản phẩm')
    const table = within(k.getByTestId('policy-products'))
    expect(table.getByText('Sản phẩm')).toBeInTheDocument()
    expect(table.getByText('Mức giảm')).toBeInTheDocument()
    expect(table.getByText(a.name)).toBeInTheDocument()
    expect(table.getByText('−10%')).toBeInTheDocument()
    expect(table.getByText(`Giá 90.000`)).toBeInTheDocument()
    expect(table.getByText('Từ 3: −5% · Từ 6: −10%')).toBeInTheDocument()
    expect(table.getByText(b.name)).toBeInTheDocument()
    expect(table.getByText(c.name)).toBeInTheDocument()
    expect(k.queryByText(/\(\d+ mã\)/)).toBeNull()
  })

  it('mua X tặng Y: từng combo "Mua 2 × A → Tặng 1 × B"; quà theo đơn: "Đơn từ 500.000 → tặng …"', async () => {
    const { a, b, c } = setup()
    await ready(a.name)
    const combo = within(card('KM-TANG')).getByTestId('policy-combo')
    expect(combo).toHaveTextContent(`Mua 2 × ${a.name}`)
    expect(combo).toHaveTextContent(`→Tặng 1 × ${b.name}`)
    const steps = within(card('KM-DON')).getByTestId('policy-steps')
    expect(steps).toHaveTextContent(`Đơn từ 500.000→tặng 1 × ${c.name}`)
  })

  it('tìm theo tên sản phẩm; bấm thẻ mở hộp chi tiết có bảng', async () => {
    const { c } = setup()
    await ready(c.name)
    fireEvent.change(screen.getByLabelText('Tìm chính sách'), { target: { value: c.name } })
    await waitFor(() => expect(screen.queryByRole('button', { name: 'Xem chi tiết KM-TANG' })).toBeNull())
    expect(card('KM-GIAM')).toBeInTheDocument()
    expect(card('KM-DON')).toBeInTheDocument()
    fireEvent.click(card('KM-GIAM'))
    const dialog = await screen.findByRole('dialog')
    expect(within(dialog).getByTestId('policy-products')).toHaveTextContent('Từ 3: −5% · Từ 6: −10%')
  })
})
