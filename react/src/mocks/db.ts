// Kho dữ liệu của fake API, giữ trong bộ nhớ. Tạo đơn xong thì tồn, danh sách đơn
// đều thấy thay đổi. Tải lại trang là về dữ liệu ban đầu (chưa lưu IndexedDB, docs 13 §1).
import type { BranchRef, LoyaltyVoucherDto, Order, PaymentMethod, Product, PromotionPolicy, ReturnApprovalRequest, ReturnOrder, SessionUser, ShiftReport, ShiftWarning } from '@/api/types'
import { DEMO_BRANCH_CODE, DEMO_USER_ID } from '@/infrastructure/demoIdentity'
import { fakeCustomers } from './fakeCustomers'
import { seedLedgers, seedVouchers } from './fakeLoyalty'
import { FAKE_PROMOTIONS } from './fakePromotions'
import { promoId } from '@/features/promotions/promoLookups'
import { uuidv7, type LedgerEntry } from '@tgs/pos-core'
import productsFixture from './fixtures/products.json'
import stockFixture from './fixtures/stock.json'
import { resetShopVouchers } from './fakeShopVouchers'
import type { PromoLimit } from '@/features/promotions/promoLimits'

export const BRANCH = { code: DEMO_BRANCH_CODE, name: 'Shop 1 (dữ liệu giả)', no: '001' }
export const FAKE_USER = { id: DEMO_USER_ID, name: 'Thu ngân (giả)', roles: ['cashier'] }
export const MIN_TOTAL = 1000

/**
 * 🧪 Hình thức thanh toán của chi nhánh. Bản thật lấy từ danh mục hình thức thanh toán của kế toán (docs 17 §5.1);
 * danh sách ở đây theo màn "Đa hình thức thanh toán" của POS cũ (pos-split-payment.js).
 */
export const PAYMENT_METHODS: PaymentMethod[] = [
  { code: 'cash', name: 'Tiền mặt', kind: 'cash', accountingCode: 'TM' },
  { code: 'qr', name: 'QR VTB CT', kind: 'qr', accountingCode: 'QR-VTB-CT' },
  { code: 'card', name: 'Quẹt thẻ VietinBank', kind: 'card', accountingCode: 'POS-VTB-CN' },
  {
    code: 'transfer',
    name: 'Chuyển khoản',
    kind: 'transfer',
    accountingCode: 'CK',
    confirm:
      'CHUYỂN KHOẢN = TIỀN VÀO TÀI KHOẢN CÔNG TY TỔNG (NHCT09 · Vietinbank CN Hà Tây, HN — TMĐT). CHỈ chọn cho đơn THƯƠNG MẠI ĐIỆN TỬ. Khách quét QR tại shop thì chọn "QR VTB CT".',
  },
  { code: 'voucher', name: 'Voucher', kind: 'voucher', accountingCode: 'VOUCHER' },
  { code: 'voucher_20k', name: 'Voucher 20K - TGS Dokma', kind: 'voucher', accountingCode: 'PMH-DOKMA-20K', denomination: 20000 },
  { code: 'voucher_37k', name: 'Voucher 37K - TGS Dokma', kind: 'voucher', accountingCode: 'PMH-DOKMA-37K', denomination: 37000 },
  { code: 'credit', name: 'Ghi (thu sau)', kind: 'credit', accountingCode: 'CONGNO' },
  // Đổi hàng: tiền hàng trả lại trừ vào đơn mới (POS cũ: phiếu thu doi_tru "Đối trừ công nợ"). Không chọn tay.
  { code: 'doi_tru', name: 'Đối trừ hàng trả lại', kind: 'offset', accountingCode: 'DOI_TRU' },
]

/** 🧪 MST của chi nhánh giả (cây thuế: HO → MST chi nhánh → shop). */
export const BRANCH_TAX_CODE = '0101234567-001'

/** Luật hoàn / đổi (họp 04/11): 3 ngày, được trả ở shop khác cùng MST. */
export const RETURN_POLICY: { days: number; crossShop: 'same_shop' | 'same_tax_code' } = { days: 3, crossShop: 'same_tax_code' }

