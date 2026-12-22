import 'fake-indexeddb/auto'
import type { ComponentType } from 'react'
import { act, cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { MemoryRouter } from 'react-router-dom'
import { afterAll, afterEach, beforeAll, describe, expect, it, vi } from 'vitest'
import { exchangeTicket } from '@/api/auth'
import { resetDb } from '@/mocks/db'
import { server } from '@/mocks/node'
import CskhLogPage from '@/features/backoffice/CskhLogPage'
import SellingPoliciesPage from '@/features/backoffice/SellingPoliciesPage'
import TaxStatusPage from '@/features/einvoice/TaxStatusPage'
import ChuyenKhoPage from '@/features/khoChuyen/ChuyenKhoPage'
import OverviewPage from '@/features/overview/OverviewPage'
import CashFundPage from '@/features/quy/CashFundPage'
import StockReportPage from '@/features/khoTonXuat/StockReportPage'
import AdjustmentExportPage from '@/features/khoTonXuat/AdjustmentExportPage'

// Tám màn chuyển sang ExcelExportButton: bấm "Xuất Excel" hai lần liền khi tệp đang tạo → chỉ tạo một tệp, nút khoá rồi mở lại.

const toast = vi.hoisted(() => ({ info: vi.fn(), error: vi.fn(), success: vi.fn() }))
vi.mock('sonner', () => ({ toast }))
const excel = vi.hoisted(() => ({ release: () => {}, calls: 0 }))
vi.mock('@/shared/excel', () => ({
  fileStamp: () => '202612220900',
  downloadXlsx: vi.fn(() => {
    excel.calls++
    return new Promise<void>((resolve) => {
      excel.release = resolve
    })
  }),
}))

beforeAll(async () => {
  server.listen({ onUnhandledFrame: 'bypass' })
  resetDb()
  await exchangeTicket('test-ticket')
})
afterAll(() => server.close())
afterEach(() => {
  server.resetHandlers()
  cleanup()
  excel.calls = 0
  vi.clearAllMocks()
})

const SCREENS: { name: string; Page: ComponentType; empty?: string; button?: RegExp }[] = [
  { name: 'cskh-log', Page: CskhLogPage },
  { name: 'selling-policies', Page: SellingPoliciesPage },
  { name: 'einvoice-status', Page: TaxStatusPage },
  { name: 'internal-transfers', Page: ChuyenKhoPage },
  // Dữ liệu giả hôm nay chưa có hàng bán → nhánh rỗng: báo, không tạo tệp.
  { name: 'overview', Page: OverviewPage, empty: 'Không có mặt hàng nào để xuất.' },
  { name: 'cash-fund', Page: CashFundPage },
  { name: 'stock-report', Page: StockReportPage, button: /Xuất đầy đủ/ },
  { name: 'adjustment-export', Page: AdjustmentExportPage },
]

describe.each(SCREENS)('Xuất Excel khoá bấm lặp · $name', ({ Page, empty, button: label = /Xuất Excel/ }) => {
  it('bấm hai lần → một tệp (hoặc báo rỗng); xong thì mở lại nút', async () => {
    render(
      <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
        <MemoryRouter>
          <Page />
        </MemoryRouter>
      </QueryClientProvider>,
    )
    const button = await screen.findByRole('button', { name: label })
    await waitFor(() => expect(screen.queryAllByRole('status').filter((n) => /Đang tải/.test(n.textContent ?? ''))).toHaveLength(0), { timeout: 4000 })
    act(() => {
      fireEvent.click(button)
      fireEvent.click(button)
    })
    if (empty) {
      expect(toast.info).toHaveBeenCalledWith(empty)
      expect(excel.calls).toBe(0)
      return
    }
    await waitFor(() => expect(excel.calls).toBe(1))
    expect(screen.getByRole('button', { name: label })).toBeDisabled()
    await act(async () => excel.release())
    await waitFor(() => expect(screen.getByRole('button', { name: label })).toBeEnabled())
    expect(excel.calls).toBe(1)
  })
})
