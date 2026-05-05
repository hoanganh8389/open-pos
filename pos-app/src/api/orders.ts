import { z } from 'zod';
import { ajaxPost } from '@/lib/ajax';
import { zArrayOrEmpty, zBool, zInt, zNum, zStr } from './_zod';

/* ----------------------------------------------------------------------------
 * Cart item shapes (input to save_order / check_promotions)
 * ------------------------------------------------------------------------- */

export interface SaveOrderLine {
  product_id: number;
  qty: number;
  price: number;
  tax?: number;
  lot_barcode?: string;
  sku?: string;
}

export interface SaveOrderProduct {
  product_id: number;
  quantity: number;
  price: number;
  tax?: number;
  lot_barcodes?: string[];
}

export interface SaveOrderInput {
  items: SaveOrderLine[];
  products: SaveOrderProduct[];
  total: number;
  payment_method: string;
  cash?: number;
  change?: number;
  receipt_no: string;
  customer_id?: string;
  customer_phone?: string;
  customer_name?: string;
  customer_email?: string;
  customer_address?: string;
  tgs_person_id?: number;
  discount: number;
  discount_type: 'amount' | 'percent';
  applied_promotions?: Array<{ id: string; name: string; calculated_result: unknown }>;
  gift_products?: Array<{ productId: number; quantity: number; promoId?: string; promoName?: string }>;
  gift_product_lots?: Record<string, Array<{ barcode: string }>>;
  points_used?: number;
  selected_rewards?: unknown[];
  split_payments?: Array<{ method: string; amount: number; label?: string }>;
}

const SaveOrderResp = z.object({
  order_id: zInt,
  sale_code: zStr,
  wc_order_id: zInt.optional().default(0),
  qr_url: zStr.optional().default(''),
  qr_type: zStr.optional().default(''),
  gateway_info: z.unknown().optional(),
  applied_promotions: zArrayOrEmpty(z.unknown()).optional().default([]),
  gift_products: zArrayOrEmpty(z.unknown()).optional().default([]),
  selected_rewards: zArrayOrEmpty(z.unknown()).optional().default([]),
  points_used: zNum.optional().default(0),
  issued_vouchers: zArrayOrEmpty(z.unknown()).optional().default([]),
  requires_qr_payment: zBool.optional().default(false),
  message: zStr.optional().default(''),
  payment_method: zStr,
  payment_method_label: zStr.optional().default(''),
  payment_receipts: zArrayOrEmpty(z.unknown()).optional().default([]),
  pending_payment_receipts: zArrayOrEmpty(z.unknown()).optional().default([]),
  is_split_payment: zNum.optional().default(0),
  payment_sync_status: zStr.optional().default('paid'),
  points_redeemed: zNum.optional(),
  points_earned: zNum.optional(),
  loyalty_points_before: zNum.optional(),
  loyalty_points_after: zNum.optional(),
  loyalty_tier: zStr.optional(),
  loyalty_warnings: zArrayOrEmpty(z.string()).optional(),
  consumed_vouchers: zArrayOrEmpty(z.unknown()).optional().default([]),
});
export type SaveOrderResult = z.infer<typeof SaveOrderResp>;

/** Uses legacy `tmd_pos_nonce`. */
export async function saveOrder(input: SaveOrderInput): Promise<SaveOrderResult> {
  const data = await ajaxPost('tgs_pos_save_order', input as unknown as Record<string, unknown>, {
    legacy: true,
  });
  return SaveOrderResp.parse(data);
}

/* ----------------------------------------------------------------------------
 * check_promotions  (legacy nonce)
 * ------------------------------------------------------------------------- */

export interface CheckPromotionsCartItem {
  qty?: number;
  quantity?: number;
  price: number;
  sku?: string;
  product_sku?: string;
  tgsProductId?: number;
  productId?: number;
  categoryId?: number;
  lotBarcodes?: string[];
}

const PromotionSchema = z.object({
  id: zStr,
  name: zStr,
  type: zStr.optional().default(''),
  priority: zNum.optional().default(0),
  calculated_result: z.object({
    discount_amount: zNum.optional(),
    points_earned: zNum.optional(),
    multiplier: zNum.optional(),
    point_type: zStr.optional(),
    details: zStr.optional(),
  }).passthrough().optional().default({}),
});
export type Promotion = z.infer<typeof PromotionSchema>;

const CheckPromotionsResp = z.union([
  z.object({ promotions: zArrayOrEmpty(PromotionSchema) }),
  z.object({ rewards_data: zArrayOrEmpty(z.unknown()) }),
]);