/** 🧪 Kho loại KTL "Kho hàng trả lại" nhận hàng khách trả bị lỗi / hết hạn (NT-BH-024; bản thật: kế toán chọn ở BH17). */
export const BAD_RETURN_WAREHOUSE = 'KHO-TRA-LAI'
/**
 * 🧪 Kênh bán (NT-BH-031): đúng 14 kênh module pos nạp sẵn (nguồn bán POS cũ `TGS_POS_Sale_Source::options`), cùng mã, cùng thứ tự,
 * cùng loại; mục đầu là mặc định ("Gần shop"). Bản thật: danh mục Kênh bán hàng do kế toán khai (màn Kênh bán hàng của module pos).
 */
export const SALE_SOURCES: { code: string; name: string; kind: 'online' | 'offline' }[] = ([
  ['GAN_SHOP', 'Gần shop', 'offline'], ['GIOI_THIEU', 'Giới thiệu', 'offline'], ['HOTLINE', 'Hotline', 'offline'], ['ZALO', 'Zalo', 'online'],
  ['WEBSITE', 'Website', 'online'], ['KHAC', 'Khác', 'offline'], ['FACEBOOK_CT', 'Facebook CT', 'online'], ['FACEBOOK_CN', 'Facebook CN', 'online'],
  ['IG_TIKTOK_CT', 'IG-Tik Tok CT', 'online'], ['IG_TIKTOK_CN', 'IG-Tik Tok CN', 'online'], ['LIVESTREAM_CT', 'Livestream CT', 'online'],
  ['LIVESTREAM_CN', 'Livestream CN', 'online'], ['TMDT_SHOPEE', 'TMĐT-Shopee', 'online'], ['TMDT_LAZADA', 'TMĐT-Lazada', 'online'],
] as const).map(([code, name, kind]) => ({ code, name, kind }))

/** 🧪 Kênh của đơn như module pos (NT-BH-031): trống / "tai_quay" → Gần shop; theo mã (hoa thường như nhau) hoặc theo tên (máy cũ gửi tên). */
export function findSaleSource(input: string | undefined): (typeof SALE_SOURCES)[number] | undefined {
  const raw = (input ?? '').trim()
  if (!raw || raw === 'tai_quay') return SALE_SOURCES[0]
  const fold = (s: string) => s.normalize('NFC').trim().toLowerCase()
  return SALE_SOURCES.find((x) => x.code === raw.toUpperCase()) ?? SALE_SOURCES.find((x) => fold(x.name) === fold(raw))
}

export const QR_TTL_MS = 5 * 60 * 1000

type IdempotencyRecord =
  | { hash: string; state: 'processing' }
  | { hash: string; state: 'done'; status: number; body: unknown }

/**
 * 🧪 ĐVT giả: kế toán mới có 13 dòng `product_units`, dump WP (bảng stock_convert) không còn. Sữa hộp nhỏ
 * (110 / 180 / 200 ml) bán thêm Lốc_4 (ĐVT bán chính) và Thùng_48 (giá sỉ −3%, làm tròn nghìn); mã chia hết cho 5
 * để Thùng_48 chưa khai giá, thử nhánh "bán giá 0". Các mã khác chỉ bán theo ĐVT gốc.
 */
export function withFakeUnits(p: Product): Product {
  // [2026-12-24 Võ Hoàng] NGHIEM-THU — NT-DM-033: ĐVT đo lường (Kg, Gam, Lít, Mét) cho bán số lẻ như DM15 tích sẵn (đóng góp)
  if (/^(kg|gam|gram|g|lít|lit|mét|met)$/i.test(p.unitName.trim())) return { ...p, units: [{ unit: p.unitName, ratio: 1, price: p.price, isDefault: true, allowDecimal: true }] }
  if (p.unitName !== 'Hộp' || !/\b(110|180|200) ?ml\b/i.test(p.name) || p.price <= 0) return p
  const caseUnpriced = Number(p.sku) % 5 === 0
  return {
    ...p,
    units: [
      { unit: 'Hộp', ratio: 1, price: p.price, isDefault: false },
      { unit: 'Lốc_4', ratio: 4, price: p.price * 4, isDefault: true },
      { unit: 'Thùng_48', ratio: 48, price: caseUnpriced ? null : Math.round((p.price * 48 * 0.97) / 1000) * 1000, isDefault: false },
    ],
  }
}

export type FakeQrPayment = {
  id: string
  orderId: string
  billCode: string
  amount: number
  content: string
  status: 'pending' | 'paid' | 'cancelled'
  expiresAt: string
  createdAt: string
  paidAt?: string
  /** Đã báo module pos chưa (lỗi thì lần hỏi sau báo lại). */
  notified: boolean
}

