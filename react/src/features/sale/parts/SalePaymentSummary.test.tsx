// [2026-11-30 09:55 AM Võ Hoàng] NGHIEM-THU — NT-BH-072: khung thanh toán máy bán không còn nút "Ghi (thu sau)" — POS không bán nợ, thu đủ tiền (đóng góp)
import { fireEvent, render, screen } from '@testing-library/react'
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

// [2026-12-14 Võ Hoàng] NT-BH-111 trên main: công tắc BH17 shipCollect tắt (TGS) → không có ô Tiền ship, khung thanh toán như cũ (đóng góp)
describe('NT-BH-111 — ô Tiền ship theo công tắc', () => {
  it('công tắc tắt (không truyền ship / null): không có ô Tiền ship', () => {
    render(<SalePaymentSummary {...props({ ship: null })} />)
    expect(screen.queryByTestId('ship-collect')).toBeNull()
    expect(screen.queryByLabelText('Tiền ship')).toBeNull()
  })

  it('công tắc bật: gõ "30.000" → khách trả 30000; chọn Shop trả ship thì ô số bị khoá', () => {
    const onChange = vi.fn()
    const { rerender } = render(<SalePaymentSummary {...props({ ship: { payer: 'customer', amount: 0, disabled: false, onChange } })} />)
    fireEvent.change(screen.getByLabelText('Tiền ship'), { target: { value: '30.000' } })
    expect(onChange).toHaveBeenCalledWith({ payer: 'customer', amount: 30000 })
    rerender(<SalePaymentSummary {...props({ ship: { payer: 'shop', amount: 0, disabled: false, onChange } })} />)
    expect(screen.getByLabelText('Tiền ship')).toBeDisabled()
  })
})

// [2026-12-14 Võ Hoàng] NT-BH-118 trên main: công tắc BH17 invoiceHold tắt (TGS) → không có nút "Hoá đơn" nháp (đóng góp)
describe('NT-BH-118 — nút Hoá đơn (nháp) theo công tắc', () => {
  it('công tắc tắt: không có nút', () => {
    render(<SalePaymentSummary {...props({ invoiceDraft: null })} />)
    expect(screen.queryByTestId('invoice-draft-btn')).toBeNull()
  })

  it('công tắc bật: có nút; đã có nháp thì ghi "Hoá đơn ✓"', () => {
    render(<SalePaymentSummary {...props({ invoiceDraft: { value: { taxCode: '0101234567' }, customer: undefined, onChange: vi.fn() } })} />)
    expect(screen.getByTestId('invoice-draft-btn')).toHaveTextContent('Hoá đơn ✓')
  })
})
