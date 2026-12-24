import { cartTotals, findSaleUnit, preferredSaleUnit, sameUnit, uuidv7, type CartTotals, type SaleUnit, type Vnd, type VerifyLineResult } from '@tgs/pos-core'
import type { LoyaltyVoucherDto, ManualDiscount, OrderDraft, Product, ReturnDraft } from '@/api/types'
import { productUnits } from '@/features/catalog/productUnits'
import type { ShopVoucher } from '@/features/voucher/shopVoucher'
import type { PricedTab } from '@/features/promotions/pricing'

// Giỏ hàng nhiều tab hoá đơn (docs 07 §3). Toàn hàm thuần: nhận state, trả state mới — store và test dùng chung.
// - Mỗi tab mang một id = id đơn (UUID v7) gửi lên server, cố định cho tới khi thanh toán xong hoặc xoá giỏ.
// - Tab không động tới quá 8 giờ thì bỏ khi mở lại (giữ như POS cũ).

export const TAB_TTL_MS = 8 * 3600 * 1000
export const MAX_TABS = 10

/** `unitName` / `price`: ĐVT gốc (nhỏ nhất) và giá của nó; `units`: các ĐVT bán được kèm giá (luôn có ít nhất ĐVT gốc). */
export type CartProduct = Pick<Product, 'id' | 'sku' | 'name' | 'unitName' | 'price' | 'taxRate'> & {
  units: SaleUnit[]
  /** Ô Biến thể / Gửi lên thuế của mặt hàng. Giỏ lưu từ bản cũ không có: coi như Thường, có gửi thuế. */
  variant?: Product['variant']
  sendTax?: boolean
  itemId?: string
}

export type CartLine = {
  lineId: string
  product: CartProduct
  /** ĐVT bán đang chọn của dòng (Hộp / Lốc_4 / Thùng_48…). */
  unit: string
  /** 1 ĐVT bán = ratio đơn vị nhỏ nhất; tồn tính theo qty × ratio. */
  ratio: number
  /** Giá trọn 1 ĐVT bán (gồm thuế); ĐVT chưa khai giá = 0. */
  unitPrice: Vnd
  /** Số lượng theo ĐVT bán. */
  qty: number
  manualDiscount?: ManualDiscount
  /** [2026-12-04 01:35 PM Võ Hoàng] NT-BH-087: lý do giảm tay (gõ tự do, 1–200 ký tự) — chỉ có khi có `manualDiscount` (đóng góp). */
  manualReason?: string
}

// [2026-12-04 01:35 PM Võ Hoàng] NT-BH-087 — quà ngoài CTKM ("quà tay") của người được kế toán chọn (đóng góp): dòng 0đ, kho quà KKM, bắt lý do.
// Giữ riêng khỏi `lines` (hàng bán): không vào khuyến mại, không cộng dồn với dòng bán, không tính tiền.
/** Lý do gõ tự do của dòng giảm tay / quà tay / hạ quà: 1–200 ký tự sau khi bỏ khoảng trắng hai đầu. */
export const MANUAL_REASON_MAX = 200
export function cleanReason(reason: string | undefined | null): string | null {
  const r = (reason ?? '').trim()
  return r.length >= 1 && r.length <= MANUAL_REASON_MAX ? r : null
}

export type ManualGiftLine = {
  lineId: string
  product: CartProduct
  unit: string
  ratio: number
  /** Giá niêm yết 1 ĐVT (chỉ để xem / gửi clientUnitPrice); tiền quà luôn 0. */
  listPrice: Vnd
  qty: number
  reason: string
}

/** Khách của hoá đơn. Không có = khách lẻ. Có id = khách đã có; chỉ SĐT + tên = khách mới, tạo khi chốt đơn. */
export type CartCustomer = {
  id?: string
  name: string
  phone: string
  taxCode?: string
  /** NT-BH-034: hồ sơ khách lúc bán (thu ngân sửa tại chỗ) — đi theo đơn để màn "Khách xuất hoá đơn" điền sẵn. */
  email?: string
  address?: string
  companyName?: string
  /** Từ hồ sơ khách (kế toán giữ, Q17): khuyến mãi sinh nhật / theo hạng. */
  birthday?: string | null
  memberLevel?: string | null
}

/**
 * Khuyến mãi của hoá đơn: dòng chọn đã tick + mã đã nhập. `cartSig` = giỏ lúc tính lần cuối: giỏ đổi thì máy tự tick
 * chương trình đổi giá (như POS cũ), thu ngân vừa bỏ tick thì không tự tick lại.
 */
