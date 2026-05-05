import { z } from 'zod';
import { ajaxPost } from '@/lib/ajax';
import { zArrayOrEmpty, zBool, zInt, zNullableStr, zNum, zStr } from './_zod';

/* ----------------------------------------------------------------------------
 * Shared product fields. Used by search_products / get_products_by_category /
 * get_product_info. PHP returns numeric strings, so we coerce.
 * ------------------------------------------------------------------------- */

export const ProductLiteSchema = z.object({
  id: zInt,
  tgs_product_id: zInt,
  name: zStr,
  price: zNum,
  price_before_tax: zNum.optional().default(0),
  tax: zNum.optional().default(0),
  image: zStr.optional().default(''),
  barcode_main: zStr.optional().default(''),
  sku: zStr.optional().default(''),
  is_tracking: zBool,
  stock_qty: zNum.optional().default(0),
  has_children_hsd: zBool.optional().default(false),
  is_under_24m: zNum.optional().default(0),
  category_path: zStr.optional().default(''),
});
export type ProductLite = z.infer<typeof ProductLiteSchema>;

/* ----------------------------------------------------------------------------
 * search_products
 * ------------------------------------------------------------------------- */

const SearchProductsResp = z.object({
  products: zArrayOrEmpty(ProductLiteSchema),
});

export async function searchProducts(query: string): Promise<ProductLite[]> {
  const data = await ajaxPost('tgs_pos_search_products', { query });
  return SearchProductsResp.parse(data).products;
}

/* ----------------------------------------------------------------------------
 * get_categories  (recursive tree)
 * ------------------------------------------------------------------------- */

export interface CategoryNode {
  id: number;
  code: string;
  path: string;
  is_virtual: boolean;
  has_children: boolean;
  children: CategoryNode[];
  has_products_in_subtree: boolean;
  product_count: number;
  total_product_count: number;
  name?: string;
}

const CategoryNodeSchema: z.ZodType<CategoryNode, z.ZodTypeDef, unknown> = z.lazy(() =>
  z.object({
    id: zInt,
    code: zStr,
    path: zStr,
    is_virtual: zBool,
    has_children: zBool,
    children: zArrayOrEmpty(CategoryNodeSchema),
    has_products_in_subtree: zBool,
    product_count: zNum,
    total_product_count: zNum,
    name: zStr.optional(),
  }),
);

export async function getCategories(): Promise<CategoryNode[]> {
  const data = await ajaxPost('tgs_pos_get_categories');
  return zArrayOrEmpty(CategoryNodeSchema).parse(data);
}

/* ----------------------------------------------------------------------------
 * get_products_by_category
 * ------------------------------------------------------------------------- */

export type ProductFilter = 'strategic' | 'under_24m' | 'all' | 'best_selling';

export async function getProductsByCategory(args: {
  categoryPath?: string;
  catId?: number;
  filter?: ProductFilter;
}): Promise<ProductLite[]> {
  const data = await ajaxPost('tgs_pos_get_products_by_category', {
    category_path: args.categoryPath ?? '',
    cat_id: args.catId,
    product_filter: args.filter ?? 'all',
  });
  return zArrayOrEmpty(ProductLiteSchema).parse(data);
}

/* ----------------------------------------------------------------------------
 * get_product_info  (single)
 * ------------------------------------------------------------------------- */

const ProductInfoSchema = z.object({
  tgs_product_id: zInt,
  product_name: zStr,
  barcode_main: zStr.optional().default(''),
  sku: zStr.optional().default(''),
  is_tracking: zBool,
  price: zNum,
  tax: zNum.optional().default(0),
  image: zStr.optional().default(''),
  is_under_24m: zNum.optional().default(0),
});
export type ProductInfo = z.infer<typeof ProductInfoSchema>;

export async function getProductInfo(productId: number): Promise<ProductInfo> {
  const data = await ajaxPost('tgs_pos_get_product_info', { product_id: productId });
  return ProductInfoSchema.parse(data);
}

/* ----------------------------------------------------------------------------
 * search_by_lot_barcode
 * ------------------------------------------------------------------------- */

export const LotBarcodeResultSchema = z.object({
  tgs_product_id: zInt,
  product_name: zStr,
  sku: zStr,
  barcode_main: zStr.optional().default(''),
  lot_barcode: zNullableStr.optional().default(''),
  lot_code: zStr.optional().default(''),
  is_tracking: zBool,
  is_hsd_child: zBool.optional().default(false),
  price: zNum,
  price_before_tax: zNum.optional().default(0),
  tax: zNum.optional().default(0),
  image: zStr.optional().default(''),
  stock_qty: zNum.optional().default(0),
  mfg_date: zNullableStr.optional().default(''),
  exp_date: zNullableStr.optional().default(''),
  days_remaining: zNum.nullable().optional(),
  is_under_24m: zNum.optional().default(0),
  parent_sku: zStr.optional().default(''),
  parent_product_id: zInt.optional().default(0),
  hsd: zStr.optional().default(''),
  hsd_display: zStr.optional().default(''),
  special_barcode: zStr.optional().default(''),
});
export type LotBarcodeResult = z.infer<typeof LotBarcodeResultSchema>;

