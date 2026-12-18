import { bootstrapKey } from '@/application/useBootstrap'
// [2026-12-04 01:35 PM Võ Hoàng] NGHIEM-THU — NT-BH-087: giao diện quà tay / giảm tay / hạ quà — nút, ô xám theo quyền, hộp lý do bắt buộc (đóng góp)
import type { ReactNode } from 'react'
import { fireEvent, render, screen, within } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import type { Bootstrap, Product } from '@/api/types'
import { activeTab, addManualGift, addProduct, initialCart, toCartProduct, type CartProduct } from '@/features/cart/cartLogic'
import { useCart } from '@/features/cart/store'
import { priceTab, type PricedTab } from '@/features/promotions/pricing'
import { LegacyCartTable } from './LegacyCartTable'
import { LegacyInvoiceTabs } from './LegacyInvoiceTabs'

const binhProduct = { id: '900', sku: 'BINH01', name: 'Bình giữ nhiệt', unitName: 'Cái', price: 120_000, taxRate: 10, sendTax: false } as Product

vi.mock('@/api/hooks', async (importOriginal) => ({
  ...(await importOriginal<typeof import('@/api/hooks')>()),
  useStock: () => ({ data: [] }),
}))
// Ô tìm hàng thật đọc danh mục trên máy (IndexedDB): thay bằng nút chọn sẵn một mặt hàng.
vi.mock('./LegacyProductSearch', () => ({
  LegacyProductSearch: ({ onSelect }: { onSelect: (p: Product) => void }) => (
    <button type="button" onClick={() => onSelect(binhProduct)}>
      Chọn bình
    </button>
  ),
}))

const NOW = Date.UTC(2026, 11, 4, 6, 0, 0)
const sua: CartProduct = { id: '237', sku: 'SUA500', name: 'Hộp sữa 500', unitName: 'Hộp', price: 500_000, taxRate: 8, units: [{ unit: 'Hộp', ratio: 1, price: 500_000, isDefault: true }] }

function wrapper(manualPromo: boolean | undefined) {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  client.setQueryData(bootstrapKey(), { minTotal: 0, ...(manualPromo === undefined ? {} : { manualPromo }) } as Partial<Bootstrap>)
  return ({ children }: { children: ReactNode }) => <QueryClientProvider client={client}>{children}</QueryClientProvider>
}

beforeEach(() => {
  useCart.setState({ ...addProduct(initialCart(NOW), sua, NOW), ready: true })
})
const tab = () => activeTab(useCart.getState())

describe('nút "Thêm quà ngoài CTKM"', () => {
  it('máy chủ cũ (không gửi manualPromo) / người không được chọn: nút xám, có chú thích', () => {
    for (const flag of [undefined, false]) {
      const { unmount } = render(<LegacyInvoiceTabs focus={false} onToggleFocus={() => {}} />, { wrapper: wrapper(flag) })
      const btn = screen.getByRole('button', { name: 'Thêm quà ngoài CTKM' })
      expect(btn).toBeDisabled()
      expect(btn).toHaveAttribute('title', expect.stringMatching(/chưa được kế toán chọn/))
      unmount()
    }
    expect(screen.queryByText('Thêm quà ghi log kế toán')).toBeNull()
  })

  it('người được chọn: mở hộp, chọn hàng, bắt lý do rồi mới thêm dòng quà', () => {
    render(<LegacyInvoiceTabs focus={false} onToggleFocus={() => {}} />, { wrapper: wrapper(true) })
    fireEvent.click(screen.getByRole('button', { name: 'Thêm quà ngoài CTKM' }))
    const dialog = screen.getByRole('dialog')
    const add = within(dialog).getByRole('button', { name: 'Thêm quà' })
    expect(add).toBeDisabled()
    fireEvent.click(within(dialog).getByRole('button', { name: 'Chọn bình' }))
    fireEvent.change(within(dialog).getByLabelText('Số lượng'), { target: { value: '2' } })
    expect(within(dialog).getByRole('button', { name: 'Thêm quà' })).toBeDisabled()
    expect(within(dialog).getByRole('alert')).toHaveTextContent('Phải nhập lý do tặng.')
    fireEvent.change(within(dialog).getByLabelText('Lý do tặng (bắt buộc)'), { target: { value: 'khai trương' } })
    fireEvent.click(within(dialog).getByRole('button', { name: 'Thêm quà' }))
    expect(tab().manualGifts).toEqual([expect.objectContaining({ qty: 2, reason: 'khai trương', listPrice: 120_000, product: expect.objectContaining({ sku: 'BINH01' }) })])
    expect(tab().lines).toHaveLength(1)
  })
})