export type TabPromotions = {
  selected: Record<string, true>
  coupons: string[]
  cartSig: string
  /** Voucher đổi điểm đã tra được cho các mã trong `coupons` (máy xem trước; server kiểm lại lúc tạo đơn). */
  vouchers?: LoyaltyVoucherDto[]
  /** Máy nối kế toán: chương trình Core thu ngân bỏ tick ở hộp Khuyến mãi (evaluate chỉ gửi các chương trình còn tick). */
  coreExcluded?: string[]
  /** Máy nối kế toán: quà khách chọn cho chương trình quà lựa chọn (khuôn @2, NT-BH-049) — theo mã chương trình. */
  coreGiftChoice?: Record<string, string[]>
}

export type InvoiceTab = {
  /** = id đơn gửi lên server. */
  id: string
  /** Số thứ tự hiển thị: "Hoá đơn {no}". */
  no: number
  lines: CartLine[]
  customer?: CartCustomer
  promo?: TabPromotions
  /** Quà / voucher đổi điểm đã chọn (LoyaltyReward.index); đổi khách thì bỏ. */
  loyaltyRedeem?: string[]
  /** Voucher TGS / hãng của khách đã chọn (kế toán NT-BH-026, theo thứ tự chọn); đổi khách thì bỏ. */
  shopVouchers?: ShopVoucher[]
  /** Số quà khuyến mãi thu ngân sửa tay, theo khoá suất quà (PromoGift.key). */
  giftQty?: Record<string, number>
  /** [2026-12-04 01:35 PM Võ Hoàng] NT-BH-087: lý do thu ngân hạ quà chương trình dưới mức được hưởng, theo khoá suất quà (đóng góp). */
  giftReason?: Record<string, string>
  /** [2026-12-04 01:35 PM Võ Hoàng] NT-BH-087: quà ngoài CTKM (đóng góp). */
  manualGifts?: ManualGiftLine[]
  /** Nguồn bán (Bootstrap.saleSources.code); chưa chọn = mục đầu danh sách (POS cũ: "Gần shop"). */
  saleSource?: string
  /**
   * [2026-12-11 Võ Hoàng] Hình thức thanh toán thu ngân chọn ở ô "Hình thức TT" (mã hình thức, hoặc '__split' = Đa hình thức). Không có =
   * chưa chọn: hoá đơn mới (tab mới, đơn kế tiếp) luôn bắt đầu trống, không mặc định Tiền mặt — phải chọn mới thanh toán. (đóng góp)
   */
  payMethod?: string
  /** Lý do xuất (POS cũ: ô "Lý do xuất", mặc định XBA — xuất bán tại cửa hàng). */
  exportReason?: string
  note: string
  /**
   * Lần bấm thanh toán đang dở: giữ cả key và nguyên đơn đã gửi, để mở lại trình duyệt vẫn gửi lại
   * ĐÚNG request cũ (khác một byte là server trả IDEMPOTENCY_MISMATCH).
   */
  // [2026-12-01 01:30 PM Võ Hoàng] NT-BH-077 (L2): giữ bảng tính lúc bấm thanh toán — bán dự phòng từ lần thử này dựng đơn tạm đúng tiền đã thu.
  checkoutAttempt?: { idempotencyKey: string; draft: OrderDraft; startedAt: number; priced?: PricedTab }
  /** Đổi hàng (#22): phiếu hoàn đi cùng đơn này; `credit` = tiền hàng trả, trừ vào tổng khi thanh toán (đối trừ). */
  exchange?: TabExchange
  /** [2026-12-10 Võ Hoàng] NT-BH-109: hoá đơn ra từ đơn online chờ — gửi kèm đơn, máy chủ đóng đơn chờ khi nhận đơn. */
  onlineOrderId?: string
  /** [2026-12-11 06:30 PM Võ Hoàng] NGHIEM-THU — NT-BH-111: tiền ship của hoá đơn (công tắc shipCollect); đơn xong thì tab mới không còn (đóng góp). */
  ship?: TabShip
  /** [2026-12-11 Võ Hoàng] NGHIEM-THU — NT-BH-118: thông tin hoá đơn NHÁP khách muốn nhận (công tắc invoiceHold) — gửi kèm đơn, kế toán chốt ở BH27; đổi khách thì bỏ (đóng góp). */
  einvoiceDraft?: TabInvoiceDraft
  updatedAt: number
}

/** NT-BH-118: người mua nháp — không ô nào bắt buộc, không kiểm MST / địa chỉ ở máy bán (kế toán kiểm lúc phát hành). */
export type TabInvoiceDraft = { taxCode?: string; companyName?: string; name?: string; address?: string; email?: string }
const INVOICE_DRAFT_MAX: Record<keyof TabInvoiceDraft, number> = { taxCode: 20, companyName: 300, name: 255, address: 500, email: 255 }

