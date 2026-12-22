import { create } from 'zustand'
import type { VerifyLineResult } from '@tgs/pos-core'
import type { ManualDiscount, OrderDraft, Product } from '@/api/types'
import { posDb } from '@/infrastructure/posDb'
import * as cart from './cartLogic'
import type { ShopVoucher } from '@/features/voucher/shopVoucher'
import type { PricedTab } from '@/features/promotions/pricing'
import { autoSave, loadCart, type AutoSave } from './cartPersistence'

// Store giỏ hàng: bọc các hàm thuần trong cartLogic, thời gian lấy lúc gọi.
// Chưa nạp xong từ IndexedDB thì `ready = false`; màn bán hàng chờ cờ này rồi mới cho thao tác.

type CartStore = cart.CartState & {
  ready: boolean
  addProduct: (product: cart.CartProduct, qty?: number, unitName?: string) => void
  setQty: (lineId: string, qty: number) => void
  setUnit: (lineId: string, unitName: string) => void
  /** Áp kết quả cổng kiểm giỏ trước khi thanh toán. */
  applyVerify: (tabId: string, results: ReadonlyMap<string, VerifyLineResult>) => void
  /** [2026-12-04 01:35 PM Võ Hoàng] NT-BH-087: giảm tay kèm lý do (người được kế toán chọn) (đóng góp). */
  setDiscount: (lineId: string, discount: ManualDiscount | undefined, reason?: string) => void
  removeLine: (lineId: string) => void
  setCustomer: (customer: cart.CartCustomer | undefined) => void
  setPromotions: (tabId: string, promo: cart.TabPromotions) => void
  setLoyaltyRedeem: (tabId: string, redeem: string[]) => void
  setShopVouchers: (tabId: string, vouchers: ShopVoucher[]) => void
  /** NT-BH-087: `reason` = lý do hạ quà; null = bỏ lý do (nâng lại đủ mức). */
  setGiftQty: (tabId: string, key: string, qty: number | undefined, reason?: string | null) => void
  /** [2026-12-04 01:35 PM Võ Hoàng] NT-BH-087: quà ngoài CTKM (đóng góp). */
  addManualGift: (tabId: string, product: cart.CartProduct, unitName: string | undefined, qty: number, reason: string) => void
  setManualGiftQty: (tabId: string, lineId: string, qty: number) => void
  removeManualGift: (tabId: string, lineId: string) => void
  setSaleSource: (tabId: string, code: string | undefined) => void
  /** Hình thức thanh toán của hoá đơn (undefined = chưa chọn). */
  setPayMethod: (tabId: string, code: string | undefined) => void
  setExportReason: (tabId: string, code: string | undefined) => void
  setNote: (tabId: string, note: string) => void
  /** NT-BH-111: tiền ship của hoá đơn (undefined = bỏ). */
  setShip: (tabId: string, ship: cart.TabShip | undefined) => void
  /** NT-BH-118: thông tin hoá đơn nháp (undefined / rỗng = bỏ). */
  setInvoiceDraft: (tabId: string, draft: cart.TabInvoiceDraft | undefined) => void
  newTab: () => void
  /** [2026-12-10 Võ Hoàng] NT-BH-109: Ra đơn từ đơn online chờ — trả false khi đã đủ 10 hoá đơn. */
  openOnline: (fill: cart.OnlineFill) => boolean
  /** Đổi hàng (#22): hoá đơn mới mang phiếu hoàn + tiền đối trừ. */
  startExchange: (exchange: cart.TabExchange) => void
  cancelExchange: (tabId: string) => void
  switchTab: (tabId: string) => void
  closeTab: (tabId: string) => void
  resetTab: (tabId: string) => void
  startCheckout: (tabId: string, idempotencyKey: string, draft: OrderDraft, priced?: PricedTab) => void
  endCheckoutAttempt: (tabId: string) => void
  /** Áp danh mục mới vào giỏ; trả về các SKU đã đổi giá. */
  syncCatalog: (bySku: ReadonlyMap<string, Product>) => string[]
}

