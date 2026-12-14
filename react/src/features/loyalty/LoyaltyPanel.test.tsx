// [2026-12-14 02:15 PM Võ Hoàng] Khung điểm ở hộp Khuyến mãi: điểm dự kiến của đơn hiện cả khi chưa có khách có mã (đóng góp)
import { render, screen } from '@testing-library/react'
import { describe, expect, it } from 'vitest'
import type { EarnResult } from '@tgs/pos-core'
import { activeTab, initialCart, type InvoiceTab } from '@/features/cart/cartLogic'
import { LoyaltyPanel } from './LoyaltyPanel'
import type { TabLoyalty } from './useTabLoyalty'

const tab = (over: Partial<InvoiceTab> = {}): InvoiceTab => ({ ...activeTab(initialCart(0)), ...over })
const earn = (n: number): EarnResult => ({ totalPoints: n, multiplier: 1, details: [] })
const loyalty = (over: Partial<TabLoyalty> = {}): TabLoyalty => ({
  program: { settings: { pointLabel: 'điểm' } } as TabLoyalty['program'], account: undefined, earn: earn(12), rewards: [], selected: [], selectedPoints: 0, remaining: 0, loading: false, ...over,
})

describe('LoyaltyPanel — điểm dự kiến', () => {
  it('khách lẻ → hiện điểm dự kiến + nhắc chọn khách', () => {
    render(<LoyaltyPanel tab={tab()} loyalty={loyalty()} />)
    expect(screen.getByText(/Đơn này dự kiến tích \+12 điểm/)).toBeInTheDocument()
    expect(screen.getByText(/Chưa chọn khách/)).toBeInTheDocument()
  })
  it('khách mới chưa có mã → nhắc Thêm khách', () => {
    render(<LoyaltyPanel tab={tab({ customer: { name: 'Lan', phone: '0912345678' } })} loyalty={loyalty()} />)
    expect(screen.getByText(/Khách chưa có mã/)).toBeInTheDocument()
  })
  it('đơn không tích điểm (0 / tắt tích điểm POS) → không hiện khung', () => {
    const { container } = render(<LoyaltyPanel tab={tab()} loyalty={loyalty({ earn: null })} />)
    expect(container).toBeEmptyDOMElement()
  })
})