/** Chỉ giữ ô có chữ (cắt khoảng trắng, cắt độ dài như máy chủ); không còn ô nào → undefined. */
export function cleanInvoiceDraft(d: TabInvoiceDraft | undefined): TabInvoiceDraft | undefined {
  if (!d) return undefined
  const out: TabInvoiceDraft = {}
  for (const k of Object.keys(INVOICE_DRAFT_MAX) as (keyof TabInvoiceDraft)[]) {
    const v = d[k]?.trim().slice(0, INVOICE_DRAFT_MAX[k])
    if (v) out[k] = v
  }
  return Object.keys(out).length ? out : undefined
}

/** NT-BH-111: ai trả ship — khách trả thì thu cùng đơn (tiền thu hộ, không vào tổng đơn); shop trả thì máy bán không gửi gì. */
export type TabShip = { payer: 'customer' | 'shop'; amount: number }

/** NT-BH-111: tiền ship khách trả gửi kèm đơn (0 = không gửi): công tắc bật, khách trả, không phải đổi hàng. */
export function shipCollectAmount(tab: Pick<InvoiceTab, 'ship' | 'exchange'>, enabled: boolean): number {
  if (!enabled || tab.exchange || tab.ship?.payer !== 'customer') return 0
  return Math.max(0, Math.round(tab.ship.amount || 0))
}

export type TabExchange = { returnDraft: ReturnDraft; credit: number; orderCode: string }

export type CartState = { tabs: InvoiceTab[]; activeId: string }

const emptyTab = (no: number, now: number): InvoiceTab => ({ id: uuidv7(now), no, lines: [], note: '', updatedAt: now })

export function initialCart(now: number): CartState {
  const tab = emptyTab(1, now)
  return { tabs: [tab], activeId: tab.id }
}

export function activeTab(state: CartState): InvoiceTab {
  return state.tabs.find((t) => t.id === state.activeId) ?? state.tabs[0]!
}

function updateTab(state: CartState, tabId: string, now: number, fn: (tab: InvoiceTab) => InvoiceTab): CartState {
  return { ...state, tabs: state.tabs.map((t) => (t.id === tabId ? { ...fn(t), updatedAt: now } : t)) }
}

/** Tab đang dở thanh toán thì khoá: đơn có thể đã tạo trên server, sửa giỏ lúc này là lệch với đơn thật. */
export function isLocked(tab: InvoiceTab): boolean {
  return tab.checkoutAttempt !== undefined
}

function updateLines(state: CartState, now: number, fn: (lines: CartLine[]) => CartLine[]): CartState {
  const tab = activeTab(state)
  if (isLocked(tab)) return state
  return updateTab(state, tab.id, now, (t) => ({ ...t, lines: fn(t.lines) }))
}

/** Mở hoá đơn mới cho lần đổi hàng (#22): mang phiếu hoàn + tiền đối trừ; chuyển sang hoá đơn đó. */
export function startExchange(state: CartState, exchange: TabExchange, now: number): CartState {
  const next = newTab(state, now)
  return updateTab(next, next.activeId, now, (t) => ({ ...t, exchange }))
}

/** Bỏ đổi hàng: hoá đơn thành hoá đơn bán thường. */
export function cancelExchange(state: CartState, tabId: string, now: number): CartState {
  return updateTab(state, tabId, now, (t) => {
    const copy = { ...t }
    delete copy.exchange
    return copy
  })
}

export function newTab(state: CartState, now: number): CartState {
  if (state.tabs.length >= MAX_TABS) return state
  // Lấy số nhỏ nhất còn trống: đóng "Hoá đơn 2" rồi mở mới thì lại là "Hoá đơn 2".
  const used = new Set(state.tabs.map((t) => t.no))
  let no = 1
  while (used.has(no)) no++
  const tab = emptyTab(no, now)
  return { tabs: [...state.tabs, tab].sort((a, b) => a.no - b.no), activeId: tab.id }
}

// [2026-12-10 Võ Hoàng] NGHIEM-THU — NT-BH-109: Ra đơn từ đơn online chờ (đóng góp)
export type OnlineFill = {
  onlineOrderId: string
  lines: { product: CartProduct; unitName?: string; qty: number }[]
  customer?: CartCustomer
  saleSource?: string
  note?: string
  /** [2026-12-17 Võ Hoàng] phí ship của đơn online → Tiền ship khách trả (đóng góp). */
  ship?: TabShip
}

/**
 * Ra đơn (NT-BH-109): đơn online đã mở ở một hoá đơn thì chuyển sang hoá đơn đó; không thì dùng hoá đơn đang mở nếu còn trống, hết thì
 * mở hoá đơn mới — điền hàng (giá theo danh mục máy bán), khách, giao, kênh, ghi chú. Đủ 10 hoá đơn thì trả nguyên trạng thái.
 */
