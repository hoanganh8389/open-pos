// Kiểu dữ liệu của hợp đồng docs 06. Viết tay cho các endpoint đã có fake;
// sẽ thay bằng schema.d.ts sinh từ openapi/pos.yaml (docs 07 §2, 13 §5).
import type { ApiErrorBody, Vnd } from '@tgs/pos-core'

export type PageMeta = { page: number; pageSize: number; total: number; sums?: Record<string, number> }

export type ApiEnvelope<T> = { ok: true; data: T; meta?: PageMeta } | { ok: false; error: ApiErrorBody }

// §2.1 Phiên, khởi động

export type SessionUser = { id: string; name: string; roles: string[] }
export type BranchRef = { code: string; name: string }

export type AuthTokens = {
  accessToken: string
  refreshToken: string
  user: SessionUser
  branches: BranchRef[]
}

export type CodeName = { code: string; name: string }

export type Bootstrap = {
  branch: BranchRef & { taxCode?: string; address?: string }
  user: SessionUser
  menu: string[]
  paymentMethods: CodeName[]
  exportReasons: CodeName[]
  saleSources: CodeName[]
  minTotal: Vnd
  openShift: { id: string; openedAt: string } | null
  reservedCodes: { sale: string[] }
  coreVersion: string
  catalogVersion: string
  promotionsVersion: string
}

export type SequenceReservation = { kind: 'sale' | 'return'; codes: string[]; expiresAt: string }

// §2.2 Danh mục, tồn Ⓐ

export type Product = {
  id: string
  sku: string
  name: string
  unitName: string
  /** Giá bán chưa thuế. */
  price: Vnd
  /** Thuế suất GTGT %, 0 = KCT / 0%, null = chưa khai thuế (không bán được: TAX_NOT_DECLARED). */
  taxRate: number | null
  groupCode: string
  barcode: string
  isGift: boolean
}

export type CatalogSnapshot = { items: Product[]; version: string; cursor: string }

export type StockLevel = { sku: string; available: number; held: number }

// §2.5 Đơn bán, §3 OrderDraft (phần fake đang hỗ trợ)

export type ManualDiscount = { kind: 'amount'; value: Vnd } | { kind: 'percent'; value: number }

export type OrderLineDraft = {
  lineId: string
  productId: string
  sku: string
  unitName: string
  unitQty: number
  clientUnitPrice: Vnd
  manualDiscount?: ManualDiscount
  note?: string
}

export type PaymentDraft =
  | { mode: 'cash'; cashGiven: Vnd }
  | { mode: 'qr' }
  | { mode: 'split'; parts: { method: string; amount: Vnd; voucherCount?: number }[] }
  | { mode: 'credit' }

export type OrderDraft = {
  id: string
  reservedCode?: string
  businessDate: string
  shiftId: string
  exportReasonCode: string
  saleSource?: string
  customer: { partnerId: string } | { retail: true } | { phone: string; name: string }
  lines: OrderLineDraft[]
  promotionSelections: unknown[]
  payment: PaymentDraft
  note?: string
  /** Tổng khách phải trả (gồm thuế) client đã tính; server so lệch → PRICE_CHANGED. */
  clientTotal: Vnd
  coreVersion: string
  promotionsVersion: string
  offlineCreatedAt?: string
}

export type OrderStatus = 'completed' | 'awaiting_payment' | 'cancelled'

/** amount: tiền hàng chưa thuế sau giảm giá; taxAmount: tiền thuế của dòng. */
export type OrderLine = OrderLineDraft & { name: string; unitPrice: Vnd; taxRate: number; amount: Vnd; taxAmount: Vnd }

export type Order = {
  id: string
  code: string
  status: OrderStatus
  businessDate: string
  createdAt: string
  lines: OrderLine[]
  subtotal: Vnd
  taxTotal: Vnd
  /** Khách phải trả, đã gồm thuế. */
  total: Vnd
  payment: PaymentDraft & { change?: Vnd }
  flags: { oversold: boolean; promoMismatch: boolean }
  mirror: { status: 'pending' | 'done' | 'failed' }
}

export type CreateOrderResult = {
  order: Order
  nextReservedCodes: string[]
  einvoiceReview: { required: boolean; lines: unknown[]; warnings: string[] }
}
