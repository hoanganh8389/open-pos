import 'fake-indexeddb/auto'
import type { ComponentType } from 'react'
import { act, cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { delay, http, HttpResponse } from 'msw'
import { MemoryRouter } from 'react-router-dom'
import { afterAll, afterEach, beforeAll, describe, expect, it, vi } from 'vitest'
import { exchangeTicket } from '@/api/auth'
import { resetDb } from '@/mocks/db'
import { server } from '@/mocks/node'
import ActivityLogPage from '@/features/backoffice/ActivityLogPage'
import CskhLogPage from '@/features/backoffice/CskhLogPage'
import SellingPoliciesPage from '@/features/backoffice/SellingPoliciesPage'
import SettingsPage from '@/features/backoffice/SettingsPage'
import ShopThemePage from '@/features/backoffice/ShopThemePage'
import TrainingPage from '@/features/backoffice/TrainingPage'
import CustomerLookupPage from '@/features/customers/CustomerLookupPage'
import CustomersPage from '@/features/customers/CustomersPage'
import TaxStatusPage from '@/features/einvoice/TaxStatusPage'
import ChuyenKhoPage from '@/features/khoChuyen/ChuyenKhoPage'
import InternalTransferReportPage from '@/features/khoChuyen/InternalTransferReportPage'
import TransferLogPage from '@/features/khoChuyen/TransferLogPage'
import TransferRequestFormPage from '@/features/khoChuyen/TransferRequestFormPage'
import AdjustmentExportPage from '@/features/khoTonXuat/AdjustmentExportPage'
import ExpiringProductsPage from '@/features/khoTonXuat/ExpiringProductsPage'
import StockCardPage from '@/features/khoTonXuat/StockCardPage'
import StockLedgerPage from '@/features/khoTonXuat/StockLedgerPage'
import StockReportPage from '@/features/khoTonXuat/StockReportPage'
import LocalSyncPage from '@/features/localSync/LocalSyncPage'
import OrdersPage from '@/features/orders/OrdersPage'
import OverviewPage from '@/features/overview/OverviewPage'
import PaymentTransactionsPage from '@/features/payments/PaymentTransactionsPage'
import QrConfigPage from '@/features/qrConfig/QrConfigPage'
import CashFundPage from '@/features/quy/CashFundPage'
import MoneyTransferCreatePage from '@/features/quy/MoneyTransferCreatePage'
import MoneyTransferPage from '@/features/quy/MoneyTransferPage'
import CategorySalesPage from '@/features/reports/CategorySalesPage'
import DailySalesPage from '@/features/reports/DailySalesPage'
import SalesCollectionPage from '@/features/reports/SalesCollectionPage'
import SalesReportPage from '@/features/reports/SalesReportPage'
import SalesSummaryPage from '@/features/reports/SalesSummaryPage'
import ReturnsPage from '@/features/returns/ReturnsPage'
import ShiftPage from '@/features/shift/ShiftPage'
import ShelfLayoutPage from '@/features/thietLap/ShelfLayoutPage'
import StockMaxExistingPage from '@/features/thietLap/StockMaxExistingPage'
import StockMaxNewPage from '@/features/thietLap/StockMaxNewPage'

// POS-25: ma trận trạng thái Đọc theo màn (route ngoài màn bán). Mọi yêu cầu mạng của màn bị thay bằng:
//   loading   — treo không trả → có khung "đang tải" (role=status), không có nội dung lỗi;
//   error     — 500 → khung lỗi (role=alert) có câu máy chủ;
//   forbidden — 403 kèm câu quyền của máy chủ → khung lỗi hiện đúng câu đó (màn không tự đoán quyền);
//   stale     — tải được rồi làm mới hỏng → vẫn giữ nội dung cũ, có khung lỗi phía trên.
// "empty" kiểm riêng theo màn (mỗi API có khuôn rỗng khác nhau) ở các tệp test của từng màn — xem docs/view-framework/pending/ui-lifecycle.md.

vi.mock('@/shared/excel', () => ({ downloadXlsx: vi.fn(async () => {}), fileStamp: () => '202612220900' }))

beforeAll(() => server.listen({ onUnhandledFrame: 'bypass' }))
afterAll(() => server.close())
// Phiên máy bán thật (vé SSO giả) như các test màn: API kế toán cần phiên + chi nhánh.
beforeAll(async () => {
  resetDb()
  await exchangeTicket('test-ticket')
})
afterEach(() => {
  server.resetHandlers()
  cleanup()
})

/** `prepare`: thao tác người dùng để màn bắt đầu đọc (vd Tra cứu cần gõ số rồi bấm). */
type Screen = { route: string; Page: ComponentType; at?: string; prepare?: () => void }
const SCREENS: Screen[] = [
  { route: 'orders', Page: OrdersPage },
  { route: 'returns', Page: ReturnsPage },
  { route: 'customers', Page: CustomersPage },
  {
    route: 'customer-lookup',
    Page: CustomerLookupPage,
    prepare: () => {
      fireEvent.change(screen.getByLabelText('SĐT hoặc tên khách'), { target: { value: '0900' } })
      fireEvent.click(screen.getByRole('button', { name: /Tra cứu/ }))
    },
  },
  { route: 'overview', Page: OverviewPage },
  { route: 'shift', Page: ShiftPage },
  { route: 'sales-report', Page: SalesReportPage },
  { route: 'sales-summary', Page: SalesSummaryPage },
  { route: 'sales-collection', Page: SalesCollectionPage },
  { route: 'category-sales', Page: CategorySalesPage },
  { route: 'daily-sales', Page: DailySalesPage },
  { route: 'selling-policies', Page: SellingPoliciesPage },
  { route: 'cskh-log', Page: CskhLogPage },
  { route: 'activity-log', Page: ActivityLogPage },
  { route: 'settings', Page: SettingsPage },
  { route: 'shop-theme', Page: ShopThemePage },
  { route: 'training', Page: TrainingPage },
  { route: 'payments', Page: PaymentTransactionsPage },
  { route: 'einvoice-status', Page: TaxStatusPage },
  { route: 'qr-config', Page: QrConfigPage },
  { route: 'internal-transfers', Page: ChuyenKhoPage },
  { route: 'transfer-log', Page: TransferLogPage },
  { route: 'internal-transfer-report', Page: InternalTransferReportPage },
  { route: 'cash-fund', Page: CashFundPage },
  { route: 'money-transfer', Page: MoneyTransferPage },
  { route: 'money-transfer-create', Page: MoneyTransferCreatePage },
  { route: 'stock-report', Page: StockReportPage },
  { route: 'stock-ledger', Page: StockLedgerPage },
  { route: 'stock-card', Page: StockCardPage, at: '/?sku=100021001' },
  { route: 'adjustment-export', Page: AdjustmentExportPage },
  { route: 'expiring-products', Page: ExpiringProductsPage },
  { route: 'stock-max-existing', Page: StockMaxExistingPage },
  { route: 'stock-max-new', Page: StockMaxNewPage },
  { route: 'shelf-layout', Page: ShelfLayoutPage },
  { route: 'transfer-request-form', Page: TransferRequestFormPage },
  { route: 'local-sync', Page: LocalSyncPage }, // [2026-12-31 Võ Hoàng] hộp thư + đối soát shop local
]

const FORBIDDEN = 'Bạn không có quyền xem dữ liệu này.'
const SERVER_DOWN = 'Máy chủ đang bảo trì, thử lại sau.'
const failAll = (status: number, message: string) =>
  http.all('*', () => HttpResponse.json({ ok: false, code: status === 403 ? 'rest_forbidden' : 'server_error', message, error: { code: status === 403 ? 'FORBIDDEN' : 'INTERNAL', message }, data: { status } }, { status }))

function mount({ Page, at = '/', prepare }: Screen) {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  render(
    <QueryClientProvider client={client}>
      <MemoryRouter initialEntries={[at]}>
        <Page />
      </MemoryRouter>
    </QueryClientProvider>,
  )
  prepare?.()
  return client
}

const alerts = () => screen.queryAllByRole('alert').map((a) => a.textContent ?? '').join(' | ')

describe.each(SCREENS)('ma trận trạng thái · $route', (s) => {
  it('loading: có khung đang tải, chưa có lỗi', async () => {
    server.use(http.all('*', async () => {
      await delay('infinite')
      return HttpResponse.json({})
    }))
    mount(s)
    await waitFor(() => expect(screen.queryAllByRole('status').length).toBeGreaterThan(0))
    expect(screen.queryAllByRole('alert')).toHaveLength(0)
  })

  it('error: 500 → khung lỗi có câu máy chủ', async () => {
    server.use(failAll(500, SERVER_DOWN))
    mount(s)
    // Lỗi 5xx của API kế toán được đổi thành câu chung "Máy chủ đang lỗi…" (client.ts); website giữ câu của máy chủ.
    await waitFor(() => expect(alerts()).toMatch(new RegExp(`${SERVER_DOWN}|Máy chủ đang lỗi`)), { timeout: 4000 })
  })

  it('permission-denied: 403 → hiện đúng câu quyền của máy chủ', async () => {
    server.use(failAll(403, FORBIDDEN))
    mount(s)
    await waitFor(() => expect(alerts()).toContain(FORBIDDEN), { timeout: 4000 })
  })

  it('stale: làm mới hỏng → giữ nội dung cũ, báo lỗi phía trên', async () => {
    const client = mount(s)
    await waitFor(() => expect(client.isFetching()).toBe(0), { timeout: 4000 })
    await waitFor(() => expect(screen.queryAllByRole('status').filter((n) => /Đang tải/.test(n.textContent ?? ''))).toHaveLength(0))
    const before = document.body.textContent ?? ''
    server.use(failAll(500, SERVER_DOWN))
    await act(async () => {
      await client.refetchQueries({ type: 'active' })
    })
    await waitFor(() => expect(alerts()).toMatch(new RegExp(`${SERVER_DOWN}|Máy chủ đang lỗi`)))
    // Nội dung cũ còn nguyên (không bị thay bằng khung tải / khung lỗi toàn màn).
    const after = document.body.textContent ?? ''
    expect(after.length).toBeGreaterThanOrEqual(before.length * 0.9)
  })
})

// empty: API trả khuôn rỗng hợp lệ → màn hiện câu trống của màn (EmptyRow / Empty), không hiện lỗi, không treo khung tải.
const EMPTY: { route: string; Page: ComponentType; path: string; body: unknown; text: RegExp }[] = [
  { route: 'money-transfer', Page: MoneyTransferPage, path: '/cash-transfers', body: { rows: [], total: 0, branch_code: '26002', accounting_ready: true }, text: /Chưa có phiếu chuyển tiền/ },
  { route: 'payments', Page: PaymentTransactionsPage, path: '/payments/transactions', body: { rows: [], total: 0, page: 0, size: 50 }, text: /Không có giao dịch|Không có dữ liệu|Chưa có giao dịch/ },
  { route: 'stock-report', Page: StockReportPage, path: '/stock-report', body: { rows: [], shop: 'Shop' }, text: /Không có dữ liệu tồn kho/ },
  { route: 'stock-ledger', Page: StockLedgerPage, path: '/stock-ledger', body: { from: '2026-12-22', to: '2026-12-22', shop: 'Shop', rows: [] }, text: /Không có dòng|Không có dữ liệu|Không có giao dịch/ },
  { route: 'expiring-products', Page: ExpiringProductsPage, path: '/expiring-products', body: { days_filter: 0, hsd_filter: 'all', summary: { total_products: 0, tracking_products: 0, non_tracking_products: 0 }, products: [] }, text: /Không có sản phẩm phù hợp bộ lọc đang chọn/ },
  { route: 'cskh-log', Page: CskhLogPage, path: '/cskh', body: { from: '2026-12-22', to: '2026-12-22', rows: [] }, text: /Không có phiếu bán nào trong khoảng ngày/ },
  { route: 'local-sync', Page: LocalSyncPage, path: '/local-reconcile', body: { ok: true, data: { last: null, history: [] } }, text: /Chưa có lần đối soát nào/ },
]

describe.each(EMPTY)('ma trận trạng thái · $route', (s) => {
  it('empty: khuôn rỗng → câu trống, không lỗi', async () => {
    const { wpRestUrl } = await import('@/api/wpRest')
    server.use(http.get(wpRestUrl(s.path), () => HttpResponse.json(s.body as Record<string, unknown>)))
    mount({ route: s.route, Page: s.Page })
    expect(await screen.findByText(s.text)).toBeInTheDocument()
    expect(screen.queryAllByRole('alert')).toHaveLength(0)
  })
})