export function openOnline(state: CartState, fill: OnlineFill, now: number): CartState {
  const open = state.tabs.find((t) => t.onlineOrderId === fill.onlineOrderId)
  if (open) return { ...state, activeId: open.id }
  const cur = activeTab(state)
  const blank = !isLocked(cur) && !cur.lines.length && !cur.customer && !cur.exchange && !cur.onlineOrderId
  const base = blank ? state : newTab(state, now)
  if (base === state && !blank) return state
  const tabId = base.activeId
  const lines: CartLine[] = fill.lines.flatMap((l) => {
    const unit = (l.unitName ? findSaleUnit(l.product.units, l.unitName) : null) ?? preferredSaleUnit(l.product.units)
    return unit && l.qty > 0 ? [{ lineId: uuidv7(now), product: l.product, ...unitFields(unit), qty: l.qty }] : []
  })
  return updateTab(base, tabId, now, (t) => ({
    ...t, lines, onlineOrderId: fill.onlineOrderId,
    ...(fill.customer ? { customer: fill.customer } : {}),
    ...(fill.saleSource ? { saleSource: fill.saleSource } : {}),
    ...(fill.note ? { note: fill.note } : {}),
    ...(fill.ship ? { ship: fill.ship } : {}),
  }))
}

export function switchTab(state: CartState, tabId: string): CartState {
  return state.tabs.some((t) => t.id === tabId) ? { ...state, activeId: tabId } : state
}

export function closeTab(state: CartState, tabId: string, now: number): CartState {
  const index = state.tabs.findIndex((t) => t.id === tabId)
  if (index < 0 || isLocked(state.tabs[index]!)) return state
  const tabs = state.tabs.filter((t) => t.id !== tabId)
  if (tabs.length === 0) return initialCart(now)
  const activeId = state.activeId === tabId ? tabs[Math.min(index, tabs.length - 1)]!.id : state.activeId
  return { tabs, activeId }
}

export function setPromotions(state: CartState, tabId: string, promo: TabPromotions, now: number): CartState {
  const tab = state.tabs.find((t) => t.id === tabId)
  if (!tab || isLocked(tab)) return state
  const same =
    tab.promo &&
    tab.promo.cartSig === promo.cartSig &&
    tab.promo.coupons.join('|') === promo.coupons.join('|') &&
    (tab.promo.vouchers ?? []).map((v) => v.code).join('|') === (promo.vouchers ?? []).map((v) => v.code).join('|') &&
    Object.keys(tab.promo.selected).sort().join('|') === Object.keys(promo.selected).sort().join('|') &&
    (tab.promo.coreExcluded ?? []).join('|') === (promo.coreExcluded ?? []).join('|') &&
    JSON.stringify(tab.promo.coreGiftChoice ?? {}) === JSON.stringify(promo.coreGiftChoice ?? {})
  if (same) return state
  return updateTab(state, tabId, now, (t) => ({ ...t, promo }))
}

/** Voucher TGS / hãng của khách cho hoá đơn (NT-BH-026). Rỗng = bỏ hết. */
export function setShopVouchers(state: CartState, tabId: string, vouchers: ShopVoucher[], now: number): CartState {
  const tab = state.tabs.find((t) => t.id === tabId)
  if (!tab || isLocked(tab)) return state
  return updateTab(state, tabId, now, (t) => {
    const next = { ...t }
    if (vouchers.length) next.shopVouchers = vouchers
    else delete next.shopVouchers
    return next
  })
}

export function setLoyaltyRedeem(state: CartState, tabId: string, redeem: string[], now: number): CartState {
  const tab = state.tabs.find((t) => t.id === tabId)
  if (!tab || isLocked(tab)) return state
  return updateTab(state, tabId, now, (t) => {
    const next = { ...t }
    if (redeem.length) next.loyaltyRedeem = redeem
    else delete next.loyaltyRedeem
    return next
  })
}

/**
 * Sửa tay số quà một suất (quầy không đủ hàng lành thì hạ; 0 = không tặng). `qty` undefined = bỏ sửa tay, về mức máy
 * tính. Trần (mức chương trình) do khuyến mãi kẹp khi tính, ở đây chỉ chặn số âm / lẻ.
 */
