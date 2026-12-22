// [2026-11-30 09:55 AM Võ Hoàng] NGHIEM-THU — NT-BH-072: khung thanh toán máy bán không còn nút "Ghi (thu sau)" — POS không bán nợ, thu đủ tiền (đóng góp)
import { render, screen } from '@testing-library/react'
import { describe, expect, it, vi } from 'vitest'
import { SalePaymentSummary } from './SalePaymentSummary'

const props = (over: Partial<Parameters<typeof SalePaymentSummary>[0]> = {}): Parameters<typeof SalePaymentSummary>[0] => ({
  note: '',
  locked: false,
  onNoteChange: vi.fn(),
  onExpandNote: vi.fn(),
  grossTotal: 250000,
  discountTotal: 0,
  customerPays: false,
  payAmount: 250000,
  voucherUses: [],
  exchange: undefined,
  saleTotal: 250000,
  untaxedCount: 0,
  promoCount: 0,
  hasLines: true,
  canPay: true,
  payBlocked: '',
  verifying: false,
  onOpenPromo: vi.fn(),
  onPay: vi.fn(),
  ...over,
})

describe('NT-BH-072 — máy bán không bán ghi nợ', () => {
  it('khung thanh toán chỉ còn Khuyến mãi và Thanh toán, không có "Ghi (thu sau)"', () => {
    render(<SalePaymentSummary {...props()} />)
    expect(screen.getByRole('button', { name: 'Thanh toán' })).toBeEnabled()
    expect(screen.getByRole('button', { name: /Khuyến mãi/ })).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: /thu sau/i })).toBeNull()
    expect(screen.queryByText(/Ghi \(thu sau\)/)).toBeNull()
  })

  it('đang đổi hàng cũng không có nút ghi nợ', () => {
    render(<SalePaymentSummary {...props({ exchange: { orderCode: 'HD2611000001', credit: 100000 }, customerPays: true, payAmount: 150000 })} />)
    expect(screen.getByText('HD2611000001')).toBeInTheDocument()
    expect(screen.queryByText(/thu sau/i)).toBeNull()
  })
})

// [2026-12-16 02:40 PM Võ Hoàng] NGHIEM-THU — NT-BH-129 (chốt 16/12): nhánh main không còn ô Tiền ship và nút Hoá đơn (nháp) ở khung thanh toán (đóng góp)
describe('NT-BH-129 — khung thanh toán main', () => {
  it('không có ô Tiền ship, không có nút Hoá đơn; vẫn có Khuyến mãi và Thanh toán', () => {
    render(<SalePaymentSummary {...props({})} />)
    expect(screen.queryByTestId('ship-collect')).toBeNull()
    expect(screen.queryByLabelText('Tiền ship')).toBeNull()
    expect(screen.queryByTestId('invoice-draft-btn')).toBeNull()
    expect(screen.getByRole('button', { name: /Khuyến mãi/ })).toBeInTheDocument()
    expect(screen.getByRole('button', { name: /Thanh toán/ })).toBeInTheDocument()
  })
})