describe('ô CK(%) / CK(VNĐ)', () => {
  it('không có quyền: ô chỉ đọc kèm chú thích', () => {
    render(<LegacyCartTable priced={priceTab(tab(), null, () => undefined)} />, { wrapper: wrapper(false) })
    expect(screen.queryByRole('textbox', { name: 'Chiết khấu tiền SUA500' })).toBeNull()
    expect(document.querySelector('td[data-cell-key="discount_value"]')).toHaveAttribute('title', expect.stringMatching(/chưa được kế toán chọn giảm tay/))
  })

  it('có quyền: gõ 50.000 → hộp lý do (bỏ trống không lưu) → lưu giảm tay + lý do; Esc thì không đổi', () => {
    const { rerender } = render(<LegacyCartTable priced={priceTab(tab(), null, () => undefined)} />, { wrapper: wrapper(true) })
    const cell = screen.getByRole('textbox', { name: 'Chiết khấu tiền SUA500' })
    fireEvent.change(cell, { target: { value: '50000' } })
    fireEvent.blur(cell)
    let dialog = screen.getByRole('dialog')
    expect(within(dialog).getByRole('button', { name: 'Giảm' })).toBeDisabled()
    fireEvent.keyDown(dialog, { key: 'Escape' })
    expect(tab().lines[0]!.manualDiscount).toBeUndefined()

    fireEvent.change(screen.getByRole('textbox', { name: 'Chiết khấu % SUA500' }), { target: { value: '10' } })
    fireEvent.blur(screen.getByRole('textbox', { name: 'Chiết khấu % SUA500' }))
    dialog = screen.getByRole('dialog')
    fireEvent.change(within(dialog).getByLabelText('Lý do (bắt buộc)'), { target: { value: 'khách VIP' } })
    fireEvent.click(within(dialog).getByRole('button', { name: 'Giảm' }))
    expect(tab().lines[0]).toMatchObject({ manualDiscount: { kind: 'percent', value: 10 }, manualReason: 'khách VIP' })
    rerender(<LegacyCartTable priced={priceTab(tab(), null, () => undefined)} />)
    expect(screen.getByText('GIẢM TAY −50.000')).toHaveAttribute('title', expect.stringMatching(/lý do: khách VIP/))
  })
})

describe('hạ quà chương trình', () => {
  const key = 'core:CT-TANG:BINH01'
  const priced = (qty: number): PricedTab => ({
    ...priceTab(tab(), null, () => undefined),
    lines: [
      ...priceTab(tab(), null, () => undefined).lines,
      { lineId: 'g1', productId: '900', sku: 'BINH01', name: 'Bình giữ nhiệt', unitName: 'Cái', unitRatio: 1, unitPrice: 0, qty, taxRate: 0, sendTax: false, promoDiscount: 0, policyRef: { key: 'CT-TANG', version: 2, line: 'gift' }, gift: { key, promotionId: 0, promoName: 'Tặng bình', entitled: 3 } },
    ],
  })

  it('hạ 3 → 1 hỏi lý do (không cần quyền); nâng lại đủ mức thì bỏ lý do', () => {
    const { rerender } = render(<LegacyCartTable priced={priced(3)} />, { wrapper: wrapper(false) })
    const qty = screen.getByRole('textbox', { name: 'Số lượng quà BINH01' })
    fireEvent.change(qty, { target: { value: '1' } })
    fireEvent.blur(qty)
    const dialog = screen.getByRole('dialog')
    expect(dialog).toHaveTextContent('Tặng 1/3')
    fireEvent.change(within(dialog).getByLabelText('Lý do (bắt buộc)'), { target: { value: 'quầy hết hàng lành' } })
    fireEvent.click(within(dialog).getByRole('button', { name: 'Hạ quà' }))
    expect(tab()).toMatchObject({ giftQty: { [key]: 1 }, giftReason: { [key]: 'quầy hết hàng lành' } })

    rerender(<LegacyCartTable priced={priced(1)} />)
    expect(screen.getByText('Đã hạ 1/3 — quầy hết hàng lành')).toBeInTheDocument()
    const again = screen.getByRole('textbox', { name: 'Số lượng quà BINH01' })
    fireEvent.change(again, { target: { value: '3' } })
    fireEvent.blur(again)
    expect(screen.queryByRole('dialog')).toBeNull()
    expect(tab().giftQty).toEqual({ [key]: 3 })
    expect(tab().giftReason).toBeUndefined()
  })
})

describe('dòng quà ngoài CTKM trong giỏ', () => {
  it('nhãn QUÀ TAY + lý do, giá 0, sửa SL, xoá được', () => {
    useCart.setState(addManualGift(useCart.getState(), tab().id, toCartProduct(binhProduct), undefined, 1, 'khai trương', NOW))
    const { rerender } = render(<LegacyCartTable priced={priceTab(tab(), null, () => undefined)} />, { wrapper: wrapper(true) })
    expect(screen.getByText('QUÀ TAY')).toHaveAttribute('title', expect.stringMatching(/khai trương/))
    expect(screen.getByText('Lý do: khai trương')).toBeInTheDocument()
    const qty = screen.getByRole('textbox', { name: 'Số lượng quà ngoài CTKM BINH01' })
    fireEvent.change(qty, { target: { value: '4' } })
    fireEvent.blur(qty)
    expect(tab().manualGifts![0]!.qty).toBe(4)
    rerender(<LegacyCartTable priced={priceTab(tab(), null, () => undefined)} />)
    fireEvent.click(screen.getByRole('button', { name: 'Xoá quà ngoài CTKM BINH01' }))
    expect(tab().manualGifts).toBeUndefined()
  })
})