type Reservation = { orderId: string; sku: string; qty: number; timer?: ReturnType<typeof setTimeout> }

function createDb() {
  // Bản sao: test / kịch bản sửa sản phẩm không làm bẩn fixture cho lần reset sau.
  const products = (structuredClone(productsFixture) as Product[]).map(withFakeUnits)
  return {
    products,
    productsBySku: new Map(products.map((p) => [p.sku, p])),
    stock: new Map(Object.entries(stockFixture as Record<string, number>)),
    reservations: [] as Reservation[],
    customers: fakeCustomers(),
    /** Sổ điểm từng khách (bản thật: phần mềm kế toán, docs 19). Gán ở cuối createDb. */
    loyalty: new Map<string, LedgerEntry[]>(),
    /** Voucher đổi điểm đã phát, theo mã (bản thật: phần mềm kế toán; POS cũ: option tgs_loyalty_issued_vouchers). */
    vouchers: new Map<string, LoyaltyVoucherDto>(),
    orders: new Map<string, Order>(),
    /** 🧪 Đơn của shop KHÁC trong công ty (tra khi hoàn / đổi ở shop khác). Gieo khi tra lần đầu. */
    remoteOrders: new Map<string, Order>(),
    /** Số lượng (ĐVT gốc) từng mã của đơn chờ QR: giữ lại tồn khi gia hạn / bấm tay sau khi hết hạn. */
    qrQty: new Map<string, [string, number][]>(),
    /** 🧪 Cổng WP giả (tgs_pos TGS_POS_Qr_Gateway): yêu cầu thanh toán QR theo đơn, và sao kê ngân hàng giả. */
    qrPayments: new Map<string, FakeQrPayment>(),
    nextQrPaymentId: 500,
    bankTxns: [] as { id: string; description: string; amount: number; time: string }[],
    /** 🧪 Hoá đơn điện tử giả (plugin tgs-viettel-invoice): đơn PG → id phiếu bán bản sao; trạng thái theo phiếu. */
    einvoiceLedger: new Map<string, number>(),
    /** 🧪 Đơn dự phòng WP nhận (tgs_pos fallback-orders → local_ledger tạm). */
    fallbackOrders: new Map<string, Order>(),
    einvoices: new Map<number, { state: 'done' | 'cqt_error'; invoiceNo?: string; buyer: Record<string, string>; excluded: number[] }>(),
    nextInvoiceNo: 1001,
    /** 🧪 NT-BH-034: email PDF hoá đơn đã gửi, tin Zalo kế toán, tra MST (mã → doanh nghiệp; không có = không tồn tại), lỗi người mua giả. */
    einvoiceEmails: [] as { saleLedgerId: number; to: string }[],
    // [2026-12-05 08:40 AM Võ Hoàng] Lần gửi lại hoá đơn (REST retry) và danh sách dòng loại trừ kèm theo (null = không gửi) (đóng góp)
    einvoiceRetries: [] as { saleLedgerId: number; excluded: number[] | null }[],
    zaloNotifies: [] as { saleLedgerId: number; taxState: string; clientError: string }[],
    taxRegistry: new Map<string, { company_name: string; address: string; status: string }>([
      ['0101234567', { company_name: 'CÔNG TY TNHH THỬ NGHIỆM', address: '1 Phố Thử, Hà Nội', status: 'Đang hoạt động' }],
      ['0109999999', { company_name: 'CÔNG TY ĐÃ ĐÓNG', address: '9 Phố Cũ, Hà Nội', status: 'Ngừng hoạt động' }],
    ]),
    /** Mã số thuế Viettel coi là sai (phát hành báo lỗi người mua). */
    badBuyerTaxCodes: new Set<string>(),
    /** Mã hàng chính sữa dưới 24 tháng (danh mục thật có cờ; fake: test tự thêm). */
    under24Skus: new Set<string>(),
    /** Luật quà phải là mã không gửi thuế (site option tgs_pos_gift_tax_mode): mặc định cảnh báo. */
    giftTaxMode: 'warn' as 'warn' | 'block',
    /** [2026-12-04 01:35 PM Võ Hoàng] NT-BH-087: người đăng nhập (giả) có trong danh sách được tặng quà / giảm ngoài CTKM — test tắt để thử thu ngân thường (đóng góp). */
    manualPromo: true,
    /** [2026-12-24 Võ Hoàng] NT-DM-033: BH17 ⑦ Bán số lượng lẻ của máy giả — bật để thử ô số lượng ĐVT Kg / Gam (đóng góp). */
    decimalQty: true,
    /** [2026-12-04 02:51 PM Võ Hoàng] NT-BH-088: hạn mức SL quà / hàng được giảm còn lại theo chương trình (đơn vị gốc) — mặc định không có, test tự khai (đóng góp). */
    promoLimits: [] as PromoLimit[],
    /** Phiếu hoàn theo id. */
    returns: new Map<string, ReturnOrder>(),
    nextReturnNo: 1,
    /** NT-BH-030: yêu cầu trả quá hạn theo id (kế toán duyệt / từ chối ở BH14 của kế toán). */
    returnApprovals: new Map<string, ReturnApprovalRequest>(),
    /** Ca đang mở của chi nhánh (fake mở sẵn một ca); null = đã chốt, chưa mở ca mới. */
    shift: { id: uuidv7(), openedAt: new Date().toISOString(), openingCash: 0 } as { id: string; openedAt: string; openingCash: number } | null,
    closedShifts: [] as ShiftReport[],
    /** [2026-12-23 10:58 PM Võ Hoàng] Chốt 23/12 mục 6: việc chuyển ca sau kế toán trả trong ca (phiếu chuyển kho chờ nhận, đơn online…). */
    shiftWarnings: [] as ShiftWarning[],
    /** Lượt đã dùng mã CTKM (bản thật: meta.total_used / customer_uses của chương trình, ghi lúc lưu đơn). */
    promoUsage: new Map<number, { total: number; customers: Record<string, number> }>(),
    /** Số bản đang hiệu lực của từng chương trình (Policy Registry giả, PHASE-031); không có = bản 1. */
    promoVersions: new Map<number, number>(),
    idempotency: new Map<string, IdempotencyRecord>(),
    /** Idempotency-Key của các lệnh ghi khác (hoàn hàng, mở / chốt ca). */
    otherIdempotency: new Map<string, { hash: string; status: number; body: unknown }>(),
    /** Khoá đã trả IN_PROGRESS một lần (kịch bản in_progress). */
    inProgressSeen: new Set<string>(),
    /** Khoá đã bị "mất response" một lần (kịch bản lost_response). */
    lostResponseSeen: new Set<string>(),
    tokens: new Map<string, { userId: string; expiresAt: number }>(),
    refreshTokens: new Set<string>(),
    nextSaleNo: 10000,
    /** Số đã cấp cho từng máy, chưa dùng. */
    issuedCodes: new Map<string, Set<string>>(),
    /** Người và chi nhánh của phiên; vé từ trang vỏ WP thì lấy theo vé (auth.ts). */
    session: { user: FAKE_USER as SessionUser, branch: { code: BRANCH.code, name: BRANCH.name } as BranchRef },
    /** 🧪 Người xem báo cáo có quyền pos:report (kế toán / quản lý) → báo cáo bán hàng trả cột giá vốn (NT-BH-043 Q3). Mặc định thu ngân. */
    reportCanCost: false,
  }
}

