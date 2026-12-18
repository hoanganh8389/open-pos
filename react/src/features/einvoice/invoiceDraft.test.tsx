// [2026-12-11 Võ Hoàng] NGHIEM-THU — NT-BH-118: công tắc kế toán phát hành hoá đơn — máy bán không có màn / nút gửi thuế, thu ngân
// ghi thông tin hoá đơn nháp (không bắt buộc), gửi kèm đơn. Công tắc tắt: như cũ. (đóng góp)
import { act, fireEvent, render, screen } from '@testing-library/react'
import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { activeTab, addProduct, initialCart, setCustomer, setInvoiceDraft, type CartProduct } from '@/features/cart/cartLogic'
import { buildDraft } from '@/features/checkout/checkout'
import { type HeaderMenuItem, type PosHeaderData } from '@/infrastructure/posHeader'
import { withoutTaxMenu } from '@/features/sale/header/headerData'
import { PageTabContext, SALES_TAB, pageTabs } from '@/features/sale/legacy/pageTabs'
import { AppNav } from '@/app/shell/AppNav'
import { InvoiceDraftDialog } from './InvoiceDraftDialog'
import { INVOICE_DRAFT_HINT, invoiceDraftValues } from './invoiceDraft'
import TaxStatusRoute from './TaxStatusRoute'

const features = { invoiceHold: true }
vi.mock('@/application/useBootstrap', () => ({ useFeatures: () => features }))
vi.mock('./TaxStatusPage', () => ({ default: () => <p>Màn kiểm tra gửi thuế</p> }))

afterEach(() => {
  features.invoiceHold = true
  act(() => pageTabs.reset())
})

const NOW = Date.UTC(2026, 11, 11, 2, 0, 0)
const biomil: CartProduct = { id: '237', sku: '100021001', name: 'Biomil Plus 1 400g', unitName: 'Lon', price: 325000, taxRate: 8, units: [{ unit: 'Lon', ratio: 1, price: 325000, isDefault: true }] }
const ctx = { shiftId: 'ca-1', reservedCode: '26001BT10000', promotionsVersion: 'v1', minTotal: 1000, businessDate: '2026-12-11' }
const pay = { mode: 'cash', cashGiven: 400000 } as const

const item = (key: string, url: string): HeaderMenuItem => ({ key, label: key, url, icon: '', highlight: false, navigate: false, index: 0 })
const header: PosHeaderData = {
  logoUrl: '', storeName: 'Shop', cashierName: 'A', profileUrl: '', logoutUrl: '',
  groups: [
    { key: 'ban', label: 'Bán hàng', icon: '', highlight: false, mega: false, cols: 1, sections: [{ title: '', items: [item('orders', '/pos-orders'), item('viettel_tax', '/pos-viettel-tax')] }] },
    { key: 'thue', label: 'Thuế', icon: '', highlight: false, mega: false, cols: 1, sections: [{ title: '', items: [item('x', 'https://shop/pos-viettel-tax?compact_embed=1')] }] },
  ],
  promoted: [],
}

describe('menu: bỏ "Kiểm tra gửi thuế"', () => {
  it('menu đầu trang WP: bỏ mục viettel_tax / pos-viettel-tax, nhóm rỗng thì ẩn; mục khác giữ', () => {
    const h = withoutTaxMenu(header)
    expect(h.groups.map((g) => g.key)).toEqual(['ban'])
    expect(h.groups[0]!.sections[0]!.items.map((i) => i.key)).toEqual(['orders'])
  })
  it('thanh menu React: bật → không có; tắt → có như cũ', () => {
    const { unmount } = render(<MemoryRouter><AppNav /></MemoryRouter>)
    expect(screen.queryByRole('link', { name: 'Kiểm tra gửi thuế' })).toBeNull()
    expect(screen.getByRole('link', { name: 'Đơn hàng' })).toBeTruthy()
    unmount()
    features.invoiceHold = false
    render(<MemoryRouter><AppNav /></MemoryRouter>)
    expect(screen.getByRole('link', { name: 'Kiểm tra gửi thuế' })).toBeTruthy()
  })
})