export function setGiftQty(state: CartState, tabId: string, key: string, qty: number | undefined, now: number, reason?: string | null): CartState {
  const tab = state.tabs.find((t) => t.id === tabId)
  if (!tab || isLocked(tab)) return state
  const next = { ...(tab.giftQty ?? {}) }
  if (qty === undefined) delete next[key]
  else next[key] = Math.max(0, Math.floor(qty))
  // [2026-12-04 01:35 PM Võ Hoàng] NT-BH-087: `reason` = lý do hạ quà (chuỗi) / bỏ lý do (null — nâng lại đủ mức); không truyền = giữ như cũ (đóng góp).
  const reasons = { ...(tab.giftReason ?? {}) }
  const r = reason === undefined || reason === null ? null : cleanReason(reason)
  if (reason === null || qty === undefined) delete reasons[key]
  else if (r) reasons[key] = r
  if (JSON.stringify(next) === JSON.stringify(tab.giftQty ?? {}) && JSON.stringify(reasons) === JSON.stringify(tab.giftReason ?? {})) return state
  return updateTab(state, tabId, now, (t) => {
    const out = { ...t }
    if (Object.keys(next).length) out.giftQty = next
    else delete out.giftQty
    if (Object.keys(reasons).length) out.giftReason = reasons
    else delete out.giftReason
    return out
  })
}

/** [2026-12-04 01:35 PM Võ Hoàng] NT-BH-087: thêm quà ngoài CTKM vào hoá đơn — bắt lý do; dòng riêng, không gộp với dòng bán hay quà khác (đóng góp). */
export function addManualGift(state: CartState, tabId: string, product: CartProduct, unitName: string | undefined, qty: number, reason: string, now: number): CartState {
  const tab = state.tabs.find((t) => t.id === tabId)
  const r = cleanReason(reason)
  const unit = (unitName ? findSaleUnit(product.units, unitName) : null) ?? preferredSaleUnit(product.units)
  const n = Math.floor(qty)
  if (!tab || isLocked(tab) || tab.exchange || !r || !unit || !Number.isFinite(n) || n <= 0) return state
  const line: ManualGiftLine = { lineId: uuidv7(now), product, unit: unit.unit, ratio: unit.ratio, listPrice: unit.price ?? 0, qty: n, reason: r }
  return updateTab(state, tabId, now, (t) => ({ ...t, manualGifts: [...(t.manualGifts ?? []), line] }))
}

/** [2026-12-04 01:35 PM Võ Hoàng] NT-BH-087: sửa số lượng quà tay (> 0; muốn bỏ thì removeManualGift) (đóng góp). */
export function setManualGiftQty(state: CartState, tabId: string, lineId: string, qty: number, now: number): CartState {
  const tab = state.tabs.find((t) => t.id === tabId)
  const n = Math.floor(qty)
  if (!tab || isLocked(tab) || !Number.isFinite(n) || n <= 0 || !tab.manualGifts?.some((g) => g.lineId === lineId)) return state
  return updateTab(state, tabId, now, (t) => ({ ...t, manualGifts: (t.manualGifts ?? []).map((g) => (g.lineId === lineId ? { ...g, qty: n } : g)) }))
}

/** [2026-12-04 01:35 PM Võ Hoàng] NT-BH-087: bỏ một dòng quà tay (đóng góp). */
export function removeManualGift(state: CartState, tabId: string, lineId: string, now: number): CartState {
  const tab = state.tabs.find((t) => t.id === tabId)
  if (!tab || isLocked(tab) || !tab.manualGifts?.some((g) => g.lineId === lineId)) return state
  return updateTab(state, tabId, now, (t) => {
    const out = { ...t }
    const rest = (t.manualGifts ?? []).filter((g) => g.lineId !== lineId)
    if (rest.length) out.manualGifts = rest
    else delete out.manualGifts
    return out
  })
}

export function setSaleSource(state: CartState, tabId: string, code: string | undefined, now: number): CartState {
  const tab = state.tabs.find((t) => t.id === tabId)
  if (!tab || isLocked(tab)) return state
  return updateTab(state, tabId, now, (t) => {
    const next = { ...t }
    if (code) next.saleSource = code
    else delete next.saleSource
    return next
  })
}

/** Hình thức thanh toán của hoá đơn (ô "Hình thức TT"); undefined / rỗng = chưa chọn. Tab đang dở thanh toán thì không đổi. */
export function setPayMethod(state: CartState, tabId: string, code: string | undefined, now: number): CartState {
  const tab = state.tabs.find((t) => t.id === tabId)
  if (!tab || isLocked(tab) || (tab.payMethod ?? '') === (code ?? '')) return state
  return updateTab(state, tabId, now, (t) => {
    const next = { ...t }
    if (code) next.payMethod = code
    else delete next.payMethod
    return next
  })
}

export function setExportReason(state: CartState, tabId: string, code: string | undefined, now: number): CartState {
  const tab = state.tabs.find((t) => t.id === tabId)
  if (!tab || isLocked(tab)) return state
  return updateTab(state, tabId, now, (t) => {
    const next = { ...t }
    if (code) next.exportReason = code
    else delete next.exportReason
    return next
  })
}

