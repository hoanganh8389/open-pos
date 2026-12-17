// [2026-12-11 Võ Hoàng] Ô "Hình thức TT" bắt buộc chọn: hoá đơn mới trống, không mặc định Tiền mặt; F7/F8/F9 là chọn thẳng theo thứ tự ô (đóng góp)
import { render, screen } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { describe, expect, it, vi } from 'vitest'
import { activeTab, addProduct, initialCart, newTab, resetTab, setPayMethod, type CartProduct } from '@/features/cart/cartLogic'
import { chosenPayOption, isPayKey, payKeyOf, payModeOf, payOptionForKey, salePayMethods } from './payMethod'
import { SaleToolbar, type PayOption } from './parts/SaleToolbar'

vi.mock('./legacy/LegacyProductSearch', () => ({ LegacyProductSearch: () => null }))

const NOW = Date.UTC(2026, 11, 11, 2, 0, 0)
const kun: CartProduct = { id: '9', sku: '160219001', name: 'Kun', unitName: 'Hộp', price: 12963, taxRate: 8, units: [{ unit: 'Hộp', ratio: 1, price: 12963, isDefault: true }] }
const OPTIONS: PayOption[] = [
  { value: 'TM', label: 'Tiền mặt', kind: 'cash', off: false },
  { value: 'CK', label: 'Chuyển khoản', kind: 'transfer', off: false },
  { value: '__split', label: 'Đa hình thức', kind: 'split', off: false },
]

describe('hình thức thanh toán theo hoá đơn', () => {
  it('hoá đơn mới, tab mới, đơn kế tiếp (sau khi chốt) đều trống', () => {
    let s = initialCart(NOW)
    expect(activeTab(s).payMethod).toBeUndefined()
    s = setPayMethod(addProduct(s, kun, NOW), activeTab(s).id, 'TM', NOW)
    expect(activeTab(s).payMethod).toBe('TM')
    const doneId = activeTab(s).id
    expect(activeTab(resetTab(s, doneId, NOW)).payMethod).toBeUndefined()
    expect(activeTab(newTab(s, NOW)).payMethod).toBeUndefined()
    expect(activeTab(setPayMethod(s, doneId, undefined, NOW)).payMethod).toBeUndefined()
  })
  it('không tự về Tiền mặt: chưa chọn / hình thức lạ / hình thức bị khoá → chưa chọn', () => {
    expect(chosenPayOption(OPTIONS, undefined)).toBeUndefined()
    expect(chosenPayOption(OPTIONS, 'XX')).toBeUndefined()
    expect(chosenPayOption([OPTIONS[0]!, { ...OPTIONS[1]!, off: true }], 'CK')).toBeUndefined()
    expect(chosenPayOption(OPTIONS, 'CK')?.label).toBe('Chuyển khoản')
  })
  it('trái → phải theo ô: F7 Tiền mặt, F8 Chuyển khoản / QR, F9 Đa hình thức; bị khoá thì không có', () => {
    expect(payOptionForKey(OPTIONS, 'F7')?.value).toBe('TM')
    expect(payOptionForKey(OPTIONS, 'F8')?.value).toBe('CK')
    expect(payOptionForKey(OPTIONS, 'F9')?.value).toBe('__split')
    expect(payOptionForKey([{ ...OPTIONS[1]!, off: true }], 'F8')).toBeUndefined()
    expect(OPTIONS.map((o) => payKeyOf(OPTIONS, o))).toEqual(['F7', 'F8', 'F9'])
    expect(['F2', 'F4', 'F5', 'F6', 'F7', 'F8', 'F9', 'F10'].filter(isPayKey)).toEqual(['F7', 'F8', 'F9'])
    expect([payModeOf('cash'), payModeOf('qr'), payModeOf('transfer'), payModeOf('split')]).toEqual(['cash', 'qr', 'qr', 'split'])
  })
  it('ô kiểu TGS (mọi hình thức + Đa hình thức): F8 là dòng QR đầu tiên, F9 đúng dòng Đa hình thức (không phải thẻ / voucher)', () => {
    const tgs: PayOption[] = [
      { value: 'cash', label: 'Tiền mặt', kind: 'cash', off: false },
      { value: 'qr', label: 'QR VTB CT', kind: 'qr', off: false },
      { value: 'card', label: 'Quẹt thẻ VietinBank', kind: 'card', off: false },
      { value: 'transfer', label: 'Chuyển khoản', kind: 'transfer', off: false },
      { value: 'voucher', label: 'Voucher', kind: 'voucher', off: false },
      { value: '__split', label: 'Đa hình thức', kind: 'split', off: false },
    ]
    expect(tgs.map((o) => payKeyOf(tgs, o))).toEqual(['F7', 'F8', undefined, undefined, undefined, 'F9'])
    // Dòng QR bị khoá → F8 lấy dòng kế tiếp cùng luồng mã QR (Chuyển khoản).
    const qrOff = tgs.map((o) => (o.kind === 'qr' ? { ...o, off: true } : o))
    expect(payOptionForKey(qrOff, 'F8')?.value).toBe('transfer')
  })
})

describe('ô Hình thức TT', () => {
  const props = {
    boot: undefined, bootError: false, locked: false, searchRef: null, onSelectProduct: () => {}, onProductNotFound: () => {}, now: new Date(NOW),
    payOptions: OPTIONS, onPayMethodChange: () => {}, qrOff: null, saleSource: undefined, onSaleSourceChange: () => {},
  }
  it('mặc định "Chọn hình thức", không viền đỏ', () => {
    render(<MemoryRouter><SaleToolbar {...props} payMethod="" /></MemoryRouter>)
    const select = screen.getByLabelText('Hình thức TT') as HTMLSelectElement
    expect(select.value).toBe('')
    expect(select.selectedOptions[0]!.textContent).toBe('Chọn hình thức')
    expect(select.className).not.toContain('is-pay-missing')
    expect(screen.queryByRole('alert')).toBeNull()
    expect([...select.options].map((o) => o.textContent)).toEqual(['Chọn hình thức', 'Tiền mặt (F7)', 'Chuyển khoản (F8)', 'Đa hình thức (F9)'])
  })
  it('bấm Thanh toán khi chưa chọn → viền đỏ + dòng nhắc', () => {
    render(<MemoryRouter><SaleToolbar {...props} payMethod="" payMissing={1} /></MemoryRouter>)
    const select = screen.getByLabelText('Hình thức TT')
    expect(select.className).toContain('is-pay-missing')
    expect(select.getAttribute('aria-invalid')).toBe('true')
    expect(screen.getByRole('alert').textContent).toBe('Chọn hình thức thanh toán')
  })
})

// [2026-12-17 Võ Hoàng] Màn bán chỉ giữ một dòng mở mã QR (đóng góp)
describe('salePayMethods — Chuyển khoản và Quét mã QR', () => {
  const m = (code: string, kind: string) => ({ code, kind })
  it('có QR thì ẩn Chuyển khoản, giữ các dòng khác đúng thứ tự', () => {
    expect(salePayMethods([m('TM', 'cash'), m('CK', 'transfer'), m('QR', 'qr'), m('POS', 'card')]).map((x) => x.code)).toEqual(['TM', 'QR', 'POS'])
  })
  it('không có QR thì giữ Chuyển khoản', () => {
    expect(salePayMethods([m('TM', 'cash'), m('CK', 'transfer')]).map((x) => x.code)).toEqual(['TM', 'CK'])
  })
})