export async function checkPromotions(args: {
  cartItems: CheckPromotionsCartItem[];
  cartTotal: number;
  extraDiscountTotal: number;
  customerId: number;
  includeRewards?: boolean;
}): Promise<{ promotions: Promotion[]; rewards: unknown[] }> {
  const data = await ajaxPost(
    'tgs_pos_check_promotions',
    {
      cart_items: args.cartItems,
      cart_total: args.cartTotal,
      extra_discount_total: args.extraDiscountTotal,
      customer_id: args.customerId,
      include_rewards: args.includeRewards ? 'true' : 'false',
    },
    { legacy: true },
  );
  const parsed = CheckPromotionsResp.parse(data);
  if ('rewards_data' in parsed) return { promotions: [], rewards: parsed.rewards_data };
  return { promotions: parsed.promotions, rewards: [] };
}

/* ----------------------------------------------------------------------------
 * apply_coupon  (legacy nonce)
 * ------------------------------------------------------------------------- */

const ApplyCouponResp = z.object({
  promotion: z.unknown().optional(),
  message: zStr,
});

export async function applyCoupon(args: {
  couponCode: string;
  cartTotal: number;
  cartItems: CheckPromotionsCartItem[];
  customerId: number;
}): Promise<{ promotion: unknown; message: string }> {
  const data = await ajaxPost(
    'tgs_pos_apply_coupon',
    {
      coupon_code: args.couponCode,
      cart_total: args.cartTotal,
      cart_items: args.cartItems,
      customer_id: args.customerId,
    },
    { legacy: true },
  );
  const parsed = ApplyCouponResp.parse(data);
  return { promotion: parsed.promotion, message: parsed.message };
}

/* ----------------------------------------------------------------------------
 * payment gateways + status
 * ------------------------------------------------------------------------- */

const PaymentGatewaySchema = z.object({
  id: zStr,
  bank_id: zStr.optional().default(''),
  title: zStr,
  name: zStr.optional().default(''),
  icon: zStr.optional().default(''),
});
export type PaymentGateway = z.infer<typeof PaymentGatewaySchema>;

export async function getPaymentGateways(): Promise<PaymentGateway[]> {
  const data = await ajaxPost('tgs_pos_get_payment_gateways', {}, { legacy: true });
  return zArrayOrEmpty(PaymentGatewaySchema).parse(data);
}

const PaymentStatusResp = z.object({
  status: zStr,
  is_paid: zBool,
  auto_paid: zBool.optional().default(false),
  manual_confirmed: zBool.optional().default(false),
  payment_synced: zBool.optional().default(false),
  order_id: zInt.optional(),
  sale_code: zStr.optional(),
  payment_method: zStr.optional(),
  payment_method_label: zStr.optional(),
  payment_receipts: zArrayOrEmpty(z.unknown()).optional().default([]),
  pending_payment_receipts: zArrayOrEmpty(z.unknown()).optional().default([]),
  is_split_payment: zNum.optional(),
  payment_sync_status: zStr.optional(),
});
export type PaymentStatus = z.infer<typeof PaymentStatusResp>;

export async function checkPaymentStatus(args: {
  wcOrderId: number;
  saleLedgerId?: number;
  forceCommit?: boolean;
}): Promise<PaymentStatus> {
  const data = await ajaxPost(
    'tgs_pos_check_payment_status',
    {
      wc_order_id: args.wcOrderId,
      sale_ledger_id: args.saleLedgerId,
      force_commit: args.forceCommit ? 1 : 0,
    },
    { legacy: true },
  );
  return PaymentStatusResp.parse(data);
}

/* ----------------------------------------------------------------------------
 * settings
 * ------------------------------------------------------------------------- */

export async function getSelectedCategories(): Promise<string[]> {
  const data = await ajaxPost('tgs_pos_get_selected_categories');
  return zArrayOrEmpty(z.string()).parse(data);
}

export async function saveThemeColor(themeColor: string): Promise<{ message: string; theme_color: string }> {
  const data = await ajaxPost(
    'tgs_pos_save_theme_color',
    { theme_color: themeColor },
    { nonceField: 'tgs_nonce' },
  );
  return z
    .object({ message: zStr, theme_color: zStr })
    .parse(data);
}

/* ----------------------------------------------------------------------------
 * list_orders  (legacy nonce)
 * ------------------------------------------------------------------------- */

const OrderRowSchema = z.object({
  id: zInt,
  code: zStr,
  status: zStr,
  total: zNum,
  item_count: zInt,
  created_at: zStr,
  updated_at: zStr.optional().default(''),
  printed: zInt,
  customer_name: zStr,
  customer_phone: zStr.optional().default(''),
  user_login: zStr.optional().default(''),
  customer_type: zStr.optional().default('guest'),
  cashier_name: zStr.optional().default(''),
  payment_method: zStr.optional().default('cash'),
  payment_method_label: zStr.optional().default(''),
  discount: zNum.optional().default(0),
  points_used: zNum.optional().default(0),
  loyalty_points_earned: zNum.optional().default(0),
  has_promotions: zInt.optional().default(0),
  promotions_count: zInt.optional().default(0),
  promotion_names: zArrayOrEmpty(z.string()).optional().default([]),
  has_gifts: zInt.optional().default(0),
  gift_count: zInt.optional().default(0),
  is_split_payment: zInt.optional().default(0),
});
export type OrderRow = z.infer<typeof OrderRowSchema>;