function createDbWithLoyalty() {
  const d = createDb()
  d.loyalty = seedLedgers(d.customers)
  d.vouchers = seedVouchers(d.customers)
  return d
}

export let db = createDbWithLoyalty()

export function resetDb(): void {
  for (const r of db.reservations) clearTimeout(r.timer)
  db = createDbWithLoyalty()
  resetShopVouchers()
}

export function heldQty(sku: string): number {
  return db.reservations.filter((r) => r.sku === sku).reduce((sum, r) => sum + r.qty, 0)
}

export function availableQty(sku: string): number {
  return (db.stock.get(sku) ?? 0) - heldQty(sku)
}

export function releaseReservations(orderId: string): void {
  db.reservations = db.reservations.filter((r) => {
    if (r.orderId !== orderId) return true
    clearTimeout(r.timer)
    return false
  })
}

/**
 * Mã shop của dãy số giả. Chi nhánh của phiên là mã shop thật (1–5 chữ HOA / số, như kế toán domain/codes.ts isShopCode) → dùng
 * đúng mã đó như module pos kế toán ({shop}BT…, G1: máy bán từ chối số của chi nhánh khác); chi nhánh giả mặc định `shop1` → năm 2 số
 * + số chi nhánh (`26001`) như trước.
 */
function mockShop(): string {
  const code = db.session.branch.code
  return /^[A-Z0-9]{1,5}$/.test(code) ? code : String(new Date().getFullYear()).slice(-2) + BRANCH.no
}

