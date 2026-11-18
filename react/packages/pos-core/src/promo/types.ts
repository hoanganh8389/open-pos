// Kiểu dữ liệu của engine khuyến mãi (port TGS_Selling_Policy_Engine, tgs_selling_policy/includes/
// class-selling-policy-engine.php). Định nghĩa chương trình lấy nguyên từ bảng wp_global_selling_policy (API
// tgs_selling_policy nhánh react); kết quả giữ ĐÚNG khuôn `calculated_result` của PHP (snake_case) để đối chiếu
// từng trường với engine cũ và để màn khuyến mãi dùng lại được logic chọn quà của POS cũ.

/** Một chương trình (một dòng wp_global_selling_policy, các cột JSON đã giải mã). */
export type PromoPolicy = {
  id: number
  title: string
  code: string
  /** 1 giá cố định · 2 mua X tặng Y · 4 giá theo lô · 5 giảm % · 7 VIP (cũ) · 10 voucher · 12 tuỳ chỉnh · 13 combo nhóm · 14 quà theo tổng đơn · 15 mua đủ tặng món rẻ nhất */
  type: number
  priority: number
  status: number
  isDeleted?: boolean
  autoApply: boolean
  /** Unix giây; null = không giới hạn. */
  startDate: number | null
  endDate: number | null
  applyToBlogIds: number[]
  applyToBatchIds: number[]
  productSkus: string[]
  rules: PromoRule[]
  meta: PromoMeta
  /** Phong bì Registry (PHASE-031): khoá, số bản, băm của bản đang hiệu lực; Rule Contract của loại. */
  policyKey?: string
  policyVersion?: number | null
  contentHash?: string | null
  ruleContract?: string
}

/** Luật thô như admin lưu (nhiều định dạng cũ / mới cùng tồn tại); engine đọc phòng thủ như PHP. */
export type PromoRule = Record<string, unknown>

export type PromoMeta = {
  stacking?: { allow_with_other_policies?: unknown }
  schedule?: { weekdays_enabled?: unknown; weekdays?: unknown[]; time_range_enabled?: unknown; time_start?: unknown; time_end?: unknown }
  conditions?: { min_order_total?: unknown; order_types?: { retail?: unknown; wholesale?: unknown; so?: unknown } }
  customer_scope?: { birthday_mode?: unknown }
  scope?: { mode?: unknown; hcl_id?: unknown; selected_skus?: unknown[]; lock_to_selected_skus?: unknown }
  gift_combination?: { mode?: unknown; pool_key?: unknown }
  [key: string]: unknown
}

/** Một dòng giỏ đưa vào engine. */
export type PromoCartItem = {
  /** Khoá dòng giỏ (cartKey của POS cũ). */
  key: string
  productId: number
  sku: string
  name: string
  /** Giá trọn 1 ĐVT bán (gồm thuế). */
  price: number
  /** Số lượng theo ĐVT bán. */
  saleQty: number
  unitName: string
  unitRatio: number
  lotBarcodes?: string[]
  lotDetails?: { barcode: string; expDate?: string }[]
  /** HSD của cả dòng (hàng không theo lô). */
  hsd?: string
  /** Dòng quà / dòng bóng của khuyến mãi: không tính vào điều kiện mua. */
  isGiftShadow?: boolean
}

/** Một ĐVT của mã trong bảng giá chi nhánh (TGS_Selling_Policy_Price_Units::configs_for_skus). */
export type PromoUnitConfig = { unit: string; ratio: number; isDefault: boolean; unitPrice: number; hasPrice: boolean }

export type PromoProduct = { id: number; sku: string; name: string; parentSku: string; isTracking: boolean; hasHsdChildren: boolean; stockQty: number }

/** Dữ liệu engine cần hỏi thêm (bản cũ đọc thẳng DB WP). */
export type PromoLookups = {
  productById: (id: number) => PromoProduct | undefined
  productBySku: (sku: string) => PromoProduct | undefined
  /** ĐVT của mã theo bảng giá chi nhánh, đúng thứ tự bảng giá trả về; [] = mã chưa khai ĐVT. */
  units: (sku: string) => PromoUnitConfig[]
  /** Mã lô → batch_id. */
  lotBatch: (barcode: string) => number | undefined
  /** Nhóm hàng (HCL) → danh sách SKU, gồm cả nhóm con. */
  hclSkus: (hclId: number) => string[]
}

export type PromoCustomer = { id: number; birthday?: string | null; memberLevel?: string | null }

export type PromoContext = {
  storeId: number
  /** Giờ của shop: thứ ISO (1 = thứ Hai … 7 = Chủ nhật), 'HH:MM', 'YYYY-MM-DD'. */
  now: { weekday: number; time: string; date: string; unix: number }
  cartTotal: number
  orderType?: string
  customer?: PromoCustomer
  items: PromoCartItem[]
}

export type PromotionResult = {
  id: number
  name: string
  code: string
  type: string
  priority: number
  allow_with_other_policies: boolean
  rule_summary: string
  rule_badges: { text: string; class: string }[]
  calculated_result: Record<string, unknown>
}