describe('màn "Kiểm tra gửi thuế"', () => {
  const at = (path: string) =>
    render(
      <MemoryRouter initialEntries={[path]}>
        <Routes>
          <Route path="/" element={<p>Màn bán</p>} />
          <Route path="/einvoice-status" element={<TaxStatusRoute />} />
        </Routes>
      </MemoryRouter>,
    )
  it('bật: mở thẳng đường → về màn bán', () => {
    at('/einvoice-status')
    expect(screen.getByText('Màn bán')).toBeTruthy()
    expect(screen.queryByText('Màn kiểm tra gửi thuế')).toBeNull()
  })
  it('bật: tab đã lưu từ trước → tự đóng, về tab Bán hàng', () => {
    act(() => void pageTabs.open('Kiểm tra gửi thuế', { route: 'einvoice-status' }))
    const tab = pageTabs.get().tabs.find((t) => t.route === 'einvoice-status')!
    render(<MemoryRouter><PageTabContext.Provider value={tab}><TaxStatusRoute /></PageTabContext.Provider></MemoryRouter>)
    expect(screen.queryByText('Màn kiểm tra gửi thuế')).toBeNull()
    expect(pageTabs.get().tabs.some((t) => t.route === 'einvoice-status')).toBe(false)
    expect(pageTabs.get().active).toBe(SALES_TAB)
  })
  it('tắt (TGS): mở được như cũ', () => {
    features.invoiceHold = false
    at('/einvoice-status')
    expect(screen.getByText('Màn kiểm tra gửi thuế')).toBeTruthy()
  })
})

describe('hoá đơn nháp trên hoá đơn đang bán', () => {
  const base = addProduct(initialCart(NOW), biomil, NOW)
  const id = activeTab(base).id
  it('lưu chỉ ô có chữ; rỗng hết = bỏ', () => {
    const s = setInvoiceDraft(base, id, { taxCode: ' 0101234567 ', address: '  ', companyName: 'Cty A' }, NOW)
    expect(activeTab(s).einvoiceDraft).toEqual({ taxCode: '0101234567', companyName: 'Cty A' })
    expect(activeTab(setInvoiceDraft(s, id, { taxCode: '' }, NOW)).einvoiceDraft).toBeUndefined()
  })
  it('đổi khách → bỏ nháp của khách cũ', () => {
    let s = setCustomer(base, { id: 'k1', name: 'An', phone: '0901' }, NOW)
    s = setInvoiceDraft(s, id, { taxCode: '0101234567' }, NOW)
    expect(activeTab(setCustomer(s, { id: 'k2', name: 'Bình', phone: '0902' }, NOW)).einvoiceDraft).toBeUndefined()
  })
  it('công tắc bật → gửi einvoiceDraft kèm đơn (MST không địa chỉ vẫn gửi); tắt → không gửi', () => {
    const s = setInvoiceDraft(base, id, { taxCode: '0101234567', companyName: 'Cty A' }, NOW)
    expect(buildDraft(activeTab(s), { ...ctx, invoiceHold: true }, pay).einvoiceDraft).toEqual({ taxCode: '0101234567', companyName: 'Cty A' })
    expect('einvoiceDraft' in buildDraft(activeTab(s), ctx, pay)).toBe(false)
    expect('einvoiceDraft' in buildDraft(activeTab(base), { ...ctx, invoiceHold: true }, pay)).toBe(false)
  })
})

describe('hộp Thông tin hoá đơn (nháp)', () => {
  it('có dòng nhắc; MST có mà không địa chỉ vẫn lưu được (không ô nào bắt buộc)', () => {
    const onSave = vi.fn()
    render(<InvoiceDraftDialog draft={undefined} customer={undefined} onSave={onSave} onClose={() => {}} />)
    expect(screen.getByTestId('invoice-draft-hint').textContent).toContain(INVOICE_DRAFT_HINT)
    fireEvent.change(screen.getByLabelText('Mã số thuế'), { target: { value: '0101234567' } })
    fireEvent.click(screen.getByRole('button', { name: 'Lưu nháp' }))
    expect(onSave).toHaveBeenCalledWith({ taxCode: '0101234567' })
    expect(screen.queryByRole('alert')).toBeNull()
  })
  it('chưa có nháp → điền sẵn từ khách đang chọn', () => {
    expect(invoiceDraftValues(undefined, { id: 'k1', name: 'An', phone: '0901', taxCode: '0101234567', address: 'HN' })).toMatchObject({ taxCode: '0101234567', address: 'HN', name: 'An' })
  })
  it('đã có nháp → nút Xoá nháp bỏ nháp', () => {
    const onSave = vi.fn()
    render(<InvoiceDraftDialog draft={{ taxCode: '0101234567' }} customer={undefined} onSave={onSave} onClose={() => {}} />)
    fireEvent.click(screen.getByRole('button', { name: 'Xoá nháp' }))
    expect(onSave).toHaveBeenCalledWith(undefined)
  })
})