export async function searchByLotBarcode(barcode: string): Promise<LotBarcodeResult> {
  const data = await ajaxPost('tgs_pos_search_by_lot_barcode', { barcode });
  return LotBarcodeResultSchema.parse(data);
}

/* ----------------------------------------------------------------------------
 * get_product_lots
 * ------------------------------------------------------------------------- */

const LotSchema = z.object({
  lot_id: zInt,
  barcode: zStr,
  lot_code: zStr,
  mfg_date: zStr.optional().default(''),
  exp_date: zStr.optional().default(''),
  days_remaining: zNum.nullable().optional(),
  is_active: zBool.optional().default(true),
});
export type ProductLot = z.infer<typeof LotSchema>;

const ProductLotsResp = z.object({
  is_tracking: zBool,
  lots: zArrayOrEmpty(LotSchema).optional().default([]),
  max_quantity: zNum.optional(),
  total: zNum.optional().default(0),
  requested_quantity: zNum.optional().default(0),
});
export type ProductLotsResponse = z.infer<typeof ProductLotsResp>;

export async function getProductLots(args: {
  productId: number;
  quantity: number;
  lotCode?: string;
  expDate?: string;
  search?: string;
}): Promise<ProductLotsResponse> {
  const data = await ajaxPost('tgs_pos_get_product_lots', {
    product_id: args.productId,
    quantity: args.quantity,
    lot_code: args.lotCode,
    exp_date: args.expDate,
    search: args.search,
  });
  return ProductLotsResp.parse(data);
}

/* ----------------------------------------------------------------------------
 * get_hsd_children
 * ------------------------------------------------------------------------- */

const HsdChildSchema = z.object({
  id: zInt,
  tgs_product_id: zInt,
  name: zStr,
  display_name: zStr.optional().default(''),
  sku: zStr,
  barcode_main: zStr.optional().default(''),
  special_barcode: zStr.optional().default(''),
  price: zNum,
  price_before_tax: zNum.optional().default(0),
  tax: zNum.optional().default(0),
  image: zStr.optional().default(''),
  stock_qty: zNum.optional().default(0),
  hsd: zStr.optional().default(''),
  hsd_display: zStr.optional().default(''),
  hsd_short: zStr.optional().default(''),
  days_remaining: zNum.nullable().optional(),
  is_under_24m: zNum.optional().default(0),
  parent_sku: zStr.optional().default(''),
});
export type HsdChild = z.infer<typeof HsdChildSchema>;

const HsdChildrenResp = z.object({
  children: zArrayOrEmpty(HsdChildSchema).optional().default([]),
});

export async function getHsdChildren(productId: number): Promise<HsdChild[]> {
  const data = await ajaxPost('tgs_pos_get_hsd_children', { product_id: productId });
  return HsdChildrenResp.parse(data).children;
}

/* ----------------------------------------------------------------------------
 * get_expiring_lots
 * ------------------------------------------------------------------------- */

export const ExpiringLevelSchema = z.enum(['expired', 'critical', 'warning', 'safe']);
export type ExpiringLevel = z.infer<typeof ExpiringLevelSchema>;

export const ExpiringBucketSchema = z.enum(['all', 'expired', 'critical', 'warning', 'safe']);
export type ExpiringBucket = z.infer<typeof ExpiringBucketSchema>;

export const ExpiringLotSchema = z.object({
  lot_id: zInt,
  barcode: zStr,
  lot_code: zStr,
  mfg_date: zStr,
  exp_date: zStr,
  exp_date_iso: zStr.nullable().optional().default(''),
  days_remaining: zInt.nullable().optional().default(null),
  level: ExpiringLevelSchema,
  product_id: zInt,
  product_name: zStr,
  product_sku: zStr,
  barcode_main: zStr,
  thumbnail: zStr,
});
export type ExpiringLot = z.infer<typeof ExpiringLotSchema>;

const ExpiringLotsResp = z.object({
  items: zArrayOrEmpty(ExpiringLotSchema),
  total: zInt,
  stats: z.object({
    expired: zInt.optional().default(0),
    critical: zInt.optional().default(0),
    warning: zInt.optional().default(0),
    safe: zInt.optional().default(0),
  }),
  days_threshold: zInt.optional().default(30),
  bucket: ExpiringBucketSchema.optional().default('all'),
});

export interface ExpiringLotsInput {
  days?: number;
  bucket?: ExpiringBucket;
  search?: string;
  limit?: number;
}

export async function getExpiringLots(input: ExpiringLotsInput = {}) {
  const data = await ajaxPost('tgs_pos_get_expiring_lots', {
    days: input.days ?? 30,
    bucket: input.bucket ?? 'all',
    search: input.search ?? '',
    limit: input.limit ?? 200,
  });
  return ExpiringLotsResp.parse(data);
}
