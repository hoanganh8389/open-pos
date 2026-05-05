import { create } from 'zustand';
import { persist, createJSONStorage } from 'zustand/middleware';
import type { ProductLite, HsdChild, LotBarcodeResult } from '@/api/products';
import type { Customer } from '@/api/customers';

/**
 * Cart line. Three flavours:
 *  - non-tracking, no HSD child       → qty mergeable, lotBarcode = undefined
 *  - tracking (serial)                → qty fixed = 1, lotBarcode = unique mã định danh
 *  - non-tracking HSD child           → qty mergeable per (childProductId, hsd),
 *                                       isHsdChild = true, parentProductId set,
 *                                       hsd field set. lotBarcode = undefined
 *                                       (dummy NO_TRACK barcodes are generated
 *                                       at save_order time).
 */
export interface CartLine {
  lineId: string;
  productId: number;
  name: string;
  /** Display label for parent product (only for HSD child lines). */
  parentName?: string;
  parentProductId?: number;
  price: number;
  qty: number;
  image?: string;
  sku?: string;
  isTracking: boolean;
  // Tracking fields
  lotBarcode?: string;
  lotCode?: string;
  expDate?: string;
  // HSD child fields
  isHsdChild?: boolean;
  hsd?: string;
  hsdDisplay?: string;
  isUnder24m?: number;
}

export interface AddProductOpts {
  qty?: number;
  lotBarcode?: string;
  lotCode?: string;
  expDate?: string;
}

export interface AddHsdChildOpts {
  qty: number;
  parent: ProductLite;
}

interface CartState {
  lines: CartLine[];
  customer: Customer | null;
  addProduct: (p: ProductLite, opts?: AddProductOpts) => void;
  addHsdChild: (child: HsdChild, opts: AddHsdChildOpts) => void;
  /**
   * Add a result from `tgs_pos_search_by_lot_barcode`. Returns the kind of
   * line added, plus a boolean `duplicate` flag for tracking serials already
   * in the cart.
   */
  addLotBarcodeResult: (
    r: LotBarcodeResult,
  ) => { kind: 'tracking' | 'hsd-child' | 'non-tracking'; duplicate: boolean };
  setQty: (lineId: string, qty: number) => void;
  inc: (lineId: string) => void;
  dec: (lineId: string) => void;
  remove: (lineId: string) => void;
  clear: () => void;
  setCustomer: (c: Customer | null) => void;
  totalQty: () => number;
  subtotal: () => number;
  /** Sum of qty already in cart for a given child product id (for stock guard). */
  qtyInCartForChild: (childProductId: number) => number;
}

function newLineId(): string {
  return `l_${Date.now().toString(36)}_${Math.random().toString(36).slice(2, 8)}`;
}

