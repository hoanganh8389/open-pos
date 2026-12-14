import { fireEvent, render, screen } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { describe, expect, it, vi } from 'vitest'
import type { PromoOutcome } from '@tgs/pos-core'
import type { InvoiceTab } from '@/features/cart/cartLogic'
import type { PromoTableRow } from './promoTable'
import type { TabPromotionState } from './usePromotions'

// [2026-12-14 Võ Hoàng] chốt 09/12 đợt 2 mục 10 (TGS + Ớt Chuông, lấy từ edc4681b): hộp Khuyến mãi mặc định ẩn chương trình không áp.
vi.mock('@/features/cart/store', () => ({ useCart: (pick: (s: { setPromotions: () => void }) => unknown) => pick({ setPromotions: vi.fn() }) }))

const base = { toggleKey: '', programKey: '', programName: '', sku: '', unitName: 'Hộp', giftQty: 1, stock: 5, listPrice: 0, promoPrice: null, selectedQty: 1, selected: true, outOfStock: false, lockReason: '' }
let rows: PromoTableRow[] = []
vi.mock('./usePromoTableRows', () => ({ usePromoTableRows: () => rows }))

const { PromotionDialog } = await import('./PromotionDialog')

const gift: PromoTableRow = { ...base, rowKey: 'g', toggleKey: 'CT-QUA', programKey: 'CT-QUA', programName: 'CT-QUA', kind: 'gift', sku: 'QUA01', name: 'Bình nước', note: '' }
const skip: PromoTableRow = { ...base, rowKey: 'skip:CT-TONG', toggleKey: 'CT-TONG', programKey: 'CT-TONG', programName: 'CT-TONG', kind: 'skipped', name: 'CT-TONG', note: 'tổng đơn chưa đủ 1.000.000', giftQty: null, selectedQty: 0, selected: false, lockReason: 'Không áp: tổng đơn chưa đủ' }
const tab = { id: 't1', no: 1, note: '', lines: [] } as unknown as InvoiceTab

function setup(r: PromoTableRow[]) {
  rows = r
  const outcome: PromoOutcome = { available: [], rows: [], selected: {}, applied: [], couponErrors: {}, lineDiscounts: {}, linePromotions: {}, discountTotal: 0, gifts: [] }
  render(
    <QueryClientProvider client={new QueryClient()}>
      <PromotionDialog open onOpenChange={() => {}} tab={tab} promos={{ outcome, loading: false } as unknown as TabPromotionState} products={[]} onProceed={() => {}} />
    </QueryClientProvider>,
  )
}

describe('Hộp Khuyến mãi: ẩn chương trình không áp', () => {
  it('mặc định chỉ hiện chương trình áp được; bấm "Xem 1 chương trình không áp" mới hiện, bấm lại thì ẩn', () => {
    setup([gift, skip])
    expect(screen.getByText('Bình nước')).toBeInTheDocument()
    expect(screen.queryByText('tổng đơn chưa đủ 1.000.000')).not.toBeInTheDocument()
    fireEvent.click(screen.getByRole('button', { name: 'Xem 1 chương trình không áp' }))
    expect(screen.getByText('tổng đơn chưa đủ 1.000.000')).toBeInTheDocument()
    fireEvent.click(screen.getByRole('button', { name: 'Ẩn 1 chương trình không áp' }))
    expect(screen.queryByText('tổng đơn chưa đủ 1.000.000')).not.toBeInTheDocument()
  })

  it('chỉ có chương trình không áp: báo "Không có lựa chọn khuyến mãi", không hiện dòng không áp', () => {
    setup([skip])
    expect(screen.getByText('Không có lựa chọn khuyến mãi cần xác nhận.')).toBeInTheDocument()
    expect(screen.queryByText('tổng đơn chưa đủ 1.000.000')).not.toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Xem 1 chương trình không áp' })).toBeInTheDocument()
  })
})