/** NT-BH-111: tiền ship + ai trả của hoá đơn; undefined = bỏ. Tab đang dở thanh toán thì không đổi. */
export function setShip(state: CartState, tabId: string, ship: TabShip | undefined, now: number): CartState {
  const tab = state.tabs.find((t) => t.id === tabId)
  if (!tab || isLocked(tab)) return state
  return updateTab(state, tabId, now, (t) => {
    const next = { ...t }
    if (ship) next.ship = { payer: ship.payer, amount: Math.max(0, Math.round(ship.amount || 0)) }
    else delete next.ship
    return next
  })
}

/** NT-BH-118: thông tin hoá đơn nháp của hoá đơn; rỗng / undefined = bỏ. Tab đang dở thanh toán thì không đổi. */
export function setInvoiceDraft(state: CartState, tabId: string, draft: TabInvoiceDraft | undefined, now: number): CartState {
  const tab = state.tabs.find((t) => t.id === tabId)
  if (!tab || isLocked(tab)) return state
  const clean = cleanInvoiceDraft(draft)
  return updateTab(state, tabId, now, (t) => {
    const next = { ...t }
    if (clean) next.einvoiceDraft = clean
    else delete next.einvoiceDraft
    return next
  })
}

/** Ghi chú tổng của hoá đơn (POS cũ: ô "Ghi chú tổng"), gửi kèm đơn. */
export function setNote(state: CartState, tabId: string, note: string, now: number): CartState {
  const tab = state.tabs.find((t) => t.id === tabId)
  if (!tab || isLocked(tab)) return state
  return updateTab(state, tabId, now, (t) => ({ ...t, note: note.slice(0, 1000) }))
}

export function setCustomer(state: CartState, customer: CartCustomer | undefined, now: number): CartState {
  const tab = activeTab(state)
  if (isLocked(tab)) return state
  return updateTab(state, tab.id, now, (t) => {
    const next = { ...t }
    // Điểm thuộc về khách: đổi khách thì bỏ phần đổi điểm đã chọn.
    if (customer?.id !== t.customer?.id) delete next.loyaltyRedeem
    // Voucher gắn SĐT khách (NT-BH-026): đổi khách thì bỏ voucher đã chọn.
    if (customer?.phone !== t.customer?.phone || customer?.id !== t.customer?.id) {
      delete next.shopVouchers
      // NT-BH-118: hoá đơn nháp là của khách vừa bỏ chọn.
      delete next.einvoiceDraft
    }
    if (customer) next.customer = customer
    else delete next.customer
    return next
  })
}

/**
 * Thêm hàng theo ĐVT bán chính (hoặc ĐVT chỉ định); dòng cùng mã, cùng ĐVT, chưa giảm giá tay thì cộng dồn.
 * Không đoán ĐVT: chọn sẵn theo cờ ĐVT bán chính (preferredSaleUnit), thu ngân đổi trên dòng nếu cần.
 */
export function addProduct(state: CartState, product: CartProduct, now: number, qty = 1, unitName?: string): CartState {
  const unit = (unitName ? findSaleUnit(product.units, unitName) : null) ?? preferredSaleUnit(product.units)
  if (!unit) return state
  return updateLines(state, now, (lines) => {
    const same = lines.find((l) => l.product.sku === product.sku && sameUnit(l.unit, unit.unit) && !l.manualDiscount)
    if (same) return lines.map((l) => (l === same ? { ...l, qty: l.qty + qty } : l))
    return [...lines, { lineId: uuidv7(now), product, ...unitFields(unit), qty }]
  })
}

function unitFields(unit: SaleUnit): Pick<CartLine, 'unit' | 'ratio' | 'unitPrice'> {
  return { unit: unit.unit, ratio: unit.ratio, unitPrice: unit.price ?? 0 }
}

/**
 * Đổi ĐVT của dòng: giá theo đúng ĐVT mới (giá đi theo ĐVT), giữ nguyên số lượng thu ngân đã gõ.
 * [2026-12-24 Võ Hoàng] NGHIEM-THU — NT-DM-033: số lượng đang lẻ mà ĐVT mới không cho bán số lẻ → làm tròn xuống (tối thiểu 1) (đóng góp)
 */
export function setUnit(state: CartState, lineId: string, unitName: string, now: number): CartState {
  const line = activeTab(state).lines.find((l) => l.lineId === lineId)
  const unit = line && findSaleUnit(line.product.units, unitName)
  if (!line || !unit || unit.unit === line.unit) return state
  const qty = qtyForUnit(line.qty, unit)
  return updateLines(state, now, (lines) => lines.map((l) => (l === line ? { ...l, ...unitFields(unit), qty } : l)))
}

/** NT-DM-033: số lượng khi đổi sang ĐVT `unit` — ĐVT không cho bán số lẻ thì bỏ phần lẻ (tối thiểu 1). */
export function qtyForUnit(qty: number, unit: Pick<SaleUnit, 'allowDecimal'>): number {
  return Number.isInteger(qty) || unit.allowDecimal === true ? qty : Math.max(1, Math.floor(qty))
}

