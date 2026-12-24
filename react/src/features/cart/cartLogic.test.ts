import { describe, expect, it } from 'vitest'
import type { OrderDraft } from '@/api/types'
import { verifyLine } from '@tgs/pos-core'
import {
  activeTab,
  addProduct,
  qtyForUnit,
  applyVerify,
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
  setUnit,
  startCheckout,
  switchTab,
  syncCatalog,
  TAB_TTL_MS,
  tabTotals,
  upgradeLine,
  type CartProduct,
} from './cartLogic'

const NOW = Date.UTC(2026, 9, 30, 2, 0, 0)
const biomil: CartProduct = { id: '237', sku: '100021001', name: 'Biomil Plus 1 400g', unitName: 'Lon', price: 325000, taxRate: 8, variant: 'normal', sendTax: true, units: [{ unit: 'Lon', ratio: 1, price: 325000, isDefault: true }] }
const kun: CartProduct = { id: '9', sku: '160219001', name: 'Kun XX Mì Phô mai', unitName: 'Hộp', price: 12963, taxRate: 8, units: [{ unit: 'Hộp', ratio: 1, price: 12963, isDefault: true }] }

describe('dòng hàng', () => {
  it('thêm cùng mã thì cộng dồn số lượng', () => {
    let s = addProduct(initialCart(NOW), biomil, NOW)
    s = addProduct(s, biomil, NOW)
    s = addProduct(s, kun, NOW)
    expect(activeTab(s).lines.map((l) => [l.product.sku, l.qty])).toEqual([['100021001', 2], ['160219001', 1]])
  })

  // NT-BH-022 (17/11/2026): thu ngân không giảm tay — đặt giảm không có tác dụng; thêm lại cùng mã thì cộng vào dòng cũ.
  it('không giảm tay: đặt giảm không đổi giỏ; thêm lại cùng mã cộng vào dòng cũ', () => {
    let s = addProduct(initialCart(NOW), biomil, NOW)
    expect(setDiscount(s, activeTab(s).lines[0]!.lineId, { kind: 'percent', value: 10 }, NOW)).toBe(s)
    s = addProduct(s, biomil, NOW)
    expect(activeTab(s).lines).toHaveLength(1)
    expect(activeTab(s).lines[0]!.qty).toBe(2)
  })

  it('sửa số lượng: chỉ nhận số > 0', () => {
    let s = addProduct(initialCart(NOW), biomil, NOW)
    const id = activeTab(s).lines[0]!.lineId
    s = setQty(s, id, 5, NOW)
    expect(setQty(s, id, 0, NOW)).toBe(s)
    expect(setQty(s, id, Number.NaN, NOW)).toBe(s)
    expect(activeTab(s).lines[0]!.qty).toBe(5)
  })

  it('giỏ lưu từ trước còn giảm tay: tải lên thì bỏ giảm (NT-BH-022)', () => {
    const s = addProduct(initialCart(NOW), biomil, NOW)
    const stored = { ...activeTab(s).lines[0]!, manualDiscount: { kind: 'amount' as const, value: 5000 } }
    expect(upgradeLine(stored).manualDiscount).toBeUndefined()
  })

  it('xoá dòng', () => {
    let s = addProduct(addProduct(initialCart(NOW), biomil, NOW), kun, NOW)
    s = removeLine(s, activeTab(s).lines[0]!.lineId, NOW)
    expect(activeTab(s).lines.map((l) => l.product.sku)).toEqual(['160219001'])
  })

  it('tổng tab gồm thuế', () => {
    const s = addProduct(initialCart(NOW), biomil, NOW, 2)
    expect(tabTotals(activeTab(s))).toMatchObject({ total: 650000 })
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
    const fresh = new Map([[biomil.sku, { ...biomil, price: 330000, units: undefined, groupCode: '', barcode: '', variant: 'normal' as const, sendTax: true }]])
    const { state, repriced } = syncCatalog(s, fresh, NOW + 1)
    expect(repriced).toEqual(['100021001'])
    expect(state.tabs[0]!.lines[0]!.unitPrice).toBe(330000)
    expect(state.tabs[1]!.lines[0]!.unitPrice).toBe(325000)
  })

  it('không có gì đổi thì giữ nguyên state (không ghi IndexedDB thừa)', () => {
    const s = addProduct(initialCart(NOW), biomil, NOW)
    const same = new Map([[biomil.sku, { ...biomil, units: undefined, groupCode: '', barcode: '', variant: 'normal' as const, sendTax: true }]])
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

describe('ĐVT bán', () => {
  // Sữa hộp: Hộp ×1, Lốc_4 ×4 (ĐVT bán chính), Thùng_48 ×48 chưa khai giá
  const dielac: CartProduct = {
    id: '1',
    sku: '120052009',
    name: 'Dielac Grow 110ml',
    unitName: 'Hộp',
    price: 8750,
    taxRate: 8,
    units: [
      { unit: 'Hộp', ratio: 1, price: 8750, isDefault: false },
      { unit: 'Lốc_4', ratio: 4, price: 35000, isDefault: true },
      { unit: 'Thùng_48', ratio: 48, price: null, isDefault: false },
    ],
  }

  it('thêm vào giỏ theo ĐVT bán chính; cùng mã khác ĐVT là hai dòng', () => {
    let s = addProduct(initialCart(NOW), dielac, NOW)
    expect(activeTab(s).lines[0]).toMatchObject({ unit: 'Lốc_4', ratio: 4, unitPrice: 35000, qty: 1 })
    s = addProduct(s, dielac, NOW, 2, 'hộp')
    s = addProduct(s, dielac, NOW)
    expect(activeTab(s).lines.map((l) => `${l.qty} ${l.unit}`)).toEqual(['2 Lốc_4', '2 Hộp'])
    expect(tabTotals(activeTab(s)).total).toBe(2 * 35000 + 2 * 8750)
  })

  it('đổi ĐVT: giá theo ĐVT mới, giữ số lượng; ĐVT chưa khai giá bán 0', () => {
    let s = addProduct(initialCart(NOW), dielac, NOW, 3)
    const id = activeTab(s).lines[0]!.lineId
    s = setUnit(s, id, 'Hộp', NOW)
    expect(activeTab(s).lines[0]).toMatchObject({ unit: 'Hộp', ratio: 1, unitPrice: 8750, qty: 3 })
    s = setUnit(s, id, 'Thùng_48', NOW)
    expect(activeTab(s).lines[0]).toMatchObject({ unit: 'Thùng_48', ratio: 48, unitPrice: 0 })
    expect(setUnit(s, id, 'Két', NOW)).toBe(s)
  })

  // [2026-12-24 Võ Hoàng] NGHIEM-THU — NT-DM-033: đổi sang ĐVT không bán số lẻ mà số lượng đang lẻ → làm tròn xuống, tối thiểu 1 (đóng góp)
  it('NT-DM-033: đổi ĐVT — số lượng lẻ sang ĐVT không cho lẻ thì bỏ phần lẻ (tối thiểu 1); sang ĐVT cho lẻ giữ nguyên', () => {
    const veg = { ...dielac, sku: 'RAU', units: [
      { unit: 'Gam', ratio: 1, price: 25, isDefault: false, allowDecimal: true },
      { unit: 'Kg', ratio: 1000, price: 25000, isDefault: true, allowDecimal: true },
      { unit: 'Bó', ratio: 300, price: 7000, isDefault: false },
    ] }
    let s = addProduct(initialCart(NOW), veg, NOW, 1.5)
    const id = activeTab(s).lines[0]!.lineId
    s = setUnit(s, id, 'Gam', NOW)
    expect(activeTab(s).lines[0]).toMatchObject({ unit: 'Gam', qty: 1.5 })
    s = setUnit(s, id, 'Bó', NOW)
    expect(activeTab(s).lines[0]).toMatchObject({ unit: 'Bó', qty: 1 })
    expect([qtyForUnit(0.3, {}), qtyForUnit(2.7, {}), qtyForUnit(0.3, { allowDecimal: true }), qtyForUnit(2, {})]).toEqual([1, 2, 0.3, 2])
  })

  it('tồn giữ ở tab khác tính theo đơn vị nhỏ nhất', () => {
    let s = addProduct(initialCart(NOW), dielac, NOW, 2) // 2 lốc = 8 hộp
    const first = s.activeId
    s = newTab(s, NOW)
    expect(heldQtyBySku(s, s.activeId).get(dielac.sku)).toBe(8)
    expect(heldQtyBySku(s, first).get(dielac.sku)).toBeUndefined()
  })

  it('danh mục mới: giữ ĐVT của dòng nếu còn, giá theo ĐVT đó', () => {
    const s = addProduct(initialCart(NOW), dielac, NOW)
    const units = dielac.units.map((u) => (u.unit === 'Lốc_4' ? { ...u, price: 36000 } : u))
    const { state, repriced } = syncCatalog(s, new Map([[dielac.sku, { ...dielac, units, groupCode: '', barcode: '', variant: 'normal' as const, sendTax: true }]]), NOW)
    expect(repriced).toEqual([dielac.sku])
    expect(activeTab(state).lines[0]).toMatchObject({ unit: 'Lốc_4', unitPrice: 36000 })
  })

  it('giỏ lưu từ bản trước (chưa có ĐVT trên dòng): bán theo ĐVT gốc, giá niêm yết', () => {
    const old = { lineId: 'x', qty: 2, product: { id: '237', sku: '100021001', name: 'Biomil', unitName: 'Lon', price: 325000, taxRate: 8 } }
    expect(upgradeLine(old)).toMatchObject({ unit: 'Lon', ratio: 1, unitPrice: 325000, product: { units: [{ unit: 'Lon', ratio: 1, price: 325000 }] } })
  })

  it('áp kết quả cổng kiểm giỏ: hạ thùng xuống hộp theo tồn', () => {
    let s = addProduct(initialCart(NOW), { ...dielac, units: dielac.units.map((u) => ({ ...u, price: u.price ?? 330000 })) }, NOW, 1, 'Thùng_48')
    const line = activeTab(s).lines[0]!
    const r = verifyLine(
      { sku: line.product.sku, unit: line.unit, ratio: line.ratio, qty: line.qty, unitPrice: line.unitPrice, taxRate: 8 },
      { stock: 6, units: dielac.units },
    )
    s = applyVerify(s, s.activeId, new Map([[line.lineId, r]]), NOW)
    expect(activeTab(s).lines[0]).toMatchObject({ unit: 'Lốc_4', ratio: 4, qty: 1, unitPrice: 35000 })
  })
})

