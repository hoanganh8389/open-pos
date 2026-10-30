import { describe, expect, it } from 'vitest'
import type { OrderDraft } from '@/api/types'
import {
  activeTab,
  addProduct,
  closeTab,
  endCheckoutAttempt,
  dropExpired,
  heldQtyBySku,
  initialCart,
  MAX_TABS,
  newTab,
  removeLine,
  resetTab,
  setDiscount,
  setCustomer,
  setQty,
  startCheckout,
  switchTab,
  syncCatalog,
  TAB_TTL_MS,
  tabTotals,
  type CartProduct,
} from './cartLogic'

const NOW = Date.UTC(2026, 9, 30, 2, 0, 0)
const biomil: CartProduct = { id: '237', sku: '100021001', name: 'Biomil Plus 1 400g', unitName: 'Lon', price: 325000, taxRate: 8 }
const kun: CartProduct = { id: '9', sku: '160219001', name: 'Kun XX Mì Phô mai', unitName: 'Hộp', price: 12963, taxRate: 8 }

describe('dòng hàng', () => {
  it('thêm cùng mã thì cộng dồn số lượng', () => {
    let s = addProduct(initialCart(NOW), biomil, NOW)
    s = addProduct(s, biomil, NOW)
    s = addProduct(s, kun, NOW)
    expect(activeTab(s).lines.map((l) => [l.product.sku, l.qty])).toEqual([['100021001', 2], ['160219001', 1]])
  })

  it('dòng đã giảm giá tay thì thêm mới thành dòng riêng', () => {
    let s = addProduct(initialCart(NOW), biomil, NOW)
    s = setDiscount(s, activeTab(s).lines[0]!.lineId, { kind: 'percent', value: 10 }, NOW)
    s = addProduct(s, biomil, NOW)
    expect(activeTab(s).lines).toHaveLength(2)
  })

  it('sửa số lượng: chỉ nhận số > 0', () => {
    let s = addProduct(initialCart(NOW), biomil, NOW)
    const id = activeTab(s).lines[0]!.lineId
    s = setQty(s, id, 5, NOW)
    expect(setQty(s, id, 0, NOW)).toBe(s)
    expect(setQty(s, id, Number.NaN, NOW)).toBe(s)
    expect(activeTab(s).lines[0]!.qty).toBe(5)
  })

  it('giảm giá: % không quá 100, giá trị phải dương; bỏ giảm bằng undefined', () => {
    let s = addProduct(initialCart(NOW), biomil, NOW)
    const id = activeTab(s).lines[0]!.lineId
    expect(setDiscount(s, id, { kind: 'percent', value: 120 }, NOW)).toBe(s)
    expect(setDiscount(s, id, { kind: 'amount', value: 0 }, NOW)).toBe(s)
    s = setDiscount(s, id, { kind: 'amount', value: 5000 }, NOW)
    expect(activeTab(s).lines[0]!.manualDiscount).toEqual({ kind: 'amount', value: 5000 })
    s = setDiscount(s, id, undefined, NOW)
    expect(activeTab(s).lines[0]!.manualDiscount).toBeUndefined()
  })

  it('xoá dòng', () => {
    let s = addProduct(addProduct(initialCart(NOW), biomil, NOW), kun, NOW)
    s = removeLine(s, activeTab(s).lines[0]!.lineId, NOW)
    expect(activeTab(s).lines.map((l) => l.product.sku)).toEqual(['160219001'])
  })

  it('tổng tab gồm giảm giá và thuế', () => {
    let s = addProduct(initialCart(NOW), biomil, NOW, 2)
    s = setDiscount(s, activeTab(s).lines[0]!.lineId, { kind: 'amount', value: 2000 }, NOW)
    expect(tabTotals(activeTab(s))).toMatchObject({ subtotal: 600000, tax: 48000, total: 648000 })
  })
})

describe('tab hoá đơn', () => {
  it('mở tab mới lấy số nhỏ nhất còn trống và chuyển sang tab đó', () => {
    let s = newTab(newTab(initialCart(NOW), NOW), NOW)
    expect(s.tabs.map((t) => t.no)).toEqual([1, 2, 3])
    s = closeTab(s, s.tabs[1]!.id, NOW)
    s = newTab(s, NOW)
    expect(s.tabs.map((t) => t.no)).toEqual([1, 2, 3])
    expect(activeTab(s).no).toBe(2)
  })

  it('không quá số tab tối đa', () => {
    let s = initialCart(NOW)
    for (let i = 0; i < MAX_TABS + 3; i++) s = newTab(s, NOW)
    expect(s.tabs).toHaveLength(MAX_TABS)
  })

  it('hàng thêm vào đúng tab đang mở', () => {
    let s = newTab(initialCart(NOW), NOW)
    s = addProduct(s, kun, NOW)
    s = switchTab(s, s.tabs[0]!.id)
    s = addProduct(s, biomil, NOW)
    expect(s.tabs.map((t) => t.lines.map((l) => l.product.sku))).toEqual([['100021001'], ['160219001']])
  })

  it('đóng tab đang mở thì chuyển sang tab kế bên; đóng tab cuối cùng thì tạo tab trống', () => {
    let s = newTab(newTab(initialCart(NOW), NOW), NOW)
    s = switchTab(s, s.tabs[1]!.id)
    s = closeTab(s, s.tabs[1]!.id, NOW)
    expect(activeTab(s).no).toBe(3)
    s = closeTab(closeTab(s, s.tabs[0]!.id, NOW), s.tabs[1]!.id, NOW)
    expect(s.tabs).toHaveLength(1)
    expect(activeTab(s).lines).toEqual([])
  })

  it('làm trống tab (xoá giỏ / thanh toán xong) thì đổi id đơn, giữ số tab', () => {
    let s = addProduct(newTab(initialCart(NOW), NOW), biomil, NOW)
    const before = activeTab(s)
    s = resetTab(s, before.id, NOW + 1)
    expect(activeTab(s).id).not.toBe(before.id)
    expect(activeTab(s).no).toBe(before.no)
    expect(activeTab(s).lines).toEqual([])
  })

  it('đếm số lượng mã đang nằm ở các tab khác', () => {
    let s = addProduct(initialCart(NOW), biomil, NOW, 3)
    s = addProduct(newTab(s, NOW), biomil, NOW, 2)
    expect(heldQtyBySku(s, s.activeId).get('100021001')).toBe(3)
  })
})