export const useCartStore = create<CartState>()(
  persist(
    (set, get) => ({
  lines: [],
  customer: null,

  addProduct: (p, opts = {}) =>
    set((s) => {
      const qty = opts.qty ?? 1;
      const existing = s.lines.find(
        (l) =>
          l.productId === p.tgs_product_id &&
          l.lotBarcode === opts.lotBarcode &&
          !l.isHsdChild,
      );
      if (existing) {
        return {
          lines: s.lines.map((l) =>
            l.lineId === existing.lineId ? { ...l, qty: l.qty + qty } : l,
          ),
        };
      }
      const line: CartLine = {
        lineId: newLineId(),
        productId: p.tgs_product_id,
        name: p.name,
        price: p.price,
        qty,
        image: p.image,
        sku: p.sku,
        isTracking: p.is_tracking,
        lotBarcode: opts.lotBarcode,
        lotCode: opts.lotCode,
        expDate: opts.expDate,
      };
      return { lines: [...s.lines, line] };
    }),

  addHsdChild: (child, { qty, parent }) =>
    set((s) => {
      // Merge by (childProductId, hsd). Each HSD child has unique tgs_product_id.
      const existing = s.lines.find(
        (l) => l.isHsdChild && l.productId === child.tgs_product_id && l.hsd === child.hsd,
      );
      if (existing) {
        return {
          lines: s.lines.map((l) =>
            l.lineId === existing.lineId ? { ...l, qty: l.qty + qty } : l,
          ),
        };
      }
      const line: CartLine = {
        lineId: newLineId(),
        productId: child.tgs_product_id,
        name: child.display_name || child.name,
        parentName: parent.name,
        parentProductId: parent.tgs_product_id,
        price: child.price,
        qty,
        image: child.image || parent.image,
        sku: child.sku,
        isTracking: false,
        isHsdChild: true,
        hsd: child.hsd,
        hsdDisplay: child.hsd_display || child.hsd,
        isUnder24m: child.is_under_24m,
      };
      return { lines: [...s.lines, line] };
    }),

  addLotBarcodeResult: (r) => {
    // Case A: HSD child scan (special_barcode/SKU of child). lot_barcode empty,
    // is_hsd_child=true → merge by (childProductId, hsd), qty +=1.
    if (r.is_hsd_child && !r.lot_barcode) {
      let duplicate = false;
      set((s) => {
        const existing = s.lines.find(
          (l) => l.isHsdChild && l.productId === r.tgs_product_id && l.hsd === r.hsd,
        );
        if (existing) {
          return {
            lines: s.lines.map((l) =>
              l.lineId === existing.lineId ? { ...l, qty: l.qty + 1 } : l,
            ),
          };
        }
        const line: CartLine = {
          lineId: newLineId(),
          productId: r.tgs_product_id,
          name: r.product_name,
          price: r.price,
          qty: 1,
          image: r.image,
          sku: r.sku,
          isTracking: false,
          isHsdChild: true,
          hsd: r.hsd,
          hsdDisplay: r.hsd_display || r.hsd,
          isUnder24m: r.is_under_24m,
          parentProductId: r.parent_product_id || undefined,
        };
        return { lines: [...s.lines, line] };
      });
      return { kind: 'hsd-child', duplicate };
    }

    // Case B/C: lot_barcode present → tracking serial OR non-tracking lot scan.
    // Tracking: enforce qty=1 per unique barcode (dedupe).
    let duplicate = false;
    if (r.is_tracking && r.lot_barcode) {
      const cur = get().lines;
      if (cur.some((l) => l.isTracking && l.lotBarcode === r.lot_barcode)) {
        return { kind: 'tracking', duplicate: true };
      }
    }
    set((s) => {
      const lotBarcode = r.lot_barcode || undefined;
      // For non-tracking with lot scan, merge with existing line of same productId & lotBarcode
      const existing = s.lines.find(
        (l) =>
          l.productId === r.tgs_product_id &&
          l.lotBarcode === lotBarcode &&
          !l.isHsdChild,
      );
      if (existing && !r.is_tracking) {
        return {
          lines: s.lines.map((l) =>
            l.lineId === existing.lineId ? { ...l, qty: l.qty + 1 } : l,
          ),
        };
      }
      const line: CartLine = {
        lineId: newLineId(),
        productId: r.tgs_product_id,
        name: r.product_name,
        price: r.price,
        qty: 1,
        image: r.image,
        sku: r.sku,
        isTracking: r.is_tracking,
        lotBarcode,
        lotCode: r.lot_code,
        expDate: r.exp_date || undefined,
      };
      return { lines: [...s.lines, line] };
    });
    return {
      kind: r.is_tracking ? 'tracking' : 'non-tracking',
      duplicate,
    };
  },

  setQty: (lineId, qty) =>
    set((s) => ({
      lines: s.lines.map((l) =>
        l.lineId === lineId
          ? l.isTracking
            ? l // tracking lines are immutable qty
            : { ...l, qty: Math.max(1, qty) }
          : l,
      ),
    })),

  inc: (lineId) => {
    const l = get().lines.find((x) => x.lineId === lineId);
    if (!l || l.isTracking) return;
    get().setQty(lineId, l.qty + 1);
  },

  dec: (lineId) => {
    const cur = get().lines.find((l) => l.lineId === lineId);
    if (!cur || cur.isTracking) return;
    if (cur.qty <= 1) get().remove(lineId);
    else get().setQty(lineId, cur.qty - 1);
  },

  remove: (lineId) => set((s) => ({ lines: s.lines.filter((l) => l.lineId !== lineId) })),

  clear: () => set({ lines: [], customer: null }),

  setCustomer: (c) => set({ customer: c }),

  totalQty: () => get().lines.reduce((sum, l) => sum + l.qty, 0),
  subtotal: () => get().lines.reduce((sum, l) => sum + l.price * l.qty, 0),

  qtyInCartForChild: (childProductId) =>
    get().lines.filter((l) => l.productId === childProductId).reduce((s, l) => s + l.qty, 0),
    }),
    {
      name: 'tgs-pos-cart',
      version: 1,
      storage: createJSONStorage(() => localStorage),
      // Persist only the data, not derived getters.
      partialize: (s) => ({ lines: s.lines, customer: s.customer }),
    },
  ),
);

