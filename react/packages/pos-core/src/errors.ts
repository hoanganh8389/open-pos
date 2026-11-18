// Mã lỗi của hợp đồng API (docs 06 §1). Câu hiển thị nằm ở src/core/messages/vi.ts của client.

export const ERROR_STATUS = {
  VALIDATION_ERROR: 422,
  UNAUTHORIZED: 401,
  FORBIDDEN: 403,
  NOT_FOUND: 404,
  CONFLICT: 409,
  PERIOD_LOCKED: 409,
  OUT_OF_STOCK: 409,
  PRICE_CHANGED: 409,
  TAX_NOT_DECLARED: 422,
  NOT_SELLABLE: 422,
  PROMOTION_INCOMPLETE: 422,
  GIFT_NOT_APPROVED: 409,
  /** Quà dùng mã có gửi thuế khi bật chế độ chặn (tgs_pos_gift_tax_mode = block). details: [{ sku, name, qty }] */
  GIFT_TAX_SKU: 422,
  DUPLICATE_SALE_SUSPECTED: 409,
  BELOW_MIN_TOTAL: 422,
  CASH_INSUFFICIENT: 422,
  SALE_WINDOW_CLOSED: 403,
  RETURN_EXPIRED: 422,
  QR_EXPIRED: 409,
  PAYMENT_MISMATCH: 409,
  APPROVAL_REQUIRED: 403,
  IN_PROGRESS: 409,
  IDEMPOTENCY_MISMATCH: 422,
  SOURCE_A_UNAVAILABLE: 503,
} as const

export type ErrorCode = keyof typeof ERROR_STATUS

export type ApiErrorBody = {
  code: ErrorCode | (string & {})
  message: string
  details?: unknown
}

export function isErrorCode(code: string): code is ErrorCode {
  return code in ERROR_STATUS
}