describe('khoá tab đang dở thanh toán', () => {
  it('không sửa được hàng, không đóng được; thanh toán xong (reset) thì mở khoá', () => {
    let s = addProduct(initialCart(NOW), biomil, NOW)
    const tabId = s.activeId
    const lineId = activeTab(s).lines[0]!.lineId
    s = startCheckout(s, tabId, 'key-1', {} as OrderDraft, NOW)
    expect(addProduct(s, kun, NOW)).toBe(s)
    expect(setQty(s, lineId, 9, NOW)).toBe(s)
    expect(removeLine(s, lineId, NOW)).toBe(s)
    expect(closeTab(newTab(s, NOW), tabId, NOW).tabs.some((t) => t.id === tabId)).toBe(true)
    s = resetTab(s, tabId, NOW)
    expect(activeTab(s).checkoutAttempt).toBeUndefined()
    expect(addProduct(s, kun, NOW)).not.toBe(s)
  })

  it('lỗi nghiệp vụ (bỏ lần thanh toán) thì sửa giỏ được lại', () => {
    let s = addProduct(initialCart(NOW), biomil, NOW)
    s = startCheckout(s, s.activeId, 'key-1', {} as OrderDraft, NOW)
    s = endCheckoutAttempt(s, s.activeId, NOW)
    expect(activeTab(s).checkoutAttempt).toBeUndefined()
    expect(addProduct(s, kun, NOW)).not.toBe(s)
  })
})

describe('cập nhật giỏ theo danh mục mới', () => {
  it('đổi giá / thuế các dòng ở tab thường, bỏ qua tab đang dở thanh toán', () => {
    let s = addProduct(initialCart(NOW), biomil, NOW)
    s = addProduct(newTab(s, NOW), biomil, NOW)
    s = startCheckout(s, s.activeId, 'k', {} as OrderDraft, NOW)
    const fresh = new Map([[biomil.sku, { ...biomil, price: 330000, groupCode: '', barcode: '', isGift: false }]])
    const { state, repriced } = syncCatalog(s, fresh, NOW + 1)
    expect(repriced).toEqual(['100021001'])
    expect(state.tabs[0]!.lines[0]!.product.price).toBe(330000)
    expect(state.tabs[1]!.lines[0]!.product.price).toBe(325000)
  })

  it('không có gì đổi thì giữ nguyên state (không ghi IndexedDB thừa)', () => {
    const s = addProduct(initialCart(NOW), biomil, NOW)
    const same = new Map([[biomil.sku, { ...biomil, groupCode: '', barcode: '', isGift: false }]])
    expect(syncCatalog(s, same, NOW + 1).state).toBe(s)
  })
})

describe('khách của hoá đơn', () => {
  it('mỗi tab một khách; bỏ chọn = khách lẻ; tab đang dở thanh toán thì không đổi được', () => {
    let s = setCustomer(initialCart(NOW), { id: 'kh-0001', name: 'Nguyễn Văn A', phone: '0909000001' }, NOW)
    s = newTab(s, NOW)
    expect(activeTab(s).customer).toBeUndefined()
    s = switchTab(s, s.tabs[0]!.id)
    expect(activeTab(s).customer?.id).toBe('kh-0001')
    s = setCustomer(s, undefined, NOW)
    expect('customer' in activeTab(s)).toBe(false)
    s = startCheckout(setCustomer(s, { name: 'B', phone: '0909000002' }, NOW), s.activeId, 'k', {} as OrderDraft, NOW)
    expect(setCustomer(s, undefined, NOW)).toBe(s)
    expect(activeTab(resetTab(s, s.activeId, NOW)).customer).toBeUndefined()
  })
})

describe('hết hạn', () => {
  it('bỏ tab quá 8 giờ, giữ tab đang dở thanh toán', () => {
    let s = addProduct(initialCart(NOW), biomil, NOW)
    s = newTab(s, NOW)
    s = startCheckout(s, s.tabs[1]!.id, 'key-1', {} as OrderDraft, NOW)
    const later = dropExpired(s, NOW + TAB_TTL_MS + 1)
    expect(later.tabs.map((t) => t.no)).toEqual([2])
    expect(later.activeId).toBe(later.tabs[0]!.id)
  })

  it('mọi tab đều quá hạn thì bắt đầu lại một tab trống', () => {
    const s = dropExpired(addProduct(initialCart(NOW), biomil, NOW), NOW + TAB_TTL_MS + 1)
    expect(s.tabs).toHaveLength(1)
    expect(activeTab(s).lines).toEqual([])
  })
})
