import { z } from 'zod'
import { MAX_VND, docCode, nonEmpty, positiveQty, qty, skuString, stockQty, taxRate, vnd } from './rules'

// G1: khuôn tối thiểu của dữ liệu kế toán mà đường bán dùng (hợp đồng openapi/pos.yaml + khuôn `output` của module pos bên
// kế toán, bizcity-open-ketoan modules/pos/api/actions/*). Chỉ ép những trường máy bán đọc để tính tiền / số phiếu / phạm vi;
// trường khác để mở (z.looseObject) — kế toán thêm trường mới không làm máy bán từ chối. Dữ liệu trả cho màn hình vẫn là bản
// gốc (guard.ts không dùng kết quả parse), nên khuôn ở đây không đổi được hành vi của phản hồi hợp lệ.

/** Giới hạn số phần tử: chặn phản hồi phình (DoS bộ nhớ / IndexedDB). Danh mục thật ~7.600 mã. */
export const LIMITS = {
  catalogItems: 100_000,
  searchItems: 2_000,
  unitsPerProduct: 50,
  stockRows: 1_000,
  customers: 2_000,
  orderLines: 1_000,
  codes: 1_000,
  paymentMethods: 200,
  promoRows: 2_000,
} as const

const str = z.string().max(2_000)
/** Số tiền không âm trong trần, cho phép số lẻ (kết quả tính của Core). */
const money = z.number().min(0).max(MAX_VND)

export const saleUnit = z.looseObject({
  unit: nonEmpty(64),
  ratio: positiveQty,
  price: vnd.nullable(),
  isDefault: z.boolean().optional(),
})

export const product = z.looseObject({
  id: str.optional(),
  sku: skuString,
  name: str,
  unitName: str,
  price: vnd,
  taxRate,
  groupCode: str.optional(),
  barcode: str.optional(),
  itemId: str.nullable().optional(),
  parentItemId: str.nullable().optional(),
  variant: z.string().max(32).optional(),
  sendTax: z.boolean().optional(),
  declareTax: z.boolean().optional(),
  units: z.array(saleUnit).max(LIMITS.unitsPerProduct).optional(),
})

export const catalogSnapshot = z.looseObject({
  items: z.array(product).max(LIMITS.catalogItems),
  version: z.string().max(200),
  cursor: z.string().max(200).optional(),
})

export const productList = z.array(product).max(LIMITS.searchItems)

const paymentMethod = z.looseObject({
  code: nonEmpty(64),
  name: str,
  kind: z.string().max(32),
  accountingCode: str.optional(),
  denomination: vnd.optional(),
})

const codeName = z.looseObject({ code: z.string().max(64), name: str })

export const bootstrap = z.looseObject({
  branch: z.looseObject({ code: nonEmpty(64), name: str.optional() }),
  user: z.looseObject({ id: z.string().max(200) }),
  menu: z.array(z.string().max(64)).max(100).optional(),
  paymentMethods: z.array(paymentMethod).max(LIMITS.paymentMethods),
  exportReasons: z.array(codeName).max(200).optional(),
  saleSources: z.array(codeName).max(200).optional(),
  minTotal: vnd,
  returnPolicy: z.looseObject({ days: z.number().int().min(0).max(3_650), crossShop: z.string().max(32) }).optional(),
  openShift: z.looseObject({ id: nonEmpty(200), openedAt: z.string().max(64) }).nullable(),
  requireOpenShift: z.boolean().optional(),
  reservedCodes: z.looseObject({ sale: z.array(docCode).max(LIMITS.codes) }),
  coreVersion: z.string().max(200).optional(),
  catalogVersion: z.string().max(200),
  promotionsVersion: z.string().max(200).optional(),
  loyaltyVersion: z.string().max(200).optional(),
  warehouses: z.looseObject({ sale: z.string().max(64), gift: z.string().max(64).nullable(), giftIssue: z.string().max(500).nullable() }).optional(),
  codeFormat: z.enum(['shop', 'legacy']).optional(),
  giftTaxMode: z.enum(['warn', 'block']).optional(),
  manualPromo: z.boolean().optional(),
  features: z.record(z.string(), z.boolean()).optional(),
  receipt: z.looseObject({ logoUrl: z.string(), website: z.string().max(2_000) }).optional(),
})

export const stockList = z.array(z.looseObject({
  sku: skuString,
  available: stockQty,
  held: stockQty.refine((n) => n >= 0, 'non-negative'),
  total: stockQty.optional(),
  z: stockQty.optional(),
})).max(LIMITS.stockRows)

const customer = z.looseObject({
  id: z.string().max(200),
  name: str,
  phone: z.string().max(32),
  orderCount: z.number().int().min(0).optional(),
})
export const customerList = z.array(customer).max(LIMITS.customers)
export const customerOrNull = customer.nullable()
export const customerCheck = z.looseObject({ status: z.enum(['exists', 'new']), customer: customer.nullable(), message: str }).nullable()

