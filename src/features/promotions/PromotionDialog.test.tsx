import { fireEvent, render, screen } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { describe, expect, it, vi } from 'vitest'
import type { PromoOutcome, SelectionRow } from '@tgs/pos-core'
import type { InvoiceTab } from '@/features/cart/cartLogic'
import type { TabPromotionState } from './usePromotions'

const setPromotions = vi.fn()
vi.mock('@/features/cart/store', () => ({
  useCart: (pick: (s: { setPromotions: typeof setPromotions }) => unknown) => pick({ setPromotions }),
}))

const { PromotionDialog } = await import('./PromotionDialog')

function row(p: Partial<SelectionRow> & Pick<SelectionRow, 'rowKey' | 'promoId' | 'rowType' | 'sku'>): SelectionRow {
  return {
    promoOrder: 0, promoType: 'buy_x_get_y', promoCode: '', promoName: `CT ${p.promoId}`, allowStack: false, giftScope: 'line', scopeSkus: [],
    stockQty: 10, displayStock: 10, groupId: 'g0', groupIndex: 0, optionIndex: null, giftPoolMode: '', giftPoolKey: '', giftPoolMax: 0, giftEntitlement: 0,
    productId: 0, productName: `Hàng ${p.sku}`, unitName: 'Hộp', unitRatio: 1, giftQty: 1, listPrice: 0, promoPrice: '', buySku: '', buyQtyRequired: 0,
    lowestGiftAllocations: [], ...p,
  }
}

const rows = [
  row({ rowKey: 'd1', promoId: 1, rowType: 'discount', promoType: 'percent_discount', sku: 'SUA330', productName: 'Sữa bột', listPrice: 100_000, promoPrice: 70_000 }),
  row({ rowKey: 'a', promoId: 1, rowType: 'gift', sku: 'QUA-A', productName: 'Bình nước', groupId: 'g1', optionIndex: 0 }),
  row({ rowKey: 'b', promoId: 1, rowType: 'gift', sku: 'QUA-B', productName: 'Balo', groupId: 'g1', optionIndex: 1 }),
]
const tab = { id: 't1', no: 1, note: '', lines: [{ lineId: 'l1', product: { sku: 'SUA330', name: 'Sữa bột' }, unit: 'Hộp', ratio: 1, unitPrice: 100_000, qty: 1 }] } as unknown as InvoiceTab

function setup(selected: Record<string, true>) {
  const outcome: PromoOutcome = { available: [], rows, selected, applied: [], couponErrors: {}, lineDiscounts: {}, linePromotions: {}, discountTotal: 0, gifts: [] }
  const promos = { outcome, loading: false } as unknown as TabPromotionState
  const onProceed = vi.fn()
  setPromotions.mockClear()
  render(
    <QueryClientProvider client={new QueryClient()}>
      <PromotionDialog open onOpenChange={() => {}} tab={tab} promos={promos} products={[]} onProceed={onProceed} />
    </QueryClientProvider>,
  )
  return { onProceed }
}

describe('PromotionDialog', () => {
  it('chưa chọn quà của nhóm "chọn 1 trong": báo chưa hoàn tất, chặn thanh toán (nút và Enter)', () => {
    const { onProceed } = setup({ d1: true })
    expect(screen.getByText('mục chưa hoàn tất')).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Tiến hành thanh toán' })).toBeDisabled()
    fireEvent.keyDown(screen.getByLabelText('Lọc khuyến mãi'), { key: 'Enter' })
    expect(onProceed).not.toHaveBeenCalled()
  })

  it('bấm cả dòng để tick quà → lưu lựa chọn, dải báo "Đã áp"', () => {
    setup({ d1: true })
    fireEvent.click(screen.getByText('Balo'))
    expect(setPromotions).toHaveBeenCalledWith('t1', expect.objectContaining({ selected: { d1: true, b: true } }))
    expect(screen.getByRole('status')).toHaveTextContent('Đã áp khuyến mãi')
  })

  it('đủ quà: Enter = tiến hành thanh toán; ô lọc theo tên', () => {
    vi.useFakeTimers({ now: Date.now() })
    const { onProceed } = setup({ d1: true, a: true })
    const filter = screen.getByLabelText('Lọc khuyến mãi')
    fireEvent.change(filter, { target: { value: 'balo' } })
    expect(screen.queryByText('Bình nước')).not.toBeInTheDocument()
    expect(screen.getByText('Balo')).toBeInTheDocument()
    vi.setSystemTime(Date.now() + 1000)
    fireEvent.keyDown(filter, { key: 'Enter' })
    expect(onProceed).toHaveBeenCalledTimes(1)
    vi.useRealTimers()
  })
})
