import { bootstrapKey } from '@/application/useBootstrap'
// [2026-11-25 Võ Hoàng] Kiểm nút / hộp "Chuyển sang kho quà" trong hộp chọn quà (API giả coreKhoTransfer) (đóng góp)
import { fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { http } from 'msw'
import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import { apiUrl } from '@/api/client'
import { useSession } from '@/api/session'
import type { Product } from '@/api/types'
import type { InvoiceTab } from '@/features/cart/cartLogic'
import { db } from '@/mocks/db'
import { khoTransferCalls, resetKhoTransferMock, setKhoTransferReject } from '@/mocks/handlers/group-b/coreKhoTransfer'
import { server } from '@/mocks/node'
import { ok } from '@/mocks/respond'
import type { CoreEvaluate } from './corePromotions'
import { GIFT_TRANSFER_NOTE, giftTransferBody, giftTransferQtyError } from './giftTransfer'
import { giftShortQty, type PromoTableRow } from './promoTable'
import type { TabPromotionState } from './usePromotions'

const toast = vi.hoisted(() => ({ success: vi.fn(), error: vi.fn(), warning: vi.fn(), info: vi.fn() }))
vi.mock('sonner', () => ({ toast }))
vi.mock('@/features/cart/store', () => ({ useCart: (pick: (s: { setPromotions: () => void }) => unknown) => pick({ setPromotions: () => {} }) }))

const { PromotionDialog } = await import('./PromotionDialog')

// Tồn giả: kho quà theo biến (đổi sau khi chuyển), kho bán 34.
let giftStock: Record<string, number> = {}
const SALE_STOCK = 34

beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
afterAll(() => server.close())
beforeEach(() => {
  resetKhoTransferMock()
  giftStock = { 'QUA-A': 0, 'QUA-B': 5 }
  db.tokens.set('t-kq', { userId: 'u1', expiresAt: Date.now() + 60_000 })
  useSession.setState({ accessToken: 't-kq', branchCode: 'CN02', branches: [{ code: 'CN02', name: 'Shop 2' }], user: { id: 'u1', name: 'Thu ngân A', roles: ['viewer'] } })
  server.use(
    http.get(apiUrl('/pos/stock'), ({ request }) => {
      const q = new URL(request.url).searchParams
      const gift = q.get('scope') === 'gift'
      return ok((q.get('skus') ?? '').split(',').filter(Boolean).map((sku) => ({ sku, available: gift ? (giftStock[sku] ?? 0) : SALE_STOCK, held: 0 })))
    }),
  )
})
afterEach(() => {
  server.resetHandlers()
  vi.clearAllMocks()
  useSession.setState({ accessToken: null, branchCode: null, branches: [], user: null })
})

const ref = (key: string) => ({ key, version: 1, hash: 'h' })
const ev: CoreEvaluate = {
  applied: [{ policyRef: ref('CT-QUA'), explain: 'Mua sữa tặng bình' }, { policyRef: ref('CT-BALO'), explain: 'Mua sữa tặng balo' }],
  skipped: [],
  policyRefs: [],
  gifts: [
    { sku: 'QUA-A', qty: 2, policyRef: { key: 'CT-QUA', version: 1, line: 'gift' } },
    { sku: 'QUA-B', qty: 1, policyRef: { key: 'CT-BALO', version: 1, line: 'gift' } },
  ],
  discounts: [],
}
const promos = { outcome: null, loading: false, core: { full: ev, current: ev, excluded: [] } } as unknown as TabPromotionState
const tab = { id: 't1', no: 1, note: '', lines: [{ lineId: 'l1', product: { sku: 'SUA330', name: 'Sữa bột' }, unit: 'Hộp', ratio: 1, unitPrice: 100_000, qty: 1 }] } as unknown as InvoiceTab
const products = [
  { sku: 'QUA-A', name: 'Bình nước', unitName: 'Cái' },
  { sku: 'QUA-B', name: 'Balo', unitName: 'Cái' },
] as unknown as Product[]

function setup(gift: string | null = 'CN02-KKM') {
  const qc = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  qc.setQueryData(bootstrapKey(), { branch: { code: 'CN02', name: 'Shop 2' }, warehouses: { sale: 'CN02-K1', gift, giftIssue: null } })
  render(
    <QueryClientProvider client={qc}>
      <PromotionDialog open onOpenChange={() => {}} tab={tab} promos={promos} products={products} onProceed={() => {}} />
    </QueryClientProvider>,
  )
}

const rowOf = (name: string) => screen.getByText(name).closest('tr')!

describe('hàm thuần chuyển sang kho quà', () => {
  const r = (p: Partial<PromoTableRow>): PromoTableRow => ({
    rowKey: 'k', toggleKey: 'k', programKey: 'k', programName: 'k', kind: 'gift', sku: 'Q', name: 'Q', note: '', unitName: '', giftQty: 2, stock: 0,
    listPrice: null, promoPrice: null, selectedQty: 2, selected: true, outOfStock: true, lockReason: '', ...p,
  })
  it('số còn thiếu: hết tồn / tồn âm / thiếu một phần; đủ, chưa biết tồn, dòng giảm giá = 0', () => {
    expect(giftShortQty(r({}))).toBe(2)
    expect(giftShortQty(r({ stock: -3 }))).toBe(2)
    expect(giftShortQty(r({ stock: 1, outOfStock: false }))).toBe(1)
    expect(giftShortQty(r({ stock: 5, outOfStock: false }))).toBe(0)
    expect(giftShortQty(r({ stock: null, outOfStock: false }))).toBe(0)
    expect(giftShortQty(r({ kind: 'discount', giftQty: null }))).toBe(0)
  })
  it('số lượng > 0, không quá tồn kho bán; thân đúng khuôn transferInputSchema', () => {
    expect(giftTransferQtyError('0', 10)).toBe('Số lượng phải lớn hơn 0.')
    expect(giftTransferQtyError('', undefined)).toBe('Số lượng phải lớn hơn 0.')
    expect(giftTransferQtyError('11', 10)).toBe('Kho bán chỉ còn 10 — không chuyển quá số tồn.')
    expect(giftTransferQtyError('3', undefined)).toBeNull()
    expect(giftTransferBody({ sku: 'Q', name: 'Quà', unitName: '' }, { branchCode: 'CN02', saleWarehouse: 'CN02-K1', giftWarehouse: 'CN02-KKM' }, 2, '  ', '2026-11-25')).toEqual({
      docDate: '2026-11-25', fromBranchCode: 'CN02', fromWarehouse: 'CN02-K1', toBranchCode: 'CN02', toWarehouse: 'CN02-KKM', note: GIFT_TRANSFER_NOTE, mode: 'ship',
      lines: [{ lineKey: '1', sku: 'Q', name: 'Quà', qty: 2 }],
    })
  })
})

describe('nút "Chuyển sang kho quà" trong hộp chọn quà', () => {
  it('chỉ dòng HẾT TỒN có nút khi shop có kho quà', async () => {
    setup()
    await waitFor(() => expect(within(rowOf('Bình nước')).getByText('HẾT TỒN')).toBeInTheDocument())
    expect(within(rowOf('Bình nước')).getByRole('button', { name: 'Chuyển sang kho quà QUA-A' })).toBeInTheDocument()
    expect(within(rowOf('Balo')).queryByRole('button', { name: /Chuyển sang kho quà/ })).not.toBeInTheDocument()
  })

  it('shop chưa khai kho quà (quà trừ kho bán): không có nút', async () => {
    setup(null)
    await waitFor(() => expect(within(rowOf('Bình nước')).getByText(String(SALE_STOCK))).toBeInTheDocument())
    expect(screen.queryByRole('button', { name: /Chuyển sang kho quà/ })).not.toBeInTheDocument()
  })

  it('lập phiếu: thân gửi kế toán đúng, báo số phiếu, tải lại tồn quà → hết "HẾT TỒN"', async () => {
    setup()
    const btn = await screen.findByRole('button', { name: 'Chuyển sang kho quà QUA-A' })
    fireEvent.click(btn)
    const dlg = await screen.findByRole('dialog', { name: 'Chuyển sang kho quà' })
    expect(within(dlg).getByText('CN02-K1')).toBeInTheDocument()
    expect(within(dlg).getByText('CN02-KKM')).toBeInTheDocument()
    expect(within(dlg).getByLabelText('Số lượng (Cái)')).toHaveValue(2)
    expect(within(dlg).getByLabelText('Ghi chú')).toHaveValue(GIFT_TRANSFER_NOTE)
    await waitFor(() => expect(within(dlg).getByText(/tồn 34/)).toBeInTheDocument())
    // Kế toán nhận phiếu → kho quà có 2.
    giftStock['QUA-A'] = 2
    fireEvent.click(within(dlg).getByRole('button', { name: 'Chuyển sang kho quà' }))
    await waitFor(() => expect(toast.success).toHaveBeenCalledWith(expect.stringMatching(/^Đã chuyển 2 Cái QUA-A sang kho quà — phiếu CK\d{2}00001$/)))
    expect(khoTransferCalls).toHaveLength(1)
    expect(khoTransferCalls[0]!.idempotencyKey).toBeTruthy()
    expect(khoTransferCalls[0]!.body).toMatchObject({
      fromBranchCode: 'CN02', fromWarehouse: 'CN02-K1', toBranchCode: 'CN02', toWarehouse: 'CN02-KKM', note: GIFT_TRANSFER_NOTE, mode: 'ship',
      lines: [{ lineKey: '1', sku: 'QUA-A', name: 'Bình nước', unit: 'Cái', qty: 2 }],
    })
    await waitFor(() => expect(screen.queryByRole('dialog', { name: 'Chuyển sang kho quà' })).not.toBeInTheDocument())
    await waitFor(() => expect(within(rowOf('Bình nước')).queryByText('HẾT TỒN')).not.toBeInTheDocument())
    expect(screen.queryByRole('button', { name: /Chuyển sang kho quà/ })).not.toBeInTheDocument()
  })

  it('kế toán từ chối: hiện nguyên văn câu lỗi, hộp vẫn mở; số quá tồn kho bán thì khoá nút', async () => {
    setup()
    fireEvent.click(await screen.findByRole('button', { name: 'Chuyển sang kho quà QUA-A' }))
    const dlg = await screen.findByRole('dialog', { name: 'Chuyển sang kho quà' })
    const qty = within(dlg).getByLabelText('Số lượng (Cái)')
    await waitFor(() => expect(within(dlg).getByText(/tồn 34/)).toBeInTheDocument())
    fireEvent.change(qty, { target: { value: '35' } })
    expect(within(dlg).getByText('Kho bán chỉ còn 34 — không chuyển quá số tồn.')).toBeInTheDocument()
    expect(within(dlg).getByRole('button', { name: 'Chuyển sang kho quà' })).toBeDisabled()
    fireEvent.change(qty, { target: { value: '1' } })
    setKhoTransferReject('Kho xuất CN02-K1 không đủ tồn mã QUA-A')
    fireEvent.click(within(dlg).getByRole('button', { name: 'Chuyển sang kho quà' }))
    expect(await within(dlg).findByRole('alert')).toHaveTextContent('Kho xuất CN02-K1 không đủ tồn mã QUA-A')
    expect(toast.success).not.toHaveBeenCalled()
    expect(screen.getByRole('dialog', { name: 'Chuyển sang kho quà' })).toBeInTheDocument()
  })
})