export const sequenceReservation = z.looseObject({
  kind: z.enum(['sale', 'return']),
  codes: z.array(docCode).max(LIMITS.codes),
  expiresAt: z.string().max(64).refine((s) => !Number.isNaN(Date.parse(s)), 'date'),
})

const orderLine = z.looseObject({
  sku: skuString,
  qty: qty.optional(),
  unitQty: qty.optional(),
  unitRatio: positiveQty.optional(),
  unitPrice: vnd.optional(),
  taxRate: taxRate.optional(),
  amount: vnd,
  taxAmount: vnd,
  promoDiscount: vnd.optional(),
})

export const order = z.looseObject({
  id: nonEmpty(64),
  code: docCode,
  status: z.string().max(32),
  lines: z.array(orderLine).max(LIMITS.orderLines),
  zBill: z.looseObject({ code: docCode, lines: z.array(orderLine).max(LIMITS.orderLines) }).optional(),
  subtotal: vnd,
  taxTotal: vnd,
  total: vnd,
  branch: z.looseObject({ code: z.string().max(64) }).optional(),
  debt: z.looseObject({ amount: vnd }).optional(),
  qr: z.looseObject({ amount: vnd }).optional(),
  returnedAmount: vnd.optional(),
})

export const createOrderResult = z.looseObject({
  order,
  nextReservedCodes: z.array(docCode).max(LIMITS.codes),
  einvoiceReview: z.looseObject({ required: z.boolean() }).optional(),
})

export const returnOrder = z.looseObject({
  id: nonEmpty(64),
  code: docCode,
  orderId: z.string().max(64),
  refundTotal: vnd,
  lines: z.array(z.looseObject({ sku: skuString, qty: qty, refund: vnd })).max(LIMITS.orderLines),
})

export const exchangeResult = z.looseObject({ return: returnOrder, order: createOrderResult })

export const shiftRef = z.looseObject({ id: nonEmpty(200), openedAt: z.string().max(64) })
export const shiftSummary = z.looseObject({ id: nonEmpty(200) }).nullable()
export const shiftReport = z.looseObject({})

const policyRef = z.looseObject({ key: nonEmpty(200) })
export const coreEvaluate = z.looseObject({
  applied: z.array(z.looseObject({ policyRef })).max(LIMITS.promoRows),
  skipped: z.array(z.looseObject({ key: z.string().max(200) })).max(LIMITS.promoRows),
  policyRefs: z.array(policyRef).max(LIMITS.promoRows),
  gifts: z.array(z.looseObject({ sku: skuString, qty: positiveQty, policyRef })).max(LIMITS.promoRows),
  // Tiền giảm của Core: không âm, trong trần; không ép số nguyên (luật % của Core có thể ra số lẻ — máy bán cộng rồi làm tròn ở pos-core).
  discounts: z.array(z.looseObject({ lineKey: nonEmpty(200), sku: skuString, qty: qty, amount: money, policyRef })).max(LIMITS.promoRows),
  capped: z.array(z.looseObject({ lineKey: z.string().max(200), before: money, after: money })).max(LIMITS.promoRows).optional(),
})

const remaining = z.looseObject({ remaining: z.number().min(0).nullable() })
export const promoLimits = z.looseObject({
  items: z.array(z.looseObject({ policyKey: z.string().max(200), gift: remaining.optional(), discountQty: remaining.optional() })).max(LIMITS.promoRows).optional(),
})
export const promoQuota = z.looseObject({ items: z.array(z.looseObject({})).max(LIMITS.promoRows) })

const voucherMoney = {
  discountType: z.string().max(32),
  discountValue: z.number().min(0).max(10_000_000_000),
  maxDiscount: money.nullable().optional(),
  minOrderAmount: money.nullable().optional(),
}
export const loyaltyVoucher = z.looseObject({ code: nonEmpty(64), ...voucherMoney })
export const customerLoyalty = z.looseObject({
  customerId: z.string().max(200),
  balance: z.number().min(-1e9).max(1e9),
  available: z.number().min(-1e9).max(1e9),
  vouchers: z.array(z.looseObject({ code: nonEmpty(64), ...voucherMoney })).max(1_000).optional(),
})
export const loyaltyProgram = z.looseObject({
  version: z.string().max(200),
  settings: z.looseObject({ minRedeemPoints: z.number().min(0).max(1e9).optional() }),
  tiers: z.array(z.looseObject({ multiplier: z.number().min(0).max(100).optional() })).max(200),
})
export const shopVouchers = z.array(z.looseObject({ code: nonEmpty(64) })).max(1_000)

export type ProductShape = z.infer<typeof product>
export type OrderShape = z.infer<typeof order>
export type CreateOrderShape = z.infer<typeof createOrderResult>