/** Số lượng phải > 0; muốn bỏ dòng thì dùng removeLine. */
export function setQty(state: CartState, lineId: string, qty: number, now: number): CartState {
  if (!Number.isFinite(qty) || qty <= 0) return state
  return updateLines(state, now, (lines) => lines.map((l) => (l.lineId === lineId ? { ...l, qty } : l)))
}

/**
 * NT-BH-022 (17/11/2026): thu ngân không giảm tay. [2026-12-04 01:35 PM Võ Hoàng] NT-BH-087 (đóng góp): người được kế toán chọn (bootstrap `manualPromo`,
 * màn bán kiểm; máy chủ kiểm lại) giảm tay được, BẮT lý do 1–200 ký tự; thiếu lý do / giá trị sai thì không đổi. `undefined` = bỏ giảm
 * (và lý do). Không trần (C4): chỉ chặn % ngoài (0, 100] và tiền ≤ 0 / vượt tiền dòng.
 */
export function setDiscount(state: CartState, lineId: string, discount: ManualDiscount | undefined, now: number, reason?: string): CartState {
  const line = activeTab(state).lines.find((l) => l.lineId === lineId)
  if (!line) return state
  if (!discount) {
    if (!line.manualDiscount && !line.manualReason) return state
    return updateLines(state, now, (lines) =>
      lines.map((l) => {
        if (l.lineId !== lineId) return l
        const out = { ...l }
        delete out.manualDiscount
        delete out.manualReason
        return out
      }),
    )
  }
  const r = cleanReason(reason)
  const v = discount.value
  const ok = Number.isFinite(v) && (discount.kind === 'percent' ? v > 0 && v <= 100 : v > 0 && v <= line.unitPrice * line.qty)
  if (!r || !ok) return state
  return updateLines(state, now, (lines) => lines.map((l) => (l.lineId === lineId ? { ...l, manualDiscount: discount, manualReason: r } : l)))
}

export function removeLine(state: CartState, lineId: string, now: number): CartState {
  return updateLines(state, now, (lines) => lines.filter((l) => l.lineId !== lineId))
}

/**
 * Làm trống tab và đổi id đơn. Dùng khi xoá giỏ và sau khi thanh toán xong: id cũ có thể đã nằm ở server,
 * giữ lại thì lần bán sau trùng id → server trả về đơn cũ.
 */
export function resetTab(state: CartState, tabId: string, now: number): CartState {
  const tab = state.tabs.find((t) => t.id === tabId)
  if (!tab) return state
  const fresh = emptyTab(tab.no, now)
  return {
    tabs: state.tabs.map((t) => (t.id === tabId ? fresh : t)),
    activeId: state.activeId === tabId ? fresh.id : state.activeId,
  }
}

export function startCheckout(state: CartState, tabId: string, idempotencyKey: string, draft: OrderDraft, now: number, priced?: PricedTab): CartState {
  return updateTab(state, tabId, now, (t) => ({ ...t, checkoutAttempt: { idempotencyKey, draft, startedAt: now, ...(priced ? { priced } : {}) } }))
}

export function endCheckoutAttempt(state: CartState, tabId: string, now: number): CartState {
  return updateTab(state, tabId, now, (t) => {
    const next = { ...t }
    delete next.checkoutAttempt
    return next
  })
}

/** Bỏ tab quá hạn khi mở lại máy; tab đang dở thanh toán thì giữ để còn gửi lại đúng key. */
export function dropExpired(state: CartState, now: number): CartState {
  const tabs = state.tabs.filter((t) => t.checkoutAttempt || now - t.updatedAt < TAB_TTL_MS)
  if (tabs.length === 0) return initialCart(now)
  return { tabs, activeId: tabs.some((t) => t.id === state.activeId) ? state.activeId : tabs[0]!.id }
}

export function tabTotals(tab: InvoiceTab): CartTotals {
  return cartTotals(
    tab.lines.map((l) => ({
      sku: l.product.sku,
      unitPrice: l.unitPrice,
      qty: l.qty,
      manualDiscount: l.manualDiscount,
      taxRate: l.product.taxRate,
    })),
  )
}

/** Số lượng (đơn vị nhỏ nhất) từng mã đang nằm trong các tab khác: tồn dùng chung cho mọi hoá đơn đang mở. */
export function heldQtyBySku(state: CartState, excludeTabId: string): Map<string, number> {
  const held = new Map<string, number>()
  for (const t of state.tabs) {
    if (t.id === excludeTabId) continue
    for (const l of t.lines) held.set(l.product.sku, (held.get(l.product.sku) ?? 0) + l.qty * l.ratio)
  }
  return held
}

