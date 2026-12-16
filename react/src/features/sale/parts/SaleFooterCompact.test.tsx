// [2026-12-11 Võ Hoàng] Ớt Chuông — chân màn bán: Tiền ship chọn 3 kiểu, bỏ dòng tên khách trùng ô khách, chip nợ mở màn Khách hàng (đóng góp)
import { fireEvent, render, screen } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import type { TabShip } from '@/features/cart/cartLogic'
import { SaleFooterCompact } from './SaleFooterCompact'

const features = { customerEdit: false, sellOnCredit: true, invoiceHold: false }
vi.mock('@/api/hooks', () => ({ useFeatures: () => features }))
const debt = { data: { balance: 505000, partnerCode: 'k1', orders: [] } as { balance: number } | undefined }
vi.mock('@/api/hooks/debt', () => ({ useCustomerDebt: () => debt }))
const openPage = vi.fn()
vi.mock('../header/openPage', () => ({ useOpenPage: () => openPage }))
vi.mock('../legacy/LegacyCustomerSearch', () => ({ LegacyCustomerSearch: () => <input aria-label="Ô khách" /> }))

const base = {
  customerRef: null, points: null, note: '', locked: false, onNoteChange: () => {}, onExpandNote: () => {}, grossTotal: 100000, discountTotal: 0,
  customerPays: false, payAmount: 100000, voucherUses: [], exchange: undefined, saleTotal: 100000, untaxedCount: 0, promoCount: 0, hasLines: true,
  canPay: true, payBlocked: '', verifying: false, onOpenPromo: () => {}, onPay: () => {},
}
const customer = { id: 'k1', name: 'Hoàng', phone: '0962247920' }

function renderFooter(extra: Partial<Parameters<typeof SaleFooterCompact>[0]> = {}) {
  return render(
    <QueryClientProvider client={new QueryClient()}>
      <SaleFooterCompact {...base} customer={customer} {...extra} />
    </QueryClientProvider>,
  )
}

beforeEach(() => openPage.mockClear())

describe('Tiền ship (NT-BH-111): mặc định Không ship, bấm để chọn', () => {
  function withShip(value: TabShip | undefined) {
    const onChange = vi.fn()
    const r = renderFooter({ ship: { value, disabled: false, onChange } })
    return { onChange, ...r }
  }
  it('mặc định: chỉ nút "Không ship", không có ô số tiền, không có ô chọn sẵn Khách trả', () => {
    withShip(undefined)
    expect(screen.getByRole('button', { name: /Không ship/ })).toBeTruthy()
    expect(screen.queryByLabelText('Số tiền ship khách trả')).toBeNull()
    expect(screen.queryByRole('combobox', { name: /ship/i })).toBeNull()
  })
  it('bấm → 3 lựa chọn; Khách trả ship → bật (số 0), Shop trả ship → {shop, 0}', () => {
    const { onChange } = withShip(undefined)
    fireEvent.click(screen.getByRole('button', { name: /Không ship/ }))
    expect(screen.getAllByRole('menuitemradio').map((b) => b.textContent)).toEqual(['Không ship', 'Khách trả ship', 'Shop trả ship'])
    fireEvent.click(screen.getByRole('menuitemradio', { name: 'Khách trả ship' }))
    expect(onChange).toHaveBeenLastCalledWith({ payer: 'customer', amount: 0 })
    fireEvent.click(screen.getByRole('button', { name: /Không ship/ }))
    fireEvent.click(screen.getByRole('menuitemradio', { name: 'Shop trả ship' }))
    expect(onChange).toHaveBeenLastCalledWith({ payer: 'shop', amount: 0 })
  })
  it('Khách trả ship: hiện ô số tiền; gõ số → giữ Khách trả; đổi về Không ship → bỏ hẳn', () => {
    const { onChange } = withShip({ payer: 'customer', amount: 30000 })
    const input = screen.getByLabelText('Số tiền ship khách trả') as HTMLInputElement
    expect(input.value).toMatch(/30/)
    fireEvent.change(input, { target: { value: '' } })
    expect(onChange).toHaveBeenLastCalledWith({ payer: 'customer', amount: 0 })
    fireEvent.click(screen.getByRole('button', { name: /Khách trả ship/ }))
    fireEvent.click(screen.getByRole('menuitemradio', { name: 'Không ship' }))
    expect(onChange).toHaveBeenLastCalledWith(undefined)
  })
  it('Shop trả ship: không có ô số tiền', () => {
    withShip({ payer: 'shop', amount: 0 })
    expect(screen.getByRole('button', { name: /Shop trả ship/ })).toBeTruthy()
    expect(screen.queryByLabelText('Số tiền ship khách trả')).toBeNull()
  })
})

describe('ô khách', () => {
  it('không còn dòng "tên · SĐT" trùng ô khách; vẫn có Lịch sử và chip nợ', () => {
    renderFooter()
    expect(screen.queryByText('Hoàng')).toBeNull()
    expect(screen.queryByText(/0962247920/)).toBeNull()
    expect(screen.getByRole('button', { name: 'Lịch sử' })).toBeTruthy()
  })
  it('chip "Đang nợ" mở màn Khách hàng như nút Lịch sử, không mở hộp Thu nợ', () => {
    renderFooter()
    fireEvent.click(screen.getByRole('button', { name: /Đang nợ/ }))
    expect(openPage).toHaveBeenCalledWith('Lịch sử · Hoàng', 'customers', '/customers?q=0962247920', '0962247920')
    expect(screen.queryByText('Thu nợ khách')).toBeNull()
  })
})

// [2026-12-16 07:00 PM Võ Hoàng] NGHIEM-THU — NT-BH-129 (Ớt Chuông): không còn nút Hoá đơn (nháp); Tiền ship giữ (đóng góp)
describe('NT-BH-129 — chân màn Ớt Chuông', () => {
  it('không có nút Hoá đơn, vẫn có Tiền ship và Thanh toán', () => {
    renderFooter({ ship: { value: undefined, disabled: false, onChange: vi.fn() } })
    expect(screen.queryByTestId('invoice-draft-btn')).toBeNull()
    expect(screen.queryByRole('button', { name: /^Hoá đơn/ })).toBeNull()
    expect(screen.getByRole('button', { name: /Không ship/ })).toBeTruthy()
    expect(screen.getByRole('button', { name: /Thanh toán/ })).toBeTruthy()
  })
})