/** Định dạng `26001BT10000`: mã shop giả + BT + số thứ tự (docs 13 §2). */
function nextSaleCode(): string {
  return `${mockShop()}BT${db.nextSaleNo++}`
}

/**
 * NT-BH-027: website báo số cuối (bán / hoàn) → chỉ NÂNG bộ đếm giả lên sau số đó, không hạ (như module pos kế toán). Số không phải
 * nguyên dương thì bỏ qua (máy thật nhận VALIDATION_ERROR).
 */
export function raiseCodeCounters(lastSale: unknown, lastReturn: unknown): void {
  const n = (v: unknown) => (typeof v === 'string' && v !== '' ? Number(v) : v)
  const s = n(lastSale)
  const r = n(lastReturn)
  if (Number.isInteger(s) && (s as number) >= 1) db.nextSaleNo = Math.max(db.nextSaleNo, (s as number) + 1)
  if (Number.isInteger(r) && (r as number) >= 1) db.nextReturnNo = Math.max(db.nextReturnNo, (r as number) + 1)
}

/** Cấp trước một dải số cho máy (docs 05 §5). */
export function issueSaleCodes(deviceId: string, count: number): string[] {
  const codes = Array.from({ length: count }, nextSaleCode)
  const set = db.issuedCodes.get(deviceId) ?? new Set<string>()
  codes.forEach((c) => set.add(c))
  db.issuedCodes.set(deviceId, set)
  return codes
}

/** Mã phiếu hoàn dạng shop (NT-BH-027, chế độ 'bt' của website): mã shop (năm 2 số + số chi nhánh) + `.B` + 5 số, từ 00001. */
export function nextReturnCode(): string {
  return `${mockShop()}.B${String(db.nextReturnNo++).padStart(5, '0')}`
}

/** Dùng số máy đã giữ nếu hợp lệ, không thì cấp số mới. Trả về [mã đơn, số bù cho máy]. */
export function takeSaleCode(deviceId: string, reserved?: string): [string, string[]] {
  if (reserved && db.issuedCodes.get(deviceId)?.delete(reserved)) {
    return [reserved, issueSaleCodes(deviceId, 1)]
  }
  return [nextSaleCode(), []]
}

/** Rule Contract theo loại CTKM (PHASE-031 · 10 §3), giống bảng của plugin tgs_selling_policy. */
const RULE_CONTRACTS: Record<number, string> = { 1: 'sale.promo.discount@1', 2: 'sale.promo.buy_x_get_y@1', 5: 'sale.promo.discount@1', 10: 'sale.promo.discount@1' }

/**
 * Chương trình mẫu kèm số lượt đã dùng tới lúc này (engine kiểm giới hạn lượt mã giảm giá từ meta) và phong bì
 * Registry giả: số bản trong db.promoVersions (test tăng bản = "phát hành bản mới"), băm giả theo id + bản.
 */
export function currentPromotions(): PromotionPolicy[] {
  return FAKE_PROMOTIONS.map((p) => {
    const u = db.promoUsage.get(p.id)
    const version = db.promoVersions.get(p.id) ?? 1
    const withUsage = u ? { ...p, meta: { ...p.meta, total_used: u.total, customer_uses: u.customers } } : p
    return {
      ...withUsage,
      policyKey: p.code || `SP-${p.id}`,
      policyVersion: version,
      contentHash: `sha256:fake-${p.id}-v${version}`,
      ruleContract: RULE_CONTRACTS[p.type] ?? 'custom@1',
    }
  })
}

/** Ghi một lượt dùng cho từng chương trình áp qua mã (khoá khách theo id engine, như customer_uses của PHP). */
export function recordPromotionUsage(ids: readonly number[], customerId?: string): void {
  for (const id of ids) {
    const u = db.promoUsage.get(id) ?? { total: 0, customers: {} }
    u.total += 1
    if (customerId) {
      const k = String(promoId(customerId))
      u.customers[k] = (u.customers[k] ?? 0) + 1
    }
    db.promoUsage.set(id, u)
  }
}