/**
 * Danh mục vừa cập nhật (giá / thuế / tên đổi): áp vào các dòng trong giỏ, để lần thanh toán sau không bị
 * PRICE_CHANGED mãi. Bỏ qua tab đang dở thanh toán (đơn đã gửi đi với giá cũ). Trả về các SKU đã đổi giá.
 */
export function syncCatalog(
  state: CartState,
  bySku: ReadonlyMap<string, Product>,
  now: number,
): { state: CartState; repriced: string[] } {
  const repriced = new Set<string>()
  const tabs = state.tabs.map((t) => {
    if (isLocked(t)) return t
    let changed = false
    const lines = t.lines.map((l) => {
      const p = bySku.get(l.product.sku.toUpperCase()) ?? bySku.get(l.product.sku)
      if (!p) return l
      const next = toCartProduct(p)
      // Giá đi theo ĐVT: giữ ĐVT của dòng nếu còn (theo tên), không còn thì về ĐVT bán chính.
      const unit = findSaleUnit(next.units, l.unit) ?? preferredSaleUnit(next.units)
      if (!unit) return l
      const fields = unitFields(unit)
      const same =
        fields.unitPrice === l.unitPrice && fields.ratio === l.ratio && fields.unit === l.unit &&
        next.taxRate === l.product.taxRate && next.name === l.product.name &&
        next.variant === l.product.variant && next.sendTax === l.product.sendTax
      if (same && JSON.stringify(next.units) === JSON.stringify(l.product.units)) return l
      if (fields.unitPrice !== l.unitPrice) repriced.add(l.product.sku)
      changed = true
      return { ...l, product: next, ...fields }
    })
    return changed ? { ...t, lines, updatedAt: now } : t
  })
  const anyChanged = tabs.some((t, i) => t !== state.tabs[i])
  return { state: anyChanged ? { ...state, tabs } : state, repriced: [...repriced] }
}

export function toCartProduct(p: Product): CartProduct {
  return {
    id: p.id,
    sku: p.sku,
    name: p.name,
    unitName: p.unitName,
    price: p.price,
    taxRate: p.taxRate,
    variant: p.variant,
    sendTax: p.sendTax,
    ...(p.itemId ? { itemId: p.itemId } : {}),
    units: productUnits(p),
  }
}

/** Dòng giỏ đã lưu ở bản trước khi có ĐVT bán: chưa có `unit` / `ratio` / `unitPrice` / `product.units`. */
export type StoredCartLine = Omit<CartLine, 'unit' | 'ratio' | 'unitPrice' | 'product'> &
  Partial<Pick<CartLine, 'unit' | 'ratio' | 'unitPrice'>> & { product: Omit<CartProduct, 'units'> & { units?: SaleUnit[] } }

/** Nạp giỏ từ IndexedDB: dòng cũ coi như bán theo ĐVT gốc với giá niêm yết. */
export function upgradeLine(l: StoredCartLine): CartLine {
  const product = { ...l.product, units: l.product.units ?? productUnits(l.product) }
  // [2026-12-04 01:35 PM Võ Hoàng] NT-BH-087 (đóng góp): giữ giảm tay + lý do (người được chọn giảm tay — máy chủ kiểm lại quyền). Giảm tay không có lý do
  // (giỏ lưu từ trước NT-BH-022) thì bỏ: máy chủ từ chối dòng giảm tay thiếu lý do.
  const rest: StoredCartLine = { ...l }
  if (!rest.manualDiscount || !cleanReason(rest.manualReason)) {
    delete rest.manualDiscount
    delete rest.manualReason
  }
  return { ...rest, product, unit: l.unit ?? product.unitName, ratio: l.ratio ?? 1, unitPrice: l.unitPrice ?? product.price }
}

/**
 * Áp kết quả cổng kiểm giỏ (verifyLine của @tgs/pos-core) vào tab: ĐVT, số lượng, giá, thuế suất mới.
 * `results` theo lineId; dòng không có kết quả giữ nguyên.
 */
export function applyVerify(state: CartState, tabId: string, results: ReadonlyMap<string, VerifyLineResult>, now: number): CartState {
  const tab = state.tabs.find((t) => t.id === tabId)
  if (!tab || isLocked(tab)) return state
  return updateTab(state, tabId, now, (t) => ({
    ...t,
    lines: t.lines.map((l) => {
      const r = results.get(l.lineId)
      if (!r) return l
      const v = r.line
      if (v.unit === l.unit && v.ratio === l.ratio && v.qty === l.qty && v.unitPrice === l.unitPrice && v.taxRate === l.product.taxRate) return l
      return { ...l, unit: v.unit, ratio: v.ratio, qty: v.qty, unitPrice: v.unitPrice, product: { ...l.product, taxRate: v.taxRate } }
    }),
  }))
}