const ListOrdersResp = z.object({
  items: zArrayOrEmpty(OrderRowSchema),
  summary: z
    .object({
      total_orders: zInt.optional().default(0),
      total_revenue: zNum.optional().default(0),
      average_order_value: zNum.optional().default(0),
      unprinted_orders: zInt.optional().default(0),
    })
    .passthrough(),
  pagination: z.object({
    page: zInt,
    per_page: zInt,
    total_items: zInt,
    total_pages: zInt,
    has_prev: zBool.optional().default(false),
    has_next: zBool.optional().default(false),
  }),
  filter_options: z.unknown().optional(),
});
export type ListOrdersResult = z.infer<typeof ListOrdersResp>;

export interface ListOrdersInput {
  page?: number;
  per_page?: number;
  search?: string;
  printed?: 'all' | 'printed' | 'unprinted';
  status?: string;
  date_filter?: 'all' | 'today' | 'yesterday' | '7days' | 'month';
  amount_filter?: 'all' | 'under_200' | '200_500' | '500_1000' | 'above_1000';
  payment_filter?: 'all' | 'cash' | 'transfer' | 'qr' | 'card' | 'split';
  promotion_filter?: 'all' | 'with_promo' | 'without_promo' | 'with_points' | 'with_gifts';
  customer_filter?: 'all' | '__guest__' | '__member__';
  sort?: 'newest' | 'oldest' | 'amount_desc' | 'amount_asc';
}

export async function listOrders(input: ListOrdersInput = {}): Promise<ListOrdersResult> {
  const data = await ajaxPost(
    'tgs_pos_list_orders',
    input as unknown as Record<string, unknown>,
    { legacy: true },
  );
  return ListOrdersResp.parse(data);
}

/* ----------------------------------------------------------------------------
 * get_order_detail  (legacy nonce)
 * Returns full info for one order — used by detail/reprint modal.
 * ------------------------------------------------------------------------- */

const OrderDetailLotSchema = z.object({
  barcode: zStr.optional().default(''),
  lot_code: zStr.optional().default(''),
  exp_date: zStr.nullable().optional(),
  mfg_date: zStr.nullable().optional(),
});
export type OrderDetailLot = z.infer<typeof OrderDetailLotSchema>;

const OrderDetailItemSchema = z.object({
  name: zStr,
  qty: zInt,
  price: zNum,
  price_before_tax: zNum.optional().default(0),
  tax: zNum.optional().default(0),
  barcode_main: zStr.optional().default(''),
  lot_barcodes: zArrayOrEmpty(z.string()).optional().default([]),
  lot_details: zArrayOrEmpty(OrderDetailLotSchema).optional().default([]),
  sku: zStr.optional().default(''),
  unit: zStr.optional().default(''),
});
export type OrderDetailItem = z.infer<typeof OrderDetailItemSchema>;

const OrderDetailGiftSchema = z.object({
  productName: zStr,
  productId: zInt.optional().default(0),
  quantity: zInt.optional().default(1),
  lotDetails: zArrayOrEmpty(OrderDetailLotSchema).optional().default([]),
  note: zStr.optional().default(''),
});
export type OrderDetailGift = z.infer<typeof OrderDetailGiftSchema>;

const OrderDetailResp = z.object({
  id: zInt,
  code: zStr,
  customer_name: zStr.optional().default('Khách lẻ'),
  customer_phone: zStr.optional().default(''),
  user_login: zStr.optional().default(''),
  total: zNum,
  discount: zNum.optional().default(0),
  created_at: zStr.optional().default(''),
  items: zArrayOrEmpty(OrderDetailItemSchema),
  gift_products: zArrayOrEmpty(OrderDetailGiftSchema).optional().default([]),
  applied_promotions: zArrayOrEmpty(z.unknown()).optional().default([]),
  loyalty_points_earned: zNum.optional().default(0),
  points_used: zNum.optional().default(0),
  selected_rewards: zArrayOrEmpty(z.unknown()).optional().default([]),
  issued_vouchers: zArrayOrEmpty(z.unknown()).optional().default([]),
  loyalty_points_after: zNum.optional().default(0),
  cashier_name: zStr.optional().default(''),
  payment_method: zStr.optional().default('cash'),
  payment_method_label: zStr.optional().default(''),
  payment_receipts: zArrayOrEmpty(z.unknown()).optional().default([]),
  sale_ledger_id: zInt.optional().default(0),
});
export type OrderDetail = z.infer<typeof OrderDetailResp>;

export async function getOrderDetail(orderId: number): Promise<OrderDetail> {
  const data = await ajaxPost(
    'tgs_pos_get_order_detail',
    { order_id: orderId },
    { legacy: true },
  );
  return OrderDetailResp.parse(data);
}