export const useCart = create<CartStore>((set) => {
  const apply = (fn: (s: cart.CartState, now: number) => cart.CartState) =>
    set((s) => fn({ tabs: s.tabs, activeId: s.activeId }, Date.now()))
  return {
    ...cart.initialCart(Date.now()),
    ready: false,
    addProduct: (p, qty, unitName) => apply((s, now) => cart.addProduct(s, p, now, qty, unitName)),
    setQty: (id, qty) => apply((s, now) => cart.setQty(s, id, qty, now)),
    setUnit: (id, unitName) => apply((s, now) => cart.setUnit(s, id, unitName, now)),
    applyVerify: (tabId, results) => apply((s, now) => cart.applyVerify(s, tabId, results, now)),
    setDiscount: (id, d, reason) => apply((s, now) => cart.setDiscount(s, id, d, now, reason)),
    removeLine: (id) => apply((s, now) => cart.removeLine(s, id, now)),
    setCustomer: (c) => apply((s, now) => cart.setCustomer(s, c, now)),
    setPromotions: (id, promo) => apply((s, now) => cart.setPromotions(s, id, promo, now)),
    setLoyaltyRedeem: (id, redeem) => apply((s, now) => cart.setLoyaltyRedeem(s, id, redeem, now)),
    setShopVouchers: (id, vouchers) => apply((s, now) => cart.setShopVouchers(s, id, vouchers, now)),
    setGiftQty: (id, key, qty, reason) => apply((s, now) => cart.setGiftQty(s, id, key, qty, now, reason)),
    addManualGift: (id, p, unit, qty, reason) => apply((s, now) => cart.addManualGift(s, id, p, unit, qty, reason, now)),
    setManualGiftQty: (id, lineId, qty) => apply((s, now) => cart.setManualGiftQty(s, id, lineId, qty, now)),
    removeManualGift: (id, lineId) => apply((s, now) => cart.removeManualGift(s, id, lineId, now)),
    setSaleSource: (id, code) => apply((s, now) => cart.setSaleSource(s, id, code, now)),
    setPayMethod: (id, code) => apply((s, now) => cart.setPayMethod(s, id, code, now)),
    setExportReason: (id, code) => apply((s, now) => cart.setExportReason(s, id, code, now)),
    setNote: (id, note) => apply((s, now) => cart.setNote(s, id, note, now)),
    setShip: (id, ship) => apply((s, now) => cart.setShip(s, id, ship, now)),
    setInvoiceDraft: (id, draft) => apply((s, now) => cart.setInvoiceDraft(s, id, draft, now)),
    newTab: () => apply((s, now) => cart.newTab(s, now)),
    openOnline: (fill) => {
      let ok = false
      apply((s, now) => {
        const next = cart.openOnline(s, fill, now)
        ok = next !== s
        return next
      })
      return ok
    },
    startExchange: (exchange) => apply((s, now) => cart.startExchange(s, exchange, now)),
    cancelExchange: (tabId) => apply((s, now) => cart.cancelExchange(s, tabId, now)),
    switchTab: (id) => apply((s) => cart.switchTab(s, id)),
    closeTab: (id) => apply((s, now) => cart.closeTab(s, id, now)),
    resetTab: (id) => apply((s, now) => cart.resetTab(s, id, now)),
    startCheckout: (id, key, draft, priced) => apply((s, now) => cart.startCheckout(s, id, key, draft, now, priced)),
    endCheckoutAttempt: (id) => apply((s, now) => cart.endCheckoutAttempt(s, id, now)),
    syncCatalog: (bySku) => {
      let repriced: string[] = []
      apply((s, now) => {
        const r = cart.syncCatalog(s, bySku, now)
        repriced = r.repriced
        return r.state
      })
      return repriced
    },
  }
})

export const useActiveTab = () => useCart((s) => cart.activeTab(s))

let hydrating: Promise<void> | null = null
let saver: AutoSave | null = null

/** Nạp giỏ từ IndexedDB một lần rồi bật tự lưu. Lỗi IndexedDB (trình duyệt chặn…) thì vẫn bán được, chỉ không lưu. */
export function hydrateCart(onError: (err: unknown) => void = console.error): Promise<void> {
  hydrating ??= (async () => {
    let state = cart.initialCart(Date.now())
    try {
      state = await loadCart(posDb, Date.now())
    } catch (err) {
      onError(err)
    }
    useCart.setState({ ...state, ready: true })
    saver = autoSave(
      posDb,
      state,
      (listener) =>
        useCart.subscribe((s, prev) => {
          if (s.tabs !== prev.tabs || s.activeId !== prev.activeId) listener({ tabs: s.tabs, activeId: s.activeId })
        }),
      onError,
    )
    // Ẩn tab / đóng trang: ghi nốt phần đang gom (cố gắng hết sức, trình duyệt có thể cắt ngang khi đóng hẳn).
    window.addEventListener('pagehide', () => void saver?.flush())
    document.addEventListener('visibilitychange', () => document.visibilityState === 'hidden' && void saver?.flush())
  })()
  return hydrating
}

/**
 * Ghi giỏ xuống IndexedDB ngay. Thanh toán gọi trước khi gửi đơn (key + đơn phải nằm trên máy trước khi request
 * rời máy) và sau khi xong (tab đã làm trống), để tắt trình duyệt giữa chừng không bị lệch với server.
 */
export async function flushCart(): Promise<void> {
  await saver?.flush()
}
